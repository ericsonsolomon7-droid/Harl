<?php
declare(strict_types=1);

use function Bookstore\Config\bootstrap;
use function Bookstore\Config\database;

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';

bootstrap();
$bookId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = $basePath === '/' || $basePath === '.' ? '' : rtrim($basePath, '/');
if ($bookId === false) {
    http_response_code(404);
    exit('Book not found.');
}

try {
    $statement = database()->prepare('SELECT slug FROM books WHERE id = :book_id AND status = \'active\' LIMIT 1');
    $statement->execute(['book_id' => (int) $bookId]);
    $slug = $statement->fetchColumn();
} catch (PDOException $exception) {
    error_log('BookHub book redirect database error: ' . $exception->getMessage());
    http_response_code(503);
    exit('The catalogue is temporarily unavailable.');
}
if (!is_string($slug)) {
    http_response_code(404);
    exit('Book not found.');
}
header('Location: ' . $basePath . '/book.php?slug=' . rawurlencode($slug), true, 303);
