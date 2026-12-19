<?php
// backend/utils/PaymentGatewayService.php
declare(strict_types=1);

require_once __DIR__ . '/../config/env.php';

class PaymentGatewayService {
    /**
     * Retorna el proveedor activo: 'stripe' (por defecto) o 'sandbox' (solo si se configura explícitamente).
     */
    public static function getProvider(): string {
        $provider = strtolower(trim((string)heylex_env('PAYMENT_PROVIDER', 'stripe')));
        return $provider === 'sandbox' ? 'sandbox' : 'stripe';
    }

    public static function getSecretKey(): string {
        $sk = trim((string)heylex_env('STRIPE_SECRET_KEY', ''));
        if ($sk === '' || str_contains($sk, 'reemplaza_con_tu_llave')) {
            return '';
        }
        return $sk;
    }

    public static function getPublishableKey(): string {
        $pk = trim((string)heylex_env('STRIPE_PUBLISHABLE_KEY', ''));
        if ($pk === '' || str_contains($pk, 'reemplaza_con_tu_llave')) {
            return '';
        }
        return $pk;
    }

    public static function getWebhookSecret(): string {
        $sec = trim((string)heylex_env('STRIPE_WEBHOOK_SECRET', ''));
        if ($sec === '' || str_contains($sec, 'reemplaza_con_tu_secreto')) {
            // Fail-closed en modo Stripe: nunca aceptar secreto por defecto ni reutilizar el secreto JWT
            if (self::getProvider() === 'stripe') {
                return '';
            }
            return (string)heylex_env('HEYLEX_JWT_SECRET', '');
        }
        return $sec;
    }

    public static function getThreeDSecureMode(): string {
        $mode = strtolower(trim((string)heylex_env('STRIPE_3DS_MODE', 'automatic')));
        return in_array($mode, ['automatic', 'any'], true) ? $mode : 'automatic';
    }

    /**
     * Diagnóstico seguro (solo booleanos, nunca expone llaves) para ?action=status.
     */
    public static function getConfigDiagnostics(): array {
        $provider = self::getProvider();
        $pk = self::getPublishableKey();
        $sk = self::getSecretKey();
        $whRaw = trim((string)heylex_env('STRIPE_WEBHOOK_SECRET', ''));
        $whOk = ($whRaw !== '' && !str_contains($whRaw, 'reemplaza_con_tu_secreto'));

        $mode = 'sandbox';
        if ($provider === 'stripe') {
            if ($pk === '' || $sk === '') {
                $mode = 'misconfigured';
            } elseif (str_starts_with($sk, 'sk_live_') && str_starts_with($pk, 'pk_live_')) {
                $mode = 'live';
            } else {
                $mode = 'test';
            }
        }

        return [
            'provider'              => $provider,
            'mode'                  => $mode,
            'threeDSecureMode'      => self::getThreeDSecureMode(),
            'publishableConfigured' => $pk !== '',
            'secretConfigured'      => $sk !== '',
            'webhookConfigured'     => $whOk,
        ];
    }

