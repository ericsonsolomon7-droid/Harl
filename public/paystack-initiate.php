<?php
declare(strict_types=1);

use Bookstore\Services\Paystack;
use function Bookstore\Config\bootstrap;
use function Bookstore\Config\database;
use function Bookstore\Middleware\requireRole;
use function Bookstore\Support\setFlashMessage;
use function Bookstore\Support\verifyCsrfToken;

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'flash.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Middleware' . DIRECTORY_SEPARATOR . 'authorization.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Services' . DIRECTORY_SEPARATOR . 'Paystack.php';

bootstrap();
$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = $basePath === '/' || $basePath === '.' ? '' : rtrim($basePath, '/');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

try {
    $pdo = database();
    $customer = requireRole($pdo, 'customer', $basePath . '/login.php');
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(400);
        exit('This form expired. Refresh the page and try again.');
    }

    $orderNumber = $_POST['order_number'] ?? '';
    if (!is_string($orderNumber) || preg_match('/^RR-[0-9]{6}-[A-F0-9]{10}$/D', $orderNumber) !== 1) {
        http_response_code(400);
        exit('Choose a valid order.');
    }

    try {
        $authorizationUrl = (new Paystack($pdo))->initializeOrder((int) $customer['id'], $orderNumber);
        header('Location: ' . $authorizationUrl, true, 303);
        exit;
    } catch (DomainException $exception) {
        setFlashMessage('error', $exception->getMessage());
    } catch (RuntimeException $exception) {
        error_log('Bookstore Paystack retry failed: ' . $exception->getMessage());
        setFlashMessage('error', 'Paystack checkout could not start. Please try again shortly.');
    }

    header('Location: ' . $basePath . '/checkout.php?order=' . rawurlencode($orderNumber), true, 303);
    exit;
} catch (PDOException $exception) {
    error_log('Bookstore Paystack initiation database error: ' . $exception->getMessage());
    http_response_code(503);
    exit('Payment service is temporarily unavailable.');
} catch (RuntimeException $exception) {
    error_log('Bookstore Paystack initiation error: ' . $exception->getMessage());
    http_response_code(503);
    exit('Payment service is temporarily unavailable.');
}
