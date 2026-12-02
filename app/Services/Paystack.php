<?php
declare(strict_types=1);

namespace Bookstore\Services;

use DomainException;
use JsonException;
use PDO;
use RuntimeException;
use Throwable;

final class Paystack
{
    private const API_URL = 'https://api.paystack.co';

    public function __construct(private PDO $pdo)
    {
    }

    public static function isConfigured(): bool
    {
        $key = getenv('PAYSTACK_SECRET_KEY');

        return extension_loaded('curl')
            && is_string($key)
            && preg_match('/\Ask_(?:test|live)_[A-Za-z0-9_-]+\z/D', $key) === 1;
    }

    public function initializeOrder(int $userId, string $orderNumber): string
    {
        $secretKey = $this->secretKey();
        $callbackUrl = $this->callbackUrl();
        if (!extension_loaded('curl')) {
            throw new RuntimeException('The PHP cURL extension is required for Paystack.');
        }

        $this->pdo->beginTransaction();
        try {
            $orderQuery = $this->pdo->prepare(
                'SELECT o.id, o.order_number, o.total_amount, o.currency, o.payment_method,
                        o.payment_status, o.order_status, u.email
                 FROM orders o
                 INNER JOIN users u ON u.id = o.user_id
                 WHERE o.user_id = :user_id AND o.order_number = :order_number
                 FOR UPDATE'
            );
            $orderQuery->execute(['user_id' => $userId, 'order_number' => $orderNumber]);
            $order = $orderQuery->fetch();
            if ($order === false
                || $order['payment_method'] !== 'paystack'
                || $order['order_status'] === 'cancelled'
                || in_array($order['payment_status'], ['paid', 'refunded'], true)) {
                throw new DomainException('This order is not available for Paystack payment.');
            }

            $latestPaymentQuery = $this->pdo->prepare(
                'SELECT id, provider_reference, status, provider_response,
                        UNIX_TIMESTAMP(updated_at) AS updated_at_epoch
                 FROM payments
                 WHERE order_id = :order_id AND provider = \'paystack\'
                 ORDER BY id DESC LIMIT 1 FOR UPDATE'
            );
            $latestPaymentQuery->execute(['order_id' => (int) $order['id']]);
            $latestPayment = $latestPaymentQuery->fetch();

            if ($latestPayment !== false && $latestPayment['status'] === 'pending'
                && is_string($latestPayment['provider_reference'])
                && $latestPayment['provider_reference'] !== '') {
                $storedResponse = json_decode((string) $latestPayment['provider_response'], true);
                $authorizationUrl = is_array($storedResponse)
                    ? ($storedResponse['authorization_url'] ?? null)
                    : null;
                if (is_string($authorizationUrl) && $this->isPaystackCheckoutUrl($authorizationUrl)) {
                    $this->pdo->commit();
                    return $authorizationUrl;
                }
                if ((int) $latestPayment['updated_at_epoch'] >= time() - 120) {
                    throw new DomainException('A Paystack payment attempt is already being processed. Try again shortly.');
                }

                $this->pdo->prepare(
                    'UPDATE payments SET status = \'failed\',
                         provider_response = :provider_response
                     WHERE id = :payment_id AND status = \'pending\''
                )->execute([
                    'provider_response' => json_encode(['status' => 'initialization_timed_out'], JSON_THROW_ON_ERROR),
                    'payment_id' => (int) $latestPayment['id'],
                ]);
                $this->pdo->prepare(
                    'UPDATE orders SET payment_status = \'failed\'
                     WHERE id = :order_id AND payment_status = \'pending\''
                )->execute(['order_id' => (int) $order['id']]);
                $this->insertAudit($userId, 'payment.paystack_initialization_expired', [
                    'order_id' => (int) $order['id'],
                    'order_number' => (string) $order['order_number'],
                    'reference' => (string) $latestPayment['provider_reference'],
                ]);
                $latestPayment['status'] = 'failed';
            }

            $amountMinor = self::decimalToMinorUnits((string) $order['total_amount']);
            if (strtoupper((string) $order['currency']) !== 'GHS' || $amountMinor < 1) {
                throw new DomainException('Paystack checkout requires a positive total in Ghana cedis.');
            }

            $reference = 'BH-' . strtoupper(bin2hex(random_bytes(16)));
            if ($latestPayment !== false && $latestPayment['status'] === 'pending'
                && $latestPayment['provider_reference'] === null) {
                $paymentId = (int) $latestPayment['id'];
                $paymentUpdate = $this->pdo->prepare(
                    'UPDATE payments
                     SET provider_reference = :reference, idempotency_key = :idempotency_key,
                         amount = :amount, currency = :currency, status = \'pending\',
                         provider_response = NULL
                     WHERE id = :payment_id'
                );
                $paymentUpdate->execute([
                    'reference' => $reference,
                    'idempotency_key' => $reference,
                    'amount' => (string) $order['total_amount'],
                    'currency' => (string) $order['currency'],
                    'payment_id' => $paymentId,
                ]);
            } else {
                $paymentInsert = $this->pdo->prepare(
                    'INSERT INTO payments
                        (order_id, provider, provider_reference, idempotency_key, amount, currency, status)
                     VALUES (:order_id, \'paystack\', :reference, :idempotency_key, :amount, :currency, \'pending\')'
                );
                $paymentInsert->execute([
                    'order_id' => (int) $order['id'],
                    'reference' => $reference,
                    'idempotency_key' => $reference,
                    'amount' => (string) $order['total_amount'],
                    'currency' => (string) $order['currency'],
                ]);
                $paymentId = (int) $this->pdo->lastInsertId();
            }
            $this->pdo->prepare(
                'UPDATE orders SET payment_status = \'pending\' WHERE id = :order_id'
            )->execute(['order_id' => (int) $order['id']]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        $payload = [
            'email' => (string) $order['email'],
            'amount' => $amountMinor,
            'currency' => strtoupper((string) $order['currency']),
            'reference' => $reference,
            'callback_url' => $callbackUrl,
            'metadata' => [
                'bookhub_order_id' => (int) $order['id'],
                'bookhub_order_number' => (string) $order['order_number'],
                'bookhub_customer_id' => $userId,
            ],
        ];

        try {
            $response = $this->requestApi('POST', '/transaction/initialize', $secretKey, $payload);
            $data = $response['data'] ?? null;
            $authorizationUrl = is_array($data) ? ($data['authorization_url'] ?? null) : null;
            if (($response['status'] ?? false) !== true
                || !is_string($authorizationUrl)
                || !$this->isPaystackCheckoutUrl($authorizationUrl)) {
                throw new RuntimeException('Paystack did not return a valid checkout URL.');
            }

            $storedResponse = json_encode([
                'authorization_url' => $authorizationUrl,
                'access_code' => is_array($data) && is_string($data['access_code'] ?? null)
                    ? $data['access_code']
                    : null,
                'reference' => $reference,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            $saveResponse = $this->pdo->prepare(
                'UPDATE payments SET provider_response = :provider_response
                 WHERE id = :payment_id AND provider_reference = :reference AND status = \'pending\''
            );
            $saveResponse->execute([
                'provider_response' => $storedResponse,
                'payment_id' => $paymentId,
                'reference' => $reference,
            ]);

            return $authorizationUrl;
        } catch (Throwable $exception) {
            try {
                $this->markInitializationFailed($reference);
            } catch (Throwable $stateException) {
                error_log('BookHub could not record a failed Paystack initialization: ' . $stateException->getMessage());
            }
            error_log('BookHub Paystack initialization failed: ' . $exception->getMessage());
            throw new RuntimeException('Paystack checkout could not be started.', 0, $exception);
        }
    }

    public function verifyAndSettle(string $reference): array
    {
        if (preg_match('/\ABH-[A-F0-9]{32}\z/D', $reference) !== 1) {
            throw new DomainException('The Paystack payment reference is invalid.');
        }

        $payment = $this->paymentForReference($reference);
        if ($payment === null) {
            throw new DomainException('The Paystack payment could not be found.');
        }

        $response = $this->requestApi(
            'GET',
            '/transaction/verify/' . rawurlencode($reference),
            $this->secretKey()
        );
        $data = $response['data'] ?? null;
        if (($response['status'] ?? false) !== true || !is_array($data)) {
            throw new RuntimeException('Paystack could not verify the transaction.');
        }

        $this->validateVerifiedTransaction($data, $payment, $reference);
        $providerStatus = $data['status'] ?? null;
        if ($providerStatus === 'success') {
            $this->validateMetadata($data, $payment);
            return $this->settleSuccessfulPayment($reference, $data);
        }
        if (in_array($providerStatus, ['failed', 'abandoned'], true)) {
            return $this->markPaymentFailed($reference, (string) $providerStatus);
        }
        if (in_array($providerStatus, ['ongoing', 'pending'], true)) {
            return [
                'status' => 'pending',
                'order_number' => (string) $payment['order_number'],
                'user_id' => (int) $payment['user_id'],
                'order_cancelled' => $payment['order_status'] === 'cancelled',
            ];
        }

        throw new RuntimeException('Paystack returned an unsupported transaction status.');
    }

    public function hasValidWebhookSignature(string $payload, string $signature): bool
    {
        if (preg_match('/\A[a-fA-F0-9]{128}\z/D', $signature) !== 1) {
            return false;
        }

        return hash_equals(
            hash_hmac('sha512', $payload, $this->secretKey()),
            strtolower($signature)
        );
    }

    private function settleSuccessfulPayment(string $reference, array $data): array
    {
        $this->pdo->beginTransaction();
        try {
            $payment = $this->lockPaymentForReference($reference);
            if ($payment === null) {
                throw new DomainException('The Paystack payment could not be found.');
            }
            if ($payment['payment_status'] === 'refunded' || $payment['order_payment_status'] === 'refunded') {
                throw new DomainException('This Paystack payment is no longer payable.');
            }
            if ($payment['payment_status'] === 'paid') {
                $this->pdo->commit();
                return [
                    'status' => 'paid',
                    'order_number' => (string) $payment['order_number'],
                    'user_id' => (int) $payment['user_id'],
                    'order_cancelled' => $payment['order_status'] === 'cancelled',
                    'duplicate_payment' => $payment['order_payment_status'] === 'paid',
                ];
            }

            $this->validateVerifiedTransaction($data, $payment, $reference);
            $this->validateMetadata($data, $payment);

            $wasAlreadyPaid = $payment['order_payment_status'] === 'paid';
            $orderCancelled = $payment['order_status'] === 'cancelled';
            $providerResponse = $this->verifiedResponse($data);
            $updatePayment = $this->pdo->prepare(
                'UPDATE payments
                 SET status = \'paid\', paid_at = COALESCE(paid_at, CURRENT_TIMESTAMP),
                     provider_response = :provider_response
                 WHERE id = :payment_id AND status <> \'refunded\''
            );
            $updatePayment->execute([
                'provider_response' => json_encode($providerResponse, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
                'payment_id' => (int) $payment['payment_id'],
            ]);

            if (!$wasAlreadyPaid) {
                $updateOrder = $this->pdo->prepare(
                    'UPDATE orders SET payment_status = \'paid\'
                     WHERE id = :order_id AND payment_status <> \'refunded\''
                );
                $updateOrder->execute(['order_id' => (int) $payment['order_id']]);
            }

            $this->insertAudit((int) $payment['user_id'], 'payment.paystack_paid', [
                'order_id' => (int) $payment['order_id'],
                'order_number' => (string) $payment['order_number'],
                'reference' => $reference,
                'amount' => (string) $payment['order_total'],
                'currency' => (string) $payment['order_currency'],
                'duplicate_payment' => $wasAlreadyPaid,
                'order_cancelled' => $orderCancelled,
            ]);

            if (!$wasAlreadyPaid && !$orderCancelled) {
                $this->grantDigitalPurchases($payment);
            }

            $this->pdo->commit();

            return [
                'status' => 'paid',
                'order_number' => (string) $payment['order_number'],
                'user_id' => (int) $payment['user_id'],
                'order_cancelled' => $orderCancelled,
                'duplicate_payment' => $wasAlreadyPaid,
            ];
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function grantDigitalPurchases(array $payment): void
    {
        $itemsQuery = $this->pdo->prepare(
            'SELECT DISTINCT oi.book_id, oi.book_title
             FROM order_items oi
             INNER JOIN books b ON b.id = oi.book_id
             WHERE oi.order_id = :order_id AND b.full_pdf IS NOT NULL'
        );
        $itemsQuery->execute(['order_id' => (int) $payment['order_id']]);
        $purchase = $this->pdo->prepare(
            'INSERT IGNORE INTO purchases (user_id, book_id, order_id)
             VALUES (:user_id, :book_id, :order_id)'
        );

        foreach ($itemsQuery->fetchAll() as $item) {
            $purchase->execute([
                'user_id' => (int) $payment['user_id'],
                'book_id' => (int) $item['book_id'],
                'order_id' => (int) $payment['order_id'],
            ]);
            if ($purchase->rowCount() === 1) {
                $this->insertAudit((int) $payment['user_id'], 'ebook.purchased', [
                    'book_id' => (int) $item['book_id'],
                    'book_title' => (string) $item['book_title'],
                    'order_id' => (int) $payment['order_id'],
                    'payment_provider' => 'paystack',
                ]);
            }
        }
    }

    private function markPaymentFailed(string $reference, string $providerStatus): array
    {
        $this->pdo->beginTransaction();
        try {
            $payment = $this->lockPaymentForReference($reference);
            if ($payment === null) {
                throw new DomainException('The Paystack payment could not be found.');
            }
            if ($payment['payment_status'] !== 'paid' && $payment['order_payment_status'] !== 'paid') {
                $updatePayment = $this->pdo->prepare(
                    'UPDATE payments SET status = \'failed\', provider_response = :provider_response
                     WHERE id = :payment_id AND status <> \'paid\' AND status <> \'refunded\''
                );
                $updatePayment->execute([
                    'provider_response' => json_encode(['status' => $providerStatus], JSON_THROW_ON_ERROR),
                    'payment_id' => (int) $payment['payment_id'],
                ]);
                $this->setOrderPaymentFailed($payment);
                $this->insertAudit((int) $payment['user_id'], 'payment.paystack_failed', [
                    'order_id' => (int) $payment['order_id'],
                    'order_number' => (string) $payment['order_number'],
                    'reference' => $reference,
                    'provider_status' => $providerStatus,
                ]);
            }
            $this->pdo->commit();

            return [
                'status' => $payment['payment_status'] === 'paid' || $payment['order_payment_status'] === 'paid' ? 'paid' : 'failed',
                'order_number' => (string) $payment['order_number'],
                'user_id' => (int) $payment['user_id'],
                'order_cancelled' => $payment['order_status'] === 'cancelled',
            ];
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function setOrderPaymentFailed(array $payment): void
    {
        if (in_array($payment['order_payment_status'], ['paid', 'refunded'], true)) {
            return;
        }
        $this->pdo->prepare(
            'UPDATE orders SET payment_status = \'failed\'
             WHERE id = :order_id AND payment_status NOT IN (\'paid\', \'refunded\')'
        )->execute(['order_id' => (int) $payment['order_id']]);
    }

    private function paymentForReference(string $reference): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.id AS payment_id, p.order_id, p.amount AS payment_amount, p.currency AS payment_currency,
                    p.status AS payment_status, o.user_id, o.order_number, o.total_amount AS order_total,
                    o.currency AS order_currency, o.payment_method AS order_payment_method,
                    o.order_status, o.payment_status AS order_payment_status
             FROM payments p
             INNER JOIN orders o ON o.id = p.order_id
             WHERE p.provider = \'paystack\' AND p.provider_reference = :reference
             LIMIT 1'
        );
        $statement->execute(['reference' => $reference]);
        $payment = $statement->fetch();

        return $payment === false ? null : $payment;
    }

    private function lockPaymentForReference(string $reference): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.id AS payment_id, p.order_id, p.amount AS payment_amount, p.currency AS payment_currency,
                    p.status AS payment_status, o.user_id, o.order_number, o.total_amount AS order_total,
                    o.currency AS order_currency, o.payment_method AS order_payment_method,
                    o.order_status, o.payment_status AS order_payment_status
             FROM payments p
             INNER JOIN orders o ON o.id = p.order_id
             WHERE p.provider = \'paystack\' AND p.provider_reference = :reference
             LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['reference' => $reference]);
        $payment = $statement->fetch();

        return $payment === false ? null : $payment;
    }

    private function validateVerifiedTransaction(array $data, array $payment, string $reference): void
    {
        $amount = $data['amount'] ?? null;
        if (($data['reference'] ?? null) !== $reference
            || (!is_int($amount) && !(is_string($amount) && ctype_digit($amount)))
            || (int) $amount !== self::decimalToMinorUnits((string) $payment['payment_amount'])
            || strtoupper((string) ($data['currency'] ?? '')) !== strtoupper((string) $payment['payment_currency'])
            || strtoupper((string) $payment['payment_currency']) !== 'GHS'
            || $payment['order_payment_method'] !== 'paystack'
            || self::decimalToMinorUnits((string) $payment['payment_amount'])
                !== self::decimalToMinorUnits((string) $payment['order_total'])
            || strtoupper((string) $payment['payment_currency']) !== strtoupper((string) $payment['order_currency'])) {
            throw new RuntimeException('Paystack transaction details do not match the order.');
        }
    }

    private function validateMetadata(array $data, array $payment): void
    {
        $metadata = $data['metadata'] ?? null;
        if (!is_array($metadata)
            || (string) ($metadata['bookhub_order_id'] ?? '') !== (string) $payment['order_id']
            || (string) ($metadata['bookhub_order_number'] ?? '') !== (string) $payment['order_number']
            || (string) ($metadata['bookhub_customer_id'] ?? '') !== (string) $payment['user_id']) {
            throw new RuntimeException('Paystack transaction metadata does not match the order.');
        }
    }

    private function verifiedResponse(array $data): array
    {
        $safe = ['status', 'gateway_response', 'channel', 'currency', 'amount', 'transaction_date'];
        $result = [];
        foreach ($safe as $key) {
            if (isset($data[$key]) && (is_string($data[$key]) || is_int($data[$key]))) {
                $result[$key] = $data[$key];
            }
        }

        return $result;
    }

    private function insertAudit(int $userId, string $action, array $details): void
    {
        $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
        $ipAddress = is_string($remoteAddress) ? inet_pton($remoteAddress) : false;
        $statement = $this->pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, details, ip_address)
             VALUES (:user_id, :action, :details, :ip_address)'
        );
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':action', $action, PDO::PARAM_STR);
        $statement->bindValue(':details', json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), PDO::PARAM_STR);
        $statement->bindValue(':ip_address', $ipAddress === false ? null : $ipAddress, $ipAddress === false ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->execute();
    }

    private function requestApi(string $method, string $path, string $secretKey, ?array $payload = null): array
    {
        if (!extension_loaded('curl')) {
            throw new RuntimeException('The PHP cURL extension is required for Paystack.');
        }
        $handle = curl_init(self::API_URL . $path);
        if ($handle === false) {
            throw new RuntimeException('Could not create a Paystack API request.');
        }
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $secretKey,
                'Accept: application/json',
                'Content-Type: application/json',
            ],
            CURLOPT_USERAGENT => 'BookHub-Ghana/1.0',
        ];
        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } else {
            $options[CURLOPT_HTTPGET] = true;
        }
        if (!curl_setopt_array($handle, $options)) {
            curl_close($handle);
            throw new RuntimeException('Could not configure a Paystack API request.');
        }

        $body = curl_exec($handle);
        $httpStatus = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $curlError = curl_error($handle);
        curl_close($handle);
        if (!is_string($body)) {
            throw new RuntimeException('Paystack API transport failed: ' . $curlError);
        }

        try {
            $response = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Paystack returned an invalid response.', 0, $exception);
        }
        if (!is_array($response) || $httpStatus < 200 || $httpStatus >= 300) {
            throw new RuntimeException('Paystack returned an unsuccessful API response (HTTP ' . $httpStatus . ').');
        }

        return $response;
    }

    private function markInitializationFailed(string $reference): void
    {
        $this->pdo->beginTransaction();
        try {
            $payment = $this->lockPaymentForReference($reference);
            if ($payment === null || $payment['payment_status'] === 'paid') {
                $this->pdo->commit();
                return;
            }

            $updatePayment = $this->pdo->prepare(
                'UPDATE payments SET status = \'failed\', provider_response = :provider_response
                 WHERE id = :payment_id AND status = \'pending\''
            );
            $updatePayment->execute([
                'provider_response' => json_encode(['status' => 'initialization_failed'], JSON_THROW_ON_ERROR),
                'payment_id' => (int) $payment['payment_id'],
            ]);
            $this->setOrderPaymentFailed($payment);
            $this->insertAudit((int) $payment['user_id'], 'payment.paystack_initialization_failed', [
                'order_id' => (int) $payment['order_id'],
                'order_number' => (string) $payment['order_number'],
                'reference' => $reference,
            ]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    private function secretKey(): string
    {
        $key = getenv('PAYSTACK_SECRET_KEY');
        if (!is_string($key) || preg_match('/\Ask_(?:test|live)_[A-Za-z0-9_-]+\z/D', $key) !== 1) {
            throw new RuntimeException('Configure a valid PAYSTACK_SECRET_KEY before enabling Paystack.');
        }

        return $key;
    }

    private function callbackUrl(): string
    {
        $configuredUrl = getenv('PAYSTACK_CALLBACK_URL');
        $appUrl = getenv('APP_URL');
        $url = is_string($configuredUrl) && trim($configuredUrl) !== ''
            ? trim($configuredUrl)
            : rtrim(is_string($appUrl) && $appUrl !== '' ? $appUrl : '', '/') . '/paystack-callback.php';
        $parts = parse_url($url);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        $isLocalHttpUrl = $scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
        if ($parts === false
            || !isset($parts['scheme'], $parts['host'])
            || ($scheme !== 'https' && !$isLocalHttpUrl)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])) {
            throw new RuntimeException('Configure a valid Paystack callback URL.');
        }

        return $url;
    }

    private function isPaystackCheckoutUrl(string $url): bool
    {
        $parts = parse_url($url);

        return $parts !== false
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && strtolower((string) ($parts['host'] ?? '')) === 'checkout.paystack.com'
            && !isset($parts['user'])
            && !isset($parts['pass']);
    }

    private static function decimalToMinorUnits(string $amount): int
    {
        if (preg_match('/\A([0-9]{1,8})(?:\.([0-9]{1,2}))?\z/D', $amount, $matches) !== 1) {
            throw new RuntimeException('The stored order amount is invalid.');
        }

        $whole = (int) $matches[1];
        $fraction = isset($matches[2]) ? str_pad($matches[2], 2, '0') : '00';

        return ($whole * 100) + (int) $fraction;
    }
}
