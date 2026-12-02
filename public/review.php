<?php
declare(strict_types=1);

use function Bookstore\Config\bootstrap;
use function Bookstore\Config\database;
use function Bookstore\Middleware\requireRole;
use function Bookstore\Support\verifyCsrfToken;

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Middleware' . DIRECTORY_SEPARATOR . 'authorization.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'security.php';

bootstrap();
$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = $basePath === '/' || $basePath === '.' ? '' : rtrim($basePath, '/');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}
if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    http_response_code(400);
    exit('This form expired. Refresh the page and try again.');
}

$bookId = filter_var($_POST['book_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$rating = filter_var($_POST['rating'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
$comment = is_string($_POST['comment'] ?? null) ? trim($_POST['comment']) : '';
if ($bookId === false || $rating === false || strlen($comment) > 2000) {
    http_response_code(400);
    exit('Enter a rating from 1 to 5 and a comment of at most 2,000 characters.');
}

try {
    $pdo = database();
    $reader = requireRole($pdo, 'customer', $basePath . '/login.php');
    $purchase = $pdo->prepare(
        'SELECT o.id, b.slug
         FROM orders o
         INNER JOIN order_items oi ON oi.order_id = o.id
         INNER JOIN books b ON b.id = oi.book_id
         WHERE o.user_id = :user_id AND b.id = :book_id
           AND o.payment_status = \'paid\' AND o.order_status <> \'cancelled\'
         ORDER BY o.placed_at DESC LIMIT 1'
    );
    $purchase->execute(['user_id' => (int) $reader['id'], 'book_id' => (int) $bookId]);
    $eligibleOrder = $purchase->fetch();
    if ($eligibleOrder === false) {
        http_response_code(403);
        exit('Only readers with a paid purchase may review this book.');
    }

    $insert = $pdo->prepare(
        'INSERT INTO reviews (book_id, user_id, order_id, rating, review_text, status)
         VALUES (:book_id, :user_id, :order_id, :rating, :review_text, \'approved\')'
    );
    $insert->execute([
        'book_id' => (int) $bookId,
        'user_id' => (int) $reader['id'],
        'order_id' => (int) $eligibleOrder['id'],
        'rating' => (int) $rating,
        'review_text' => $comment !== '' ? $comment : null,
    ]);
    $audit = $pdo->prepare(
        'INSERT INTO audit_logs (user_id, action, details, ip_address)
         VALUES (:user_id, \'book.reviewed\', :details, :ip_address)'
    );
    $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
    $ipAddress = is_string($remoteAddress) ? inet_pton($remoteAddress) : false;
    $audit->bindValue(':user_id', (int) $reader['id'], PDO::PARAM_INT);
    $audit->bindValue(':details', json_encode(['book_id' => (int) $bookId, 'rating' => (int) $rating], JSON_THROW_ON_ERROR), PDO::PARAM_STR);
    $audit->bindValue(':ip_address', $ipAddress === false ? null : $ipAddress, $ipAddress === false ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $audit->execute();
    header('Location: ' . $basePath . '/book.php?slug=' . rawurlencode((string) $eligibleOrder['slug']) . '#reviews', true, 303);
    exit;
} catch (PDOException $exception) {
    if ($exception->getCode() === '23000') {
        http_response_code(409);
        exit('A review for this order and book has already been submitted.');
    }
    error_log('BookHub review submission database error: ' . $exception->getMessage());
    http_response_code(503);
    exit('The review service is temporarily unavailable.');
}
