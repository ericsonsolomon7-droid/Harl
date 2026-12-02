<?php
declare(strict_types=1);

use Bookstore\Services\Paystack;
use function Bookstore\Config\database;

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Services' . DIRECTORY_SEPARATOR . 'Paystack.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Method not allowed.');
}

$input = fopen('php://input', 'rb');
if ($input === false) {
    http_response_code(400);
    exit('Invalid webhook payload.');
}
$payload = stream_get_contents($input, 1048577);
fclose($input);
if (!is_string($payload) || strlen($payload) > 1048576) {
    http_response_code(413);
    exit('Invalid webhook payload.');
}

try {
    $pdo = database();
    $paystack = new Paystack($pdo);
    $signature = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '';
    if (!is_string($signature) || !$paystack->hasValidWebhookSignature($payload, $signature)) {
        http_response_code(401);
        exit('Invalid webhook signature.');
    }

    try {
        $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        http_response_code(400);
        exit('Invalid webhook JSON.');
    }
    if (!is_array($event)) {
        http_response_code(400);
        exit('Invalid webhook event.');
    }
    if (!in_array($event['event'] ?? null, ['charge.success', 'charge.failed'], true)) {
        http_response_code(200);
        exit('Event ignored.');
    }

    $eventData = $event['data'] ?? null;
    $reference = is_array($eventData) ? ($eventData['reference'] ?? null) : null;
    if (!is_string($reference)) {
        http_response_code(400);
        exit('Webhook reference missing.');
    }

    try {
        $result = $paystack->verifyAndSettle($reference);
    } catch (DomainException $exception) {
        error_log('Bookstore ignored a Paystack webhook without a matching order: ' . $exception->getMessage());
        $result = null;
    }
    if (is_array($result) && $result['status'] === 'pending') {
        http_response_code(503);
        exit('Transaction is not confirmed yet.');
    }
    http_response_code(200);
    exit('Webhook processed.');
} catch (PDOException $exception) {
    error_log('Bookstore Paystack webhook database error: ' . $exception->getMessage());
    http_response_code(503);
    exit('Webhook processing failed.');
} catch (RuntimeException $exception) {
    error_log('Bookstore Paystack webhook processing failed: ' . $exception->getMessage());
    http_response_code(503);
    exit('Webhook processing failed.');
}
