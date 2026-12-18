<?php
// backend/utils/PaymentGatewayService.php
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

class PaymentGatewayService {
    /**
     * Retorna el proveedor activo: 'stripe' o 'sandbox'.
     */
    public static function getProvider(): string {
        $provider = strtolower(trim((string)heylex_env('PAYMENT_PROVIDER', 'stripe')));
        $secretKey = trim((string)heylex_env('STRIPE_SECRET_KEY', ''));
        if ($provider === 'sandbox' || $secretKey === '' || str_contains($secretKey, 'reemplaza_con_tu_llave')) {
            return 'sandbox';
        }
        return 'stripe';
    }

    public static function getWebhookSecret(): string {
        $sec = trim((string)heylex_env('STRIPE_WEBHOOK_SECRET', ''));
        if ($sec === '' || str_contains($sec, 'reemplaza_con_tu_secreto')) {
            return (string)heylex_env('HEYLEX_JWT_SECRET', 'heylex-sandbox-webhook-secret');
        }
        return $sec;
    }

    /**
     * Crea una sesión de Stripe Checkout (o Sandbox) vía REST cURL sin SDK externo.
     *
     * @return array{provider: string, sessionId: string, checkoutUrl: string}
     */
    public static function createCheckoutSession(array $params): array {
        $provider = self::getProvider();
        $amountCents = (int)round(((float)$params['amount']) * 100);
        if ($amountCents < 100) {
            throw new InvalidArgumentException('El monto mínimo para pago en línea es $1.00 MXN.');
        }

        if ($provider === 'sandbox') {
            $sessionId = 'cs_sandbox_' . bin2hex(random_bytes(12));
            $sep = str_contains((string)$params['successUrl'], '?') ? '&' : '?';
            $checkoutUrl = $params['successUrl'] . $sep . 'sandbox_checkout=1&session_id=' . urlencode($sessionId);
            return [
                'provider'    => 'sandbox',
                'sessionId'   => $sessionId,
                'checkoutUrl' => $checkoutUrl,
            ];
        }

        $secretKey = trim((string)heylex_env('STRIPE_SECRET_KEY', ''));
        $postFields = http_build_query([
            'mode'                               => 'payment',
            'success_url'                        => $params['successUrl'],
            'cancel_url'                         => $params['cancelUrl'],
            'customer_email'                     => $params['customerEmail'] ?? '',
            'client_reference_id'                => (string)$params['clientReference'],
            'line_items[0][price_data][currency]' => 'mxn',
            'line_items[0][price_data][unit_amount]' => $amountCents,
            'line_items[0][price_data][product_data][name]' => (string)$params['title'],
            'line_items[0][price_data][product_data][description]' => (string)($params['description'] ?? 'Pago HEYLEX'),
            'line_items[0][quantity]'            => 1,
            'metadata[tipo_intent]'              => (string)$params['tipoIntent'],
            'metadata[id_se]'                    => (string)$params['communityId'],
            'metadata[id_u]'                     => (string)$params['userId'],
            'metadata[id_cuo]'                   => (string)($params['cuotaId'] ?? ''),
            'metadata[id_lic]'                   => (string)($params['licenseId'] ?? ''),
            'metadata[id_plan]'                  => (string)($params['planId'] ?? ''),
        ]);

        $ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $secretKey,
                'Content-Type: application/x-www-form-urlencoded',
            ],
        ]);
        $raw = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $httpCode >= 400) {
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            $msg = $decoded['error']['message'] ?? ($curlErr ?: 'Error al conectar con Stripe Checkout');
            throw new RuntimeException('Stripe Checkout: ' . $msg, 502);
        }

        $data = json_decode((string)$raw, true);
        if (empty($data['id']) || empty($data['url'])) {
            throw new RuntimeException('Respuesta inválida de Stripe Checkout.', 502);
        }

        return [
            'provider'    => 'stripe',
            'sessionId'   => (string)$data['id'],
            'checkoutUrl' => (string)$data['url'],
        ];
    }

    /**
     * Verifica la firma HMAC-SHA256 estilo Stripe (`t=timestamp,v1=signature`).
     */
    public static function verifyStripeSignature(string $payload, string $sigHeader, int $toleranceSeconds = 300): bool {
        if ($sigHeader === '') {
            return false;
        }
        $parts = [];
        foreach (explode(',', $sigHeader) as $item) {
            $kv = explode('=', trim($item), 2);
            if (count($kv) === 2) {
                $parts[$kv[0]][] = $kv[1];
            }
        }
        $timestamp = isset($parts['t'][0]) ? (int)$parts['t'][0] : 0;
        $signatures = $parts['v1'] ?? [];
        if ($timestamp <= 0 || empty($signatures)) {
            return false;
        }
        if (abs(time() - $timestamp) > $toleranceSeconds) {
            return false;
        }

        $signedPayload = $timestamp . '.' . $payload;
        $expected = hash_hmac('sha256', $signedPayload, self::getWebhookSecret());
        foreach ($signatures as $sig) {
            if (hash_equals($expected, $sig)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Genera firma Stripe-Signature válida para pruebas automatizadas / sandbox.
     */
    public static function buildSignatureHeader(string $payload, ?int $timestamp = null): string {
        $ts = $timestamp ?? time();
        $v1 = hash_hmac('sha256', $ts . '.' . $payload, self::getWebhookSecret());
        return "t={$ts},v1={$v1}";
    }
}
