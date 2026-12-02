<?php
declare(strict_types=1);

use Bookstore\Services\DigitalLibrary;
use function Bookstore\Config\bootstrap;
use function Bookstore\Config\database;
use function Bookstore\Middleware\currentUser;
use function Bookstore\Middleware\requireRole;

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Middleware' . DIRECTORY_SEPARATOR . 'authorization.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Services' . DIRECTORY_SEPARATOR . 'DigitalLibrary.php';

bootstrap();
$bookId = filter_var($_GET['book'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$type = $_GET['type'] ?? '';
$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = $basePath === '/' || $basePath === '.' ? '' : rtrim($basePath, '/');
if ($bookId === false || !is_string($type) || !in_array($type, ['sample', 'full'], true)) {
    http_response_code(404);
    exit('Book not found.');
}

try {
    $pdo = database();
    $reader = currentUser();
    if ($type === 'full') {
        $reader = requireRole($pdo, 'customer', $basePath . '/login.php');
    } elseif ($reader !== null && ($reader['role'] ?? null) === 'customer') {
        $reader = requireRole($pdo, 'customer', $basePath . '/login.php');
    }
    $filePath = (new DigitalLibrary($pdo))->accessiblePdf((int) ($reader['id'] ?? 0), (int) $bookId, $type);
} catch (PDOException $exception) {
    error_log('BookHub PDF access database error: ' . $exception->getMessage());
    http_response_code(503);
    exit('The book service is temporarily unavailable.');
}

if ($filePath === null || !is_readable($filePath)) {
    http_response_code($type === 'full' && $reader === null ? 401 : 404);
    exit($type === 'full' ? 'A confirmed purchase is required to read the full book.' : 'Preview not available.');
}

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="book-' . (int) $bookId . '-' . $type . '.pdf"');
header('Content-Length: ' . (string) filesize($filePath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
readfile($filePath);
