<?php
// backend/controllers/PaymentController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/PaymentGatewayModel.php';
require_once __DIR__ . '/../utils/PaymentGatewayService.php';

class PaymentController extends BaseController {
    private PaymentGatewayModel $model;

    public function __construct() {
        $this->model = new PaymentGatewayModel();
    }

    /**
     * POST ?action=create_payment_intent
     * Body: { type: 'cuota' | 'licencia', cuotaId?, communityId?, planId? }
     */
    public function createPaymentIntent(): void {
        $this->requireMethod('POST');
        $body = $this->getJsonInput();
        $type = strtolower(trim((string)($body['type'] ?? '')));
        $actorId = (int)($this->auth['id_u'] ?? 0);
        $actorRoleId = (int)($this->auth['role'] ?? 0);
        $actorRole = $actorRoleId === self::ROLE_RESIDENT ? 'RESIDENTE' : 'ADMIN';
        $actorEmail = (string)($this->auth['email'] ?? '');

        try {
            if ($type === 'cuota') {
                $cuotaId = (int)($body['cuotaId'] ?? 0);
                if ($cuotaId <= 0) {
                    Response::error('cuotaId requerido para pago individual.', 422);
                }
                $res = $this->model->createCuotaPaymentIntent($actorId, $actorRole, $cuotaId);
                Response::json($res, 201);
            }

            if ($type === 'licencia') {
                if (!in_array($actorRoleId, [self::ROLE_ADMIN, self::ROLE_ADMIN_GENERAL], true)) {
                    Response::error('Solo un Administrador puede pagar o renovar la licencia del fraccionamiento.', 403);
                }
                $commId = $this->resolveCommunityId(isset($body['communityId']) ? (int)$body['communityId'] : null);
                $planId = isset($body['planId']) ? (int)$body['planId'] : null;
                $res = $this->model->createLicensePaymentIntent($actorId, $actorEmail, $commId, $planId);
                Response::json($res, 201);
            }

            Response::error("Tipo de pago inválido (usa 'cuota' o 'licencia').", 422);
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (RuntimeException $e) {
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? $e->getCode() : 400;
            Response::error($e->getMessage(), $code);
        }
    }

    /**
     * POST ?action=create_checkout
     * Body: { type: 'cuota' | 'licencia', cuotaId?, communityId?, planId?, returnUrl? }
     */
    public function createCheckout(): void {
        $this->requireMethod('POST');
        $body = $this->getJsonInput();
        $type = strtolower(trim((string)($body['type'] ?? '')));
        $actorId = (int)($this->auth['id_u'] ?? 0);
        $actorRoleId = (int)($this->auth['role'] ?? 0);
        $actorRole = $actorRoleId === self::ROLE_RESIDENT ? 'RESIDENTE' : 'ADMIN';
        $actorEmail = (string)($this->auth['email'] ?? '');

        $defaultBase = rtrim((string)heylex_env('APP_PUBLIC_URL', 'http://localhost/heylexOpcion2'), '/');
        $returnUrl = trim((string)($body['returnUrl'] ?? ''));
        if ($returnUrl === '' || !preg_match('#^https?://#i', $returnUrl)) {
            $returnUrl = $defaultBase . ($type === 'licencia' ? '/admin.html' : '/index.html');
        }

        try {
            if ($type === 'cuota') {
                $cuotaId = (int)($body['cuotaId'] ?? 0);
                if ($cuotaId <= 0) {
                    Response::error('cuotaId requerido para pago individual.', 422);
                }
                $res = $this->model->createCuotaCheckout($actorId, $actorRole, $cuotaId, $returnUrl);
                Response::json($res, 201);
            }

            if ($type === 'licencia') {
                if (!in_array($actorRoleId, [self::ROLE_ADMIN, self::ROLE_ADMIN_GENERAL], true)) {
                    Response::error('Solo un Administrador puede pagar o renovar la licencia del fraccionamiento.', 403);
                }
                $commId = $this->resolveCommunityId(isset($body['communityId']) ? (int)$body['communityId'] : null);
                $planId = isset($body['planId']) ? (int)$body['planId'] : null;
                $res = $this->model->createLicenseCheckout($actorId, $actorEmail, $commId, $planId, $returnUrl);
                Response::json($res, 201);
            }

            Response::error("Tipo de checkout inválido (usa 'cuota' o 'licencia').", 422);
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 422);
        } catch (RuntimeException $e) {
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? $e->getCode() : 400;
            Response::error($e->getMessage(), $code);
        }
    }