    /**
     * Crea un Stripe PaymentIntent (para Stripe Payment Element incrustado) o un intent Sandbox explícito.
     *
     * @return array{provider: string, intentId: string, clientSecret: string, publishableKey: string}
     */
    public static function createPaymentIntent(array $params): array {
        $provider = self::getProvider();
        $amountCents = (int)round(((float)$params['amount']) * 100);
        if ($amountCents < 100) {
            throw new InvalidArgumentException('El monto mínimo para pago en línea es $1.00 MXN.');
        }

        if ($provider === 'sandbox') {
            $intentId = 'pi_sandbox_' . bin2hex(random_bytes(12));
            return [
                'provider'       => 'sandbox',
                'intentId'       => $intentId,
                'clientSecret'   => $intentId . '_secret_' . bin2hex(random_bytes(8)),
                'publishableKey' => '',
            ];
        }

        $secretKey = self::getSecretKey();
        $publishableKey = self::getPublishableKey();
        if ($secretKey === '') {
            throw new RuntimeException('Configuración de Stripe incompleta: falta STRIPE_SECRET_KEY en heylex.env.php o env.local.php.', 503);
        }
        if ($publishableKey === '') {
            throw new RuntimeException('Configuración de Stripe incompleta: falta STRIPE_PUBLISHABLE_KEY (pk_test_... o pk_live_...) en heylex.env.php o env.local.php.', 503);
        }
        $fields = [
            'amount'                                                => $amountCents,
            'currency'                                              => 'mxn',
            'description'                                           => trim((string)$params['title'] . ' — ' . (string)($params['description'] ?? 'HEYLEX')),
            'automatic_payment_methods[enabled]'                    => 'true',
            'automatic_payment_methods[allow_redirects]'            => 'always',
            'payment_method_options[card][request_three_d_secure]'  => self::getThreeDSecureMode(),
            'metadata[tipo_intent]'                                 => (string)$params['tipoIntent'],
            'metadata[id_se]'                                       => (string)$params['communityId'],
            'metadata[id_u]'                                        => (string)$params['userId'],
            'metadata[id_cuo]'                                      => (string)($params['cuotaId'] ?? ''),
            'metadata[id_lic]'                                      => (string)($params['licenseId'] ?? ''),
            'metadata[id_plan]'                                     => (string)($params['planId'] ?? ''),
        ];
        if (!empty($params['clientIp'])) {
            $fields['metadata[client_ip]'] = substr((string)$params['clientIp'], 0, 64);
        }
        if (!empty($params['userAgent'])) {
            $fields['metadata[user_agent]'] = substr((string)$params['userAgent'], 0, 200);
        }
        $email = trim((string)($params['customerEmail'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $fields['receipt_email'] = $email;
        }

        $headers = [
            'Authorization: Bearer ' . $secretKey,
            'Content-Type: application/x-www-form-urlencoded',
        ];
        if (!empty($params['idempotencyKey'])) {
            $headers[] = 'Idempotency-Key: ' . preg_replace('/[^a-zA-Z0-9_\-:]/', '', (string)$params['idempotencyKey']);
        }

        $ch = curl_init('https://api.stripe.com/v1/payment_intents');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query($fields),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        $raw = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $httpCode >= 400) {
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            $msg = $decoded['error']['message'] ?? ($curlErr ?: 'Error al crear PaymentIntent en Stripe');
            throw new RuntimeException('Stripe PaymentIntent: ' . $msg, 502);
        }

        $data = json_decode((string)$raw, true);
        if (empty($data['id']) || empty($data['client_secret'])) {
            throw new RuntimeException('Respuesta inválida de Stripe PaymentIntent.', 502);
        }

        return [
            'provider'       => 'stripe',
            'intentId'       => (string)$data['id'],
            'clientSecret'   => (string)$data['client_secret'],
            'publishableKey' => $publishableKey,
        ];
    }

    /**
     * Consulta un PaymentIntent directamente en Stripe API para conciliación inmediata en servidor.
     */
    public static function retrievePaymentIntent(string $intentId): ?array {
        $secretKey = trim((string)heylex_env('STRIPE_SECRET_KEY', ''));
        if ($secretKey === '' || str_contains($secretKey, 'reemplaza_con_tu_llave') || !str_starts_with($intentId, 'pi_')) {
            return null;
        }
        $ch = curl_init('https://api.stripe.com/v1/payment_intents/' . rawurlencode($intentId));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $secretKey],
        ]);
        $raw = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false || $httpCode >= 400) {
            return null;
        }
        $decoded = json_decode((string)$raw, true);
        return is_array($decoded) ? $decoded : null;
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

        $secretKey = self::getSecretKey();
        if ($secretKey === '') {
            throw new RuntimeException('Configuración de Stripe incompleta: falta STRIPE_SECRET_KEY en heylex.env.php o env.local.php.', 503);
        }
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

        $checkoutHeaders = [
            'Authorization: Bearer ' . $secretKey,
            'Content-Type: application/x-www-form-urlencoded',
        ];
        if (!empty($params['idempotencyKey'])) {
            $checkoutHeaders[] = 'Idempotency-Key: ' . preg_replace('/[^a-zA-Z0-9_\-:]/', '', (string)$params['idempotencyKey']);
        }
        $ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postFields,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => $checkoutHeaders,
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

        $secret = self::getWebhookSecret();
        if ($secret === '') {
            error_log('[HEYLEX SECURITY] Webhook rechazado: STRIPE_WEBHOOK_SECRET no está configurado.');
            return false;
        }
        $signedPayload = $timestamp . '.' . $payload;
        $expected = hash_hmac('sha256', $signedPayload, $secret);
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
