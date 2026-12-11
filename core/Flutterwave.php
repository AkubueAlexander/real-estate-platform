<?php
declare(strict_types=1);

final class Flutterwave
{
    private const BASE_URL = 'https://api.flutterwave.com/v3';

    private static function secretKey(): string
    {
        return (string)(app_config()['payments']['flutterwave']['secret_key'] ?? '');
    }

    public static function secretHash(): string
    {
        return (string)(app_config()['payments']['flutterwave']['secret_hash'] ?? '');
    }

    public static function initialize(string $email, string $name, float $amount, string $reference, string $redirectUrl, array $meta = []): array
    {
        $secretKey = self::secretKey();
        if ($secretKey === '') {
            return ['status' => 'error', 'message' => 'Payment gateway is not configured yet. Please try again later.'];
        }

        $payload = [
            'tx_ref' => $reference,
            'amount' => $amount,
            'currency' => 'NGN',
            'redirect_url' => $redirectUrl,
            'customer' => ['email' => $email, 'name' => $name],
            'customizations' => ['title' => 'EstateXchange', 'description' => 'Agent points/subscription purchase'],
            'meta' => $meta,
        ];

        $response = self::request('POST', '/payments', $secretKey, $payload);
        if ($response === null) {
            return ['status' => 'error', 'message' => 'Could not reach the payment gateway. Please try again.'];
        }
        return $response;
    }

    public static function verify(string $transactionId): array
    {
        $secretKey = self::secretKey();
        if ($secretKey === '') {
            return ['status' => 'error', 'message' => 'Payment gateway is not configured yet.'];
        }

        $response = self::request('GET', '/transactions/' . rawurlencode($transactionId) . '/verify', $secretKey);
        if ($response === null) {
            return ['status' => 'error', 'message' => 'Could not reach the payment gateway to verify this transaction.'];
        }
        return $response;
    }

    private static function request(string $method, string $path, string $secretKey, array $payload = []): ?array
    {
        $ch = curl_init(self::BASE_URL . $path);
        $headers = ['Authorization: Bearer ' . $secretKey, 'Content-Type: application/json'];

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CUSTOMREQUEST => $method,
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        }

        $body = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false || $error !== '') {
            error_log('Flutterwave request failed: ' . $error);
            return null;
        }

        $decoded = json_decode((string)$body, true);
        return is_array($decoded) ? $decoded : null;
    }
}
