<?php
declare(strict_types=1);

use Bookstore\Services\Paystack;
use function Bookstore\Config\bootstrap;
use function Bookstore\Config\database;
use function Bookstore\Middleware\requireRole;
use function Bookstore\Support\setFlashMessage;

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Support' . DIRECTORY_SEPARATOR . 'flash.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Middleware' . DIRECTORY_SEPARATOR . 'authorization.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Services' . DIRECTORY_SEPARATOR . 'Paystack.php';

bootstrap();
$basePath = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
$basePath = $basePath === '/' || $basePath === '.' ? '' : rtrim($basePath, '/');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit('Method not allowed.');
}

try {
    $pdo = database();
    $reference = $_GET['reference'] ?? ($_GET['trxref'] ?? '');
    $result = null;
    if (!is_string($reference) || $reference === '') {
        setFlashMessage('error', 'The payment reference was missing. Check your order status before retrying.');
    } else {
        try {
            $result = (new Paystack($pdo))->verifyAndSettle($reference);
        } catch (DomainException $exception) {
            setFlashMessage('error', 'We could not match this payment to an order. Contact support if you were charged.');
        } catch (RuntimeException $exception) {
            error_log('Bookstore Paystack callback verification failed: ' . $exception->getMessage());
            setFlashMessage('error', 'We could not verify the payment yet. Check your orders again shortly.');
        }
    }

    $customer = requireRole($pdo, 'customer', $basePath . '/login.php');
    if ($result === null) {
        header('Location: ' . $basePath . '/orders.php', true, 303);
        exit;
    }
    if ((int) $result['user_id'] !== (int) $customer['id']) {
        http_response_code(404);
        exit('That order could not be found.');
    }

    if ($result['status'] === 'paid' && !($result['order_cancelled'] ?? false)) {
        setFlashMessage('success', 'Paystack confirmed your payment.');
    } elseif ($result['status'] === 'paid') {
        setFlashMessage('error', 'Payment was received for a cancelled order. Contact support for assistance.');
    } elseif ($result['status'] === 'failed') {
        setFlashMessage('error', 'Paystack did not complete the payment. You can retry from the order page.');
    } else {
        setFlashMessage('error', 'Payment is still processing. Check your order again shortly.');
    }

    header('Location: ' . $basePath . '/checkout.php?order=' . rawurlencode((string) $result['order_number']), true, 303);
    exit;
} catch (PDOException $exception) {
    error_log('Bookstore Paystack callback database error: ' . $exception->getMessage());
    http_response_code(503);
    exit('Payment confirmation is temporarily unavailable.');
} catch (RuntimeException $exception) {
    error_log('Bookstore Paystack callback error: ' . $exception->getMessage());
    http_response_code(503);
    exit('Payment confirmation is temporarily unavailable.');
}
