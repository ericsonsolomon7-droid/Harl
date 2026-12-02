<?php
declare(strict_types=1);

use Bookstore\Services\SellerMarketplace;
use function Bookstore\Config\bootstrap;
use function Bookstore\Config\database;
use function Bookstore\Middleware\requireRole;
use function Bookstore\Support\consumeFlashMessage;
use function Bookstore\Support\csrfToken;
use function Bookstore\Support\setFlashMessage;
use function Bookstore\Support\verifyCsrfToken;

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'view.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'flash.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Middleware' . DIRECTORY_SEPARATOR . 'authorization.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Services' . DIRECTORY_SEPARATOR . 'SellerMarketplace.php';

bootstrap();
$basePath = str_replace('\\', '/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/')));
$basePath = $basePath === '/' || $basePath === '.' ? '' : rtrim($basePath, '/');
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$errorMessage = '';
$csrfToken = csrfToken();
$storedPdfFiles = [];

try {
    $pdo = database();
    $user = requireRole($pdo, 'seller', $basePath . '/login.php');
    $marketplace = new SellerMarketplace($pdo);
    $seller = $marketplace->sellerForUser((int) $user['id']);
    if ($seller === null) {
        http_response_code(404);
        $errorMessage = 'Seller profile not found.';
        $categories = [];
        $books = [];
    } elseif ($seller['verification_status'] !== 'approved') {
        $errorMessage = 'Your seller account must be approved before you can manage listings.';
        $categories = [];
        $books = $marketplace->books((int) $seller['id']);
    } else {
        $categories = $marketplace->categories();
        if ($requestMethod === 'POST') {
            if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
                http_response_code(400);
                $errorMessage = 'This form expired. Refresh the page and try again.';
            } else {
                $action = (string) ($_POST['action'] ?? '');
                try {
                    if (!in_array($action, ['update_stock', 'submit_book'], true)) {
                        throw new DomainException('Choose a valid seller action.');
                    }
                    if ($action === 'update_stock') {
                        $bookId = filter_var($_POST['book_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                        $stock = filter_var($_POST['stock_quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 4294967295]]);
                        if ($bookId === false || $stock === false) {
                            throw new DomainException('Enter a valid stock quantity.');
                        }
                        $marketplace->updateBookStock((int) $seller['id'], (int) $bookId, (int) $stock);
                        setFlashMessage('success', 'The listing stock was updated.');
                    } else {
                        $title = trim(substr((string) ($_POST['title'] ?? ''), 0, 255));
                        $isbn = trim(substr((string) ($_POST['isbn'] ?? ''), 0, 20));
                        $description = trim(substr((string) ($_POST['description'] ?? ''), 0, 10000));
                        $authorText = trim(substr((string) ($_POST['author_text'] ?? ''), 0, 255));
                        $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                        $price = filter_var($_POST['price'] ?? null, FILTER_VALIDATE_FLOAT, ['options' => ['min_range' => 0]]);
                        $discountPrice = trim((string) ($_POST['discount_price'] ?? ''));
                        $discount = $discountPrice === '' ? null : filter_var($discountPrice, FILTER_VALIDATE_FLOAT, ['options' => ['min_range' => 0]]);
                        $stock = filter_var($_POST['stock_quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 4294967295]]);
                        $threshold = filter_var($_POST['low_stock_threshold'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 65535]]);
                        $condition = (string) ($_POST['condition_label'] ?? '');
                        if ($title === '' || $isbn === '' || $description === '' || $authorText === '' || $categoryId === false || $price === false || $stock === false || $threshold === false) {
                            throw new DomainException('Complete all required listing fields.');
                        }
                        if (!in_array($condition, ['new', 'like_new', 'very_good', 'good', 'acceptable'], true)) {
                            throw new DomainException('Choose a valid book condition.');
                        }
                        if ($discount !== null && $discount >= $price) {
                            throw new DomainException('The discount price must be lower than the regular price.');
                        }

                        $coverPath = null;
                        $cover = $_FILES['cover_image'] ?? null;
                        if (is_array($cover) && ($cover['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                            if (($cover['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || (int) ($cover['size'] ?? 0) > 4 * 1024 * 1024) {
                                throw new DomainException('The cover must be an image no larger than 4 MB.');
                            }
                            $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $cover['tmp_name']);
                            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                            if (!is_string($mime) || !isset($extensions[$mime]) || !is_uploaded_file((string) $cover['tmp_name'])) {
                                throw new DomainException('Upload a valid JPG, PNG, or WebP cover.');
                            }
                            $directory = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'sellers';
                            if (!is_dir($directory)) {
                                mkdir($directory, 0750, true);
                            }
                            $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
                            if (!move_uploaded_file((string) $cover['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
                                throw new DomainException('The cover image could not be saved.');
                            }
                            $coverPath = 'uploads/sellers/' . $filename;
                        }

                        $sampleUpload = $_FILES['sample_pdf'] ?? null;
                        $fullUpload = $_FILES['full_pdf'] ?? null;
                        $hasSample = is_array($sampleUpload) && ($sampleUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
                        $hasFull = is_array($fullUpload) && ($fullUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
                        if ($hasSample !== $hasFull) {
                            throw new DomainException('Upload both a sample PDF and full-book PDF, or leave both blank.');
                        }
                        $pdfPaths = ['sample_pdf' => null, 'full_pdf' => null];
                        if ($hasSample && $hasFull) {
                            $pdfDirectory = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'ebooks';
                            if (!is_dir($pdfDirectory) && !mkdir($pdfDirectory, 0750, true) && !is_dir($pdfDirectory)) {
                                throw new DomainException('The secure book-storage directory could not be created.');
                            }
                            foreach (['sample_pdf' => [$sampleUpload, 10 * 1024 * 1024], 'full_pdf' => [$fullUpload, 50 * 1024 * 1024]] as $field => [$upload, $maxBytes]) {
                                if (!is_array($upload) || ($upload['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK
                                    || (int) ($upload['size'] ?? 0) > $maxBytes
                                    || !is_uploaded_file((string) ($upload['tmp_name'] ?? ''))) {
                                    throw new DomainException($field === 'sample_pdf'
                                        ? 'The preview must be a PDF no larger than 10 MB.'
                                        : 'The full book must be a PDF no larger than 50 MB.');
                                }
                                $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $upload['tmp_name']);
                                $handle = fopen((string) $upload['tmp_name'], 'rb');
                                $signature = $handle === false ? false : fread($handle, 5);
                                if (is_resource($handle)) {
                                    fclose($handle);
                                }
                                if ($mime !== 'application/pdf' || $signature !== '%PDF-') {
                                    throw new DomainException('Both digital book files must be valid PDF documents.');
                                }
                                $filename = bin2hex(random_bytes(16)) . '.pdf';
                                $destination = $pdfDirectory . DIRECTORY_SEPARATOR . $filename;
                                if (!move_uploaded_file((string) $upload['tmp_name'], $destination)) {
                                    throw new DomainException('A digital book file could not be saved securely.');
                                }
                                $storedPdfFiles[] = $destination;
                                $pdfPaths[$field] = 'ebooks/' . $filename;
                            }
                        }

                        $marketplace->submitBook((int) $seller['id'], [
                            'category_id' => (int) $categoryId,
                            'isbn' => $isbn,
                            'title' => $title,
                            'description' => $description,
                            'author_text' => $authorText,
                            'publication_date' => substr((string) ($_POST['publication_date'] ?? ''), 0, 10),
                            'edition' => substr((string) ($_POST['edition'] ?? ''), 0, 100),
                            'condition_label' => $condition,
                            'language' => substr((string) ($_POST['language'] ?? 'English'), 0, 60),
                            'page_count' => filter_var($_POST['page_count'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]) ?: null,
                            'price' => number_format((float) $price, 2, '.', ''),
                            'discount_price' => $discount === null ? null : number_format((float) $discount, 2, '.', ''),
                            'stock_quantity' => (int) $stock,
                            'low_stock_threshold' => (int) $threshold,
                            'cover_image' => $coverPath,
                            'supporting_document' => null,
                            'sample_pdf' => $pdfPaths['sample_pdf'],
                            'full_pdf' => $pdfPaths['full_pdf'],
                        ]);
                        $storedPdfFiles = [];
                        setFlashMessage('success', 'Your book was submitted for administrator review.');
                    }
                    header('Location: ' . $basePath . '/seller/books.php', true, 303);
                    exit;
                } catch (DomainException $exception) {
                    foreach ($storedPdfFiles as $storedPdfFile) {
                        if (is_file($storedPdfFile) && !unlink($storedPdfFile)) {
                            error_log('BookHub could not clean up an unlinked PDF upload.');
                        }
                    }
                    $storedPdfFiles = [];
                    $errorMessage = $exception->getMessage();
                } catch (PDOException $exception) {
                    if ($exception->getCode() === '23000') {
                        foreach ($storedPdfFiles as $storedPdfFile) {
                            if (is_file($storedPdfFile) && !unlink($storedPdfFile)) {
                                error_log('BookHub could not clean up an unlinked PDF upload.');
                            }
                        }
                        $storedPdfFiles = [];
                        $errorMessage = 'That ISBN or slug is already used by another listing.';
                    } else {
                        throw $exception;
                    }
                }
            }
        }
        $books = $marketplace->books((int) $seller['id']);
    }
    $flashMessage = consumeFlashMessage();
} catch (PDOException $exception) {
    foreach ($storedPdfFiles as $storedPdfFile) {
        if (is_file($storedPdfFile) && !unlink($storedPdfFile)) {
            error_log('BookHub could not clean up an unlinked PDF upload.');
        }
    }
    error_log('Bookstore seller books database error: ' . $exception->getMessage());
    http_response_code(503);
    require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'errors' . DIRECTORY_SEPARATOR . 'database-unavailable.php';
    exit;
}

$pageTitle = 'Seller book listings';
$searchQuery = '';
require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'header.php';
require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'seller' . DIRECTORY_SEPARATOR . 'books.php';
require dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Views' . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'footer.php';