    /**
     * GET ?action=checkout_status&session_id=...
     */
    public function checkoutStatus(): void {
        $this->requireMethod('GET');
        $sessionId = trim((string)($_GET['session_id'] ?? ''));
        if ($sessionId === '') {
            Response::error('session_id requerido.', 422);
        }
        try {
            $actorRole = ((int)($this->auth['role'] ?? 0) === self::ROLE_RESIDENT) ? 'RESIDENTE' : 'ADMIN';
            $res = $this->model->getIntentStatus($sessionId, (int)($this->auth['id_u'] ?? 0), $actorRole);
            Response::json($res);
        } catch (RuntimeException $e) {
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? $e->getCode() : 404;
            Response::error($e->getMessage(), $code);
        }
    }

    /**
     * GET ?action=public_plans (catálogo de planes cobrables para Administrador Local y General)
     */
    public function publicPlans(): void {
        $this->requireMethod('GET');
        Response::json($this->model->listActivePlans());
    }

    /**
     * POST ?action=payment_webhook (Pública, verificada por Stripe-Signature HMAC-SHA256)
     */
    public function webhook(): void {
        $this->requireMethod('POST');
        $rawBody = file_get_contents('php://input') ?: '';
        $sigHeader = (string)($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');

        if (!PaymentGatewayService::verifyStripeSignature($rawBody, $sigHeader)) {
            Response::error('Firma de webhook inválida.', 401);
        }

        $event = json_decode($rawBody, true);
        if (!is_array($event)) {
            Response::error('Payload JSON inválido.', 400);
        }

        $eventType = (string)($event['type'] ?? '');
        $obj = $event['data']['object'] ?? [];

        if ($eventType === 'payment_intent.payment_failed') {
            $piId = (string)($obj['id'] ?? '');
            if ($piId !== '') {
                $this->model->markIntentFailed($piId, $event);
            }
            Response::json(['received' => true, 'failed' => true]);
        }

        if ($eventType === 'payment_intent.succeeded') {
            $piId = (string)($obj['id'] ?? '');
            if ($piId === '') {
                Response::json(['received' => true, 'ignored' => 'empty_pi']);
            }
            try {
                $res = $this->model->fulfillIntent($piId, $piId, $event);
                Response::json(['received' => true, 'result' => $res]);
            } catch (RuntimeException $e) {
                $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? $e->getCode() : 400;
                Response::error($e->getMessage(), $code);
            }
        }

        if ($eventType !== 'checkout.session.completed' && $eventType !== 'checkout.session.async_payment_succeeded') {
            Response::json(['received' => true, 'ignored' => $eventType]);
        }

        $sessionObj = $obj;
        $sessionId = (string)($sessionObj['id'] ?? '');
        $paymentStatus = (string)($sessionObj['payment_status'] ?? 'paid');
        $paymentRef = (string)($sessionObj['payment_intent'] ?? $sessionId);

        if ($sessionId === '' || $paymentStatus !== 'paid') {
            Response::json(['received' => true, 'pending' => true]);
        }

        try {
            $res = $this->model->fulfillIntent($sessionId, $paymentRef, $event);
            Response::json(['received' => true, 'result' => $res]);
        } catch (RuntimeException $e) {
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? $e->getCode() : 400;
            Response::error($e->getMessage(), $code);
        }
    }

    /**
     * POST ?action=sandbox_confirm_checkout (solo activo cuando PAYMENT_PROVIDER=sandbox)
     */
    public function sandboxConfirm(): void {
        $this->requireMethod('POST');
        $body = $this->getJsonInput();
        $sessionId = trim((string)($body['sessionId'] ?? ''));
        if ($sessionId === '') {
            Response::error('sessionId requerido.', 422);
        }
        try {
            // Verifica propiedad y que el intento realmente sea de proveedor sandbox
            $actorRole = ((int)($this->auth['role'] ?? 0) === self::ROLE_RESIDENT) ? 'RESIDENTE' : 'ADMIN';
            $intent = $this->model->getIntentStatus($sessionId, (int)($this->auth['id_u'] ?? 0), $actorRole);
            if (($intent['provider'] ?? '') !== 'sandbox') {
                Response::error('Confirmación sandbox deshabilitada para pagos reales de Stripe.', 403);
            }
            $res = $this->model->fulfillIntent($sessionId, 'pi_sandbox_' . substr(md5($sessionId), 0, 12), ['sandbox' => true]);
            Response::json($res);
        } catch (RuntimeException $e) {
            $code = ($e->getCode() >= 400 && $e->getCode() < 600) ? $e->getCode() : 400;
            Response::error($e->getMessage(), $code);
        }
    }
}
