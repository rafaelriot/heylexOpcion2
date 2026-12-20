<?php
// backend/models/PaymentGatewayModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_once __DIR__ . '/../utils/PaymentGatewayService.php';

class PaymentGatewayModel extends BaseModel {
    private const RATE_LIMIT_MAX_ATTEMPTS = 10;
    private const RATE_LIMIT_WINDOW_MINUTES = 10;

    /**
     * Protección anti card-testing: limita la creación de sesiones/intents de pago por usuario en ventana móvil.
     */
    private function assertPaymentRateLimit(int $actorUserId): void {
        if ($actorUserId <= 0) {
            return;
        }
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM apppagos_intentos
            WHERE id_u = ?
              AND fechaalta_intent >= DATE_SUB(NOW(), INTERVAL " . self::RATE_LIMIT_WINDOW_MINUTES . " MINUTE)
        ");
        $stmt->execute([$actorUserId]);
        $recent = (int)$stmt->fetchColumn();
        if ($recent >= self::RATE_LIMIT_MAX_ATTEMPTS) {
            throw new RuntimeException(
                'Demasiados intentos de pago en poco tiempo. Espera unos minutos antes de intentar nuevamente.',
                429
            );
        }
    }

    /**
     * Reutiliza un PaymentIntent de Stripe pendiente y vigente para la misma obligación/monto (evita intents duplicados).
     */
    private function findReusableStripeIntent(string $tipoIntent, int $communityId, ?int $cuotaId, ?int $planId, float $amount): ?array {
        if (PaymentGatewayService::getProvider() !== 'stripe') {
            return null;
        }
        if ($tipoIntent === 'cuota' && $cuotaId) {
            $stmt = $this->pdo->prepare("
                SELECT session_id_intent, monto_intent
                FROM apppagos_intentos
                WHERE tipo_intent = 'cuota'
                  AND id_cuo = ?
                  AND proveedor_intent = 'stripe'
                  AND estado_intent = 'pendiente'
                  AND session_id_intent LIKE 'pi_%'
                  AND fechaalta_intent >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                ORDER BY id_intent DESC
                LIMIT 1
            ");
            $stmt->execute([$cuotaId]);
        } else {
            $stmt = $this->pdo->prepare("
                SELECT session_id_intent, monto_intent
                FROM apppagos_intentos
                WHERE tipo_intent = 'licencia'
                  AND id_se = ?
                  AND id_plan = ?
                  AND proveedor_intent = 'stripe'
                  AND estado_intent = 'pendiente'
                  AND session_id_intent LIKE 'pi_%'
                  AND fechaalta_intent >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
                ORDER BY id_intent DESC
                LIMIT 1
            ");
            $stmt->execute([$communityId, (int)$planId]);
        }

        $row = $stmt->fetch();
        if (!$row || abs((float)$row['monto_intent'] - $amount) > 0.009) {
            return null;
        }

        $pi = PaymentGatewayService::retrievePaymentIntent((string)$row['session_id_intent']);
        if (!$pi || empty($pi['client_secret'])) {
            return null;
        }
        $reusableStatuses = ['requires_payment_method', 'requires_confirmation', 'requires_action'];
        if (!in_array((string)($pi['status'] ?? ''), $reusableStatuses, true)) {
            return null;
        }

        return [
            'provider'       => 'stripe',
            'intentId'       => (string)$pi['id'],
            'clientSecret'   => (string)$pi['client_secret'],
            'publishableKey' => PaymentGatewayService::getPublishableKey(),
        ];
    }

    /**
     * Inicia Checkout para pago individual de cuota de Residente (appcuotas).
     */
    public function createCuotaCheckout(int $actorUserId, string $actorRole, int $cuotaId, string $returnBaseUrl, bool $isGeneralAdmin = false, int $actorCommunityId = 0, array $audit = []): array {
        $this->assertPaymentRateLimit($actorUserId);

        $stmt = $this->pdo->prepare("
            SELECT c.*, u.email_u, u.nombre_u, u.apaterno_u, s.nombre_se
            FROM appcuotas c
            INNER JOIN usuarios u ON u.id_u = c.id_u
            LEFT JOIN servicios s ON s.id_se = c.id_se
            WHERE c.id_cuo = ? LIMIT 1
        ");
        $stmt->execute([$cuotaId]);
        $cuota = $stmt->fetch();
        if (!$cuota) {
            throw new RuntimeException('La cuota solicitada no existe.', 404);
        }

        $ownerId = (int)$cuota['id_u'];
        if ($actorRole === 'RESIDENTE' && $ownerId !== $actorUserId) {
            throw new RuntimeException('No tienes permiso para pagar la cuota de otro residente.', 403);
        }
        if ($actorRole !== 'RESIDENTE' && !$isGeneralAdmin && $actorCommunityId > 0 && (int)$cuota['id_se'] !== $actorCommunityId) {
            throw new RuntimeException('No tienes permiso para cobrar cuotas de otro fraccionamiento.', 403);
        }

        $estado = strtolower((string)$cuota['estado_cuo']);
        if (!in_array($estado, ['pendiente', 'vencida'], true)) {
            throw new RuntimeException("Esta cuota ya se encuentra en estado '{$estado}' y no requiere pago.", 409);
        }

        $amount = (float)$cuota['monto_cuo'];
        if ($amount <= 0) {
            throw new InvalidArgumentException('El monto de la cuota debe ser mayor a $0.00 MXN.');
        }

        $sep = str_contains($returnBaseUrl, '?') ? '&' : '?';
        $successUrl = $returnBaseUrl . $sep . 'payment=success&type=cuota&session_id={CHECKOUT_SESSION_ID}';
        $cancelUrl  = $returnBaseUrl . $sep . 'payment=cancelled&type=cuota';

        $session = PaymentGatewayService::createCheckoutSession([
            'amount'          => $amount,
            'customerEmail'   => (string)$cuota['email_u'],
            'clientReference' => "cuota:{$cuotaId}:u:{$ownerId}",
            'title'           => 'Cuota Condominal: ' . (string)$cuota['concepto_cuo'],
            'description'     => trim(($cuota['nombre_se'] ?? 'HEYLEX') . ' · ' . $cuota['nombre_u'] . ' ' . $cuota['apaterno_u']),
            'tipoIntent'      => 'cuota',
            'communityId'     => (int)$cuota['id_se'],
            'userId'          => $actorUserId,
            'cuotaId'         => $cuotaId,
            'successUrl'      => $successUrl,
            'cancelUrl'       => $cancelUrl,
            'idempotencyKey'  => 'chk_cuo_' . $cuotaId . '_' . $actorUserId . '_' . floor(time() / 30),
        ]);

        // En sandbox el placeholder {CHECKOUT_SESSION_ID} se reemplaza con el id generado
        $checkoutUrl = str_replace('{CHECKOUT_SESSION_ID}', urlencode($session['sessionId']), $session['checkoutUrl']);

        $this->pdo->prepare("
            INSERT INTO apppagos_intentos (
                tipo_intent, id_se, id_u, id_cuo, id_lic, id_plan,
                proveedor_intent, session_id_intent, monto_intent, moneda_intent, estado_intent, payload_json
            ) VALUES ('cuota', ?, ?, ?, NULL, NULL, ?, ?, ?, 'MXN', 'pendiente', ?)
        ")->execute([
            (int)$cuota['id_se'],
            $actorUserId,
            $cuotaId,
            $session['provider'],
            $session['sessionId'],
            $amount,
            json_encode(['audit' => $audit], JSON_UNESCAPED_UNICODE),
        ]);

        return [
            'provider'    => $session['provider'],
            'sessionId'   => $session['sessionId'],
            'checkoutUrl' => $checkoutUrl,
            'amount'      => $amount,
            'currency'    => 'MXN',
            'type'        => 'cuota',
        ];
    }

    /**
     * Inicia Checkout para pago / renovación de Licencia SaaS del Fraccionamiento (applicencias + appplanes).
     */
    public function createLicenseCheckout(int $actorUserId, string $actorEmail, int $communityId, ?int $planId, string $returnBaseUrl, array $audit = []): array {
        $this->assertPaymentRateLimit($actorUserId);
        $stmtLic = $this->pdo->prepare("
            SELECT s.id_se, s.nombre_se, l.id_lic, l.id_plan AS current_plan_id, l.estado_lic, l.fechavencimiento_lic
            FROM servicios s
            LEFT JOIN applicencias l ON l.id_lic = s.id_li AND l.activo_lic = 'y'
            WHERE s.id_se = ? AND s.activo_se = 'y'
            LIMIT 1
        ");
        $stmtLic->execute([$communityId]);
        $comm = $stmtLic->fetch();
        if (!$comm) {
            throw new RuntimeException('Fraccionamiento no encontrado.', 404);
        }

        $targetPlanId = ($planId && $planId > 0) ? $planId : (int)($comm['current_plan_id'] ?? 0);
        if ($targetPlanId <= 0) {
            // Tomar el plan activo por defecto (PRO o el primero disponible)
            $stmtDef = $this->pdo->query("SELECT id_plan FROM appplanes WHERE activo_plan = 'y' ORDER BY (codigo_plan = 'PRO') DESC, id_plan ASC LIMIT 1");
            $targetPlanId = (int)$stmtDef->fetchColumn();
        }

        $stmtPlan = $this->pdo->prepare("SELECT * FROM appplanes WHERE id_plan = ? AND activo_plan = 'y' LIMIT 1");
        $stmtPlan->execute([$targetPlanId]);
        $plan = $stmtPlan->fetch();
        if (!$plan) {
            throw new RuntimeException('Plan SaaS no encontrado o inactivo.', 404);
        }

        $amount = (float)$plan['precio_plan'];
        if ($amount <= 0) {
            throw new InvalidArgumentException('El plan seleccionado no tiene un precio cobrable configurado.');
        }

        $licId = (int)($comm['id_lic'] ?? 0);
        $sep = str_contains($returnBaseUrl, '?') ? '&' : '?';
        $successUrl = $returnBaseUrl . $sep . 'payment=success&type=licencia&session_id={CHECKOUT_SESSION_ID}';
        $cancelUrl  = $returnBaseUrl . $sep . 'payment=cancelled&type=licencia';

        $session = PaymentGatewayService::createCheckoutSession([
            'amount'          => $amount,
            'customerEmail'   => $actorEmail,
            'clientReference' => "licencia:{$communityId}:plan:{$targetPlanId}",
            'title'           => 'Licencia HEYLEX: ' . (string)$plan['nombre_plan'],
            'description'     => trim((string)$comm['nombre_se'] . ' · ' . (int)$plan['duracion_meses_plan'] . ' meses · Hasta ' . (int)$plan['max_activaciones_plan'] . ' residentes'),
            'tipoIntent'      => 'licencia',
            'communityId'     => $communityId,
            'userId'          => $actorUserId,
            'licenseId'       => $licId > 0 ? $licId : null,
            'planId'          => $targetPlanId,
            'successUrl'      => $successUrl,
            'cancelUrl'       => $cancelUrl,
            'idempotencyKey'  => 'chk_lic_' . $communityId . '_' . $targetPlanId . '_' . floor(time() / 30),
        ]);

        $checkoutUrl = str_replace('{CHECKOUT_SESSION_ID}', urlencode($session['sessionId']), $session['checkoutUrl']);

        $this->pdo->prepare("
            INSERT INTO apppagos_intentos (
                tipo_intent, id_se, id_u, id_cuo, id_lic, id_plan,
                proveedor_intent, session_id_intent, monto_intent, moneda_intent, estado_intent, payload_json
            ) VALUES ('licencia', ?, ?, NULL, ?, ?, ?, ?, ?, 'MXN', 'pendiente', ?)
        ")->execute([
            $communityId,
            $actorUserId,
            $licId > 0 ? $licId : null,
            $targetPlanId,
            $session['provider'],
            $session['sessionId'],
            $amount,
            json_encode(['audit' => $audit], JSON_UNESCAPED_UNICODE),
        ]);

        return [
            'provider'    => $session['provider'],
            'sessionId'   => $session['sessionId'],
            'checkoutUrl' => $checkoutUrl,
            'amount'      => $amount,
            'currency'    => 'MXN',
            'type'        => 'licencia',
            'planName'    => (string)$plan['nombre_plan'],
        ];
    }

    /**
     * Crea un Stripe PaymentIntent (para modal propio de HEYLEX con Payment Element) para cuota individual.
     */
    public function createCuotaPaymentIntent(int $actorUserId, string $actorRole, int $cuotaId, bool $isGeneralAdmin = false, int $actorCommunityId = 0, array $audit = []): array {
        $this->assertPaymentRateLimit($actorUserId);

        $stmt = $this->pdo->prepare("
            SELECT c.*, u.email_u, u.nombre_u, u.apaterno_u, s.nombre_se
            FROM appcuotas c
            INNER JOIN usuarios u ON u.id_u = c.id_u
            LEFT JOIN servicios s ON s.id_se = c.id_se
            WHERE c.id_cuo = ? LIMIT 1
        ");
        $stmt->execute([$cuotaId]);
        $cuota = $stmt->fetch();
        if (!$cuota) {
            throw new RuntimeException('La cuota solicitada no existe.', 404);
        }

        $ownerId = (int)$cuota['id_u'];
        if ($actorRole === 'RESIDENTE' && $ownerId !== $actorUserId) {
            throw new RuntimeException('No tienes permiso para pagar la cuota de otro residente.', 403);
        }
        if ($actorRole !== 'RESIDENTE' && !$isGeneralAdmin && $actorCommunityId > 0 && (int)$cuota['id_se'] !== $actorCommunityId) {
            throw new RuntimeException('No tienes permiso para cobrar cuotas de otro fraccionamiento.', 403);
        }

        $estado = strtolower((string)$cuota['estado_cuo']);
        if (!in_array($estado, ['pendiente', 'vencida'], true)) {
            throw new RuntimeException("Esta cuota ya se encuentra en estado '{$estado}' y no requiere pago.", 409);
        }

        $amount = (float)$cuota['monto_cuo'];
        if ($amount <= 0) {
            throw new InvalidArgumentException('El monto de la cuota debe ser mayor a $0.00 MXN.');
        }

        $title = 'Cuota Condominal: ' . (string)$cuota['concepto_cuo'];
        $description = trim(($cuota['nombre_se'] ?? 'HEYLEX') . ' · ' . $cuota['nombre_u'] . ' ' . $cuota['apaterno_u']);

        $reused = $this->findReusableStripeIntent('cuota', (int)$cuota['id_se'], $cuotaId, null, $amount);
        if ($reused) {
            $intent = $reused;
        } else {
            $intent = PaymentGatewayService::createPaymentIntent([
                'amount'         => $amount,
                'customerEmail'  => (string)$cuota['email_u'],
                'title'          => $title,
                'description'    => $description,
                'tipoIntent'     => 'cuota',
                'communityId'    => (int)$cuota['id_se'],
                'userId'         => $actorUserId,
                'cuotaId'        => $cuotaId,
                'clientIp'       => $audit['clientIp'] ?? '',
                'userAgent'      => $audit['userAgent'] ?? '',
                'idempotencyKey' => 'pi_cuo_' . $cuotaId . '_' . $actorUserId . '_' . floor(time() / 30),
            ]);

            $this->pdo->prepare("
                INSERT INTO apppagos_intentos (
                    tipo_intent, id_se, id_u, id_cuo, id_lic, id_plan,
                    proveedor_intent, session_id_intent, monto_intent, moneda_intent, estado_intent, payload_json
                ) VALUES ('cuota', ?, ?, ?, NULL, NULL, ?, ?, ?, 'MXN', 'pendiente', ?)
                ON DUPLICATE KEY UPDATE monto_intent = VALUES(monto_intent)
            ")->execute([
                (int)$cuota['id_se'],
                $actorUserId,
                $cuotaId,
                $intent['provider'],
                $intent['intentId'],
                $amount,
                json_encode(['audit' => $audit], JSON_UNESCAPED_UNICODE),
            ]);
        }

        return [
            'provider'       => $intent['provider'],
            'intentId'       => $intent['intentId'],
            'clientSecret'   => $intent['clientSecret'],
            'publishableKey' => $intent['publishableKey'],
            'amount'         => $amount,
            'currency'       => 'MXN',
            'type'           => 'cuota',
            'title'          => $title,
            'description'    => $description,
            'customerEmail'  => (string)$cuota['email_u'],
        ];
    }

    /**
     * Crea un Stripe PaymentIntent (para modal propio de HEYLEX) para Licencia SaaS del Fraccionamiento.
     */
    public function createLicensePaymentIntent(int $actorUserId, string $actorEmail, int $communityId, ?int $planId, array $audit = []): array {
        $this->assertPaymentRateLimit($actorUserId);

        $stmtLic = $this->pdo->prepare("
            SELECT s.id_se, s.nombre_se, l.id_lic, l.id_plan AS current_plan_id
            FROM servicios s
            LEFT JOIN applicencias l ON l.id_lic = s.id_li AND l.activo_lic = 'y'
            WHERE s.id_se = ? AND s.activo_se = 'y'
            LIMIT 1
        ");
        $stmtLic->execute([$communityId]);
        $comm = $stmtLic->fetch();
        if (!$comm) {
            throw new RuntimeException('Fraccionamiento no encontrado.', 404);
        }

        $targetPlanId = ($planId && $planId > 0) ? $planId : (int)($comm['current_plan_id'] ?? 0);
        if ($targetPlanId <= 0) {
            $stmtDef = $this->pdo->query("SELECT id_plan FROM appplanes WHERE activo_plan = 'y' ORDER BY (codigo_plan = 'PRO') DESC, id_plan ASC LIMIT 1");
            $targetPlanId = (int)$stmtDef->fetchColumn();
        }

        $stmtPlan = $this->pdo->prepare("SELECT * FROM appplanes WHERE id_plan = ? AND activo_plan = 'y' LIMIT 1");
        $stmtPlan->execute([$targetPlanId]);
        $plan = $stmtPlan->fetch();
        if (!$plan) {
            throw new RuntimeException('Plan SaaS no encontrado o inactivo.', 404);
        }

        $amount = (float)$plan['precio_plan'];
        if ($amount <= 0) {
            throw new InvalidArgumentException('El plan seleccionado no tiene un precio cobrable configurado.');
        }

        $licId = (int)($comm['id_lic'] ?? 0);
        $title = 'Licencia HEYLEX: ' . (string)$plan['nombre_plan'];
        $description = trim((string)$comm['nombre_se'] . ' · ' . (int)$plan['duracion_meses_plan'] . ' meses · Hasta ' . (int)$plan['max_activaciones_plan'] . ' residentes');

        $reused = $this->findReusableStripeIntent('licencia', $communityId, null, $targetPlanId, $amount);
        if ($reused) {
            $intent = $reused;
        } else {
            $intent = PaymentGatewayService::createPaymentIntent([
                'amount'         => $amount,
                'customerEmail'  => $actorEmail,
                'title'          => $title,
                'description'    => $description,
                'tipoIntent'     => 'licencia',
                'communityId'    => $communityId,
                'userId'         => $actorUserId,
                'licenseId'      => $licId > 0 ? $licId : null,
                'planId'         => $targetPlanId,
                'clientIp'       => $audit['clientIp'] ?? '',
                'userAgent'      => $audit['userAgent'] ?? '',
                'idempotencyKey' => 'pi_lic_' . $communityId . '_' . $targetPlanId . '_' . floor(time() / 30),
            ]);

            $this->pdo->prepare("
                INSERT INTO apppagos_intentos (
                    tipo_intent, id_se, id_u, id_cuo, id_lic, id_plan,
                    proveedor_intent, session_id_intent, monto_intent, moneda_intent, estado_intent, payload_json
                ) VALUES ('licencia', ?, ?, NULL, ?, ?, ?, ?, ?, 'MXN', 'pendiente', ?)
                ON DUPLICATE KEY UPDATE monto_intent = VALUES(monto_intent)
            ")->execute([
                $communityId,
                $actorUserId,
                $licId > 0 ? $licId : null,
                $targetPlanId,
                $intent['provider'],
                $intent['intentId'],
                $amount,
                json_encode(['audit' => $audit], JSON_UNESCAPED_UNICODE),
            ]);
        }

        return [
            'provider'       => $intent['provider'],
            'intentId'       => $intent['intentId'],
            'clientSecret'   => $intent['clientSecret'],
            'publishableKey' => $intent['publishableKey'],
            'amount'         => $amount,
            'currency'       => 'MXN',
            'type'           => 'licencia',
            'title'          => $title,
            'description'    => $description,
            'customerEmail'  => $actorEmail,
            'planName'       => (string)$plan['nombre_plan'],
        ];
    }

    public function markIntentFailed(string $sessionId, array $rawPayload = []): void {
        $json = json_encode($rawPayload, JSON_UNESCAPED_UNICODE);
        $this->pdo->prepare("
            UPDATE apppagos_intentos
            SET estado_intent = 'fallido', payload_json = ?
            WHERE session_id_intent = ? AND estado_intent = 'pendiente'
        ")->execute([$json, $sessionId]);
    }

    /**
     * Procesa de forma idempotente la confirmación de pago (vía Webhook o Sandbox)
     * verificando estrictamente moneda y monto recibido cuando la pasarela los informa.
     */
    public function fulfillIntent(string $sessionId, string $paymentRef, array $rawPayload = [], array $verification = []): array {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("SELECT * FROM apppagos_intentos WHERE session_id_intent = ? LIMIT 1 FOR UPDATE");
            $stmt->execute([$sessionId]);
            $intent = $stmt->fetch();
            if (!$intent) {
                $this->pdo->rollBack();
                throw new RuntimeException('Sesión de pago no encontrada.', 404);
            }

            if ($intent['estado_intent'] === 'pagado') {
                $this->pdo->commit();
                return [
                    'alreadyProcessed' => true,
                    'status'           => 'pagado',
                    'type'             => $intent['tipo_intent'],
                    'sessionId'        => $sessionId,
                ];
            }

            // Validación estricta de moneda y monto recibido para impedir liquidaciones parciales o alteradas
            $expectedCurrency = strtolower((string)($intent['moneda_intent'] ?: 'mxn'));
            if (!empty($verification['currency']) && strtolower((string)$verification['currency']) !== $expectedCurrency) {
                $this->pdo->rollBack();
                throw new RuntimeException("Divisa de pago inválida (esperada {$expectedCurrency}, recibida {$verification['currency']}).", 400);
            }
            $expectedCents = (int)round(((float)$intent['monto_intent']) * 100);
            if (isset($verification['amountCents']) && $verification['amountCents'] !== null && (int)$verification['amountCents'] < $expectedCents) {
                $this->pdo->rollBack();
                throw new RuntimeException('El monto recibido en la pasarela es menor al monto de la obligación.', 400);
            }

            $jsonPayload = json_encode($rawPayload, JSON_UNESCAPED_UNICODE);
            $this->pdo->prepare("
                UPDATE apppagos_intentos
                SET estado_intent = 'pagado', payment_ref_intent = ?, payload_json = ?, fechapago_intent = NOW()
                WHERE id_intent = ?
            ")->execute([$paymentRef, $jsonPayload, (int)$intent['id_intent']]);

            $result = [
                'alreadyProcessed' => false,
                'status'           => 'pagado',
                'type'             => $intent['tipo_intent'],
                'sessionId'        => $sessionId,
            ];

            if ($intent['tipo_intent'] === 'cuota') {
                $cuotaId = (int)$intent['id_cuo'];
                $stmtCuo = $this->pdo->prepare("SELECT * FROM appcuotas WHERE id_cuo = ? LIMIT 1 FOR UPDATE");
                $stmtCuo->execute([$cuotaId]);
                $cuota = $stmtCuo->fetch();
                if ($cuota && $cuota['estado_cuo'] !== 'pagada') {
                    $ownerId = (int)$cuota['id_u'];
                    $folio = 'REC-' . date('Y') . '-' . sprintf('%05d', random_int(100, 99999));
                    $this->pdo->prepare("
                        INSERT INTO apppagos (
                            id_cuo, id_u, id_ua, folio_pag, monto_pag, metodo_pag,
                            referencia_pag, comprobante_url_pag, fechapago_pag, estado_pag, notas_pag, fecharegistro_pag
                        ) VALUES (?, ?, ?, ?, ?, 'tarjeta', ?, '', NOW(), 'verificado', ?, NOW())
                    ")->execute([
                        $cuotaId,
                        $ownerId,
                        (int)$intent['id_u'],
                        $folio,
                        (float)$intent['monto_intent'],
                        $paymentRef ?: $sessionId,
                        'Pago en línea (' . strtoupper((string)$intent['proveedor_intent']) . ')',
                    ]);

                    $this->pdo->prepare("UPDATE appcuotas SET estado_cuo = 'pagada' WHERE id_cuo = ?")->execute([$cuotaId]);

                    $stmtOverdue = $this->pdo->prepare("SELECT COUNT(*) FROM appcuotas WHERE id_u = ? AND estado_cuo = 'vencida'");
                    $stmtOverdue->execute([$ownerId]);
                    $overdue = (int)$stmtOverdue->fetchColumn();
                    if ($overdue === 0) {
                        $this->pdo->prepare("UPDATE usuarios SET id_eu = 1, qractivo_u = 'y' WHERE id_u = ?")->execute([$ownerId]);
                    }

                    $result['folio'] = $folio;
                    $result['residentReactivated'] = ($overdue === 0);
                    $result['_notifyCuota'] = [
                        'idSe'       => (int)$cuota['id_se'],
                        'residentId' => $ownerId,
                        'folio'      => $folio,
                        'concept'    => (string)$cuota['concepto_cuo'],
                        'amount'     => (float)$intent['monto_intent'],
                        'method'     => 'tarjeta (' . strtoupper((string)$intent['proveedor_intent']) . ')',
                    ];
                }
            } elseif ($intent['tipo_intent'] === 'licencia') {
                $commId = (int)$intent['id_se'];
                $planId = (int)$intent['id_plan'];
                $licId  = (int)($intent['id_lic'] ?? 0);

                $stmtPlan = $this->pdo->prepare("SELECT * FROM appplanes WHERE id_plan = ? LIMIT 1");
                $stmtPlan->execute([$planId]);
                $plan = $stmtPlan->fetch();
                $months = max(1, (int)($plan['duracion_meses_plan'] ?? 12));
                $planName = (string)($plan['nombre_plan'] ?? 'Plan Residencial Pro');
                $maxRes = max(1, (int)($plan['max_activaciones_plan'] ?? 50));

                if ($licId > 0) {
                    $this->pdo->prepare("
                        UPDATE applicencias
                        SET estado_lic = 'activo',
                            activo_lic = 'y',
                            id_plan = ?,
                            tipo_lic = ?,
                            maximasactivaciones_lic = ?,
                            fechaactivacion_lic = COALESCE(fechaactivacion_lic, CURDATE()),
                            fechavencimiento_lic = DATE_ADD(GREATEST(CURDATE(), COALESCE(fechavencimiento_lic, CURDATE())), INTERVAL ? MONTH),
                            fechamodif_lic = NOW()
                        WHERE id_lic = ?
                    ")->execute([$planId, $planName, $maxRes, $months, $licId]);
                } else {
                    $newKey = 'HLX-' . strtoupper(substr((string)($plan['codigo_plan'] ?? 'PRO'), 0, 4)) . '-' . strtoupper(bin2hex(random_bytes(4)));
                    $this->pdo->prepare("
                        INSERT INTO applicencias (
                            id_cl, id_se, id_plan, tipo_lic, clave_lic, validarchecksum_lic,
                            fechacreacion_lic, fechaactivacion_lic, fechavencimiento_lic,
                            estado_lic, maximasactivaciones_lic, activacionesactuales_lic, activo_lic, fechaalta_lic
                        ) VALUES (1, ?, ?, ?, ?, 'y', CURDATE(), CURDATE(), DATE_ADD(CURDATE(), INTERVAL ? MONTH), 'activo', ?, 0, 'y', NOW())
                    ")->execute([$commId, $planId, $planName, $newKey, $months, $maxRes]);
                    $licId = (int)$this->pdo->lastInsertId();
                    $this->pdo->prepare("UPDATE servicios SET id_li = ? WHERE id_se = ?")->execute([$licId, $commId]);
                    $this->pdo->prepare("UPDATE appcomunidades SET id_li = ?, codigo_li = ? WHERE id_com = ?")->execute([$licId, $newKey, $commId]);
                }

                $result['licenseId'] = $licId;
                $result['monthsAdded'] = $months;
            }

            $this->pdo->commit();
            if (!empty($result['_notifyCuota'])) {
                $nc = $result['_notifyCuota'];
                unset($result['_notifyCuota']);
                NotificationService::notifyPaymentReceipt(
                    $this->pdo,
                    (int)$nc['idSe'],
                    (int)$nc['residentId'],
                    (string)$nc['folio'],
                    (string)$nc['concept'],
                    (float)$nc['amount'],
                    (string)$nc['method']
                );
            }
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Revierte un pago confirmado cuando Stripe notifica reembolso (`charge.refunded`) o contracargo (`charge.dispute.created`).
     */
    public function reverseIntent(string $paymentIntentOrRef, string $reason = 'reembolso', array $rawPayload = []): array {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare("
                SELECT * FROM apppagos_intentos
                WHERE session_id_intent = ? OR payment_ref_intent = ?
                ORDER BY id_intent DESC
                LIMIT 1 FOR UPDATE
            ");
            $stmt->execute([$paymentIntentOrRef, $paymentIntentOrRef]);
            $intent = $stmt->fetch();
            if (!$intent) {
                $this->pdo->rollBack();
                throw new RuntimeException('Intento de pago no encontrado para reversión.', 404);
            }

            if ($intent['estado_intent'] !== 'pagado') {
                $this->pdo->commit();
                return [
                    'alreadyReversed' => true,
                    'status'          => $intent['estado_intent'],
                    'type'            => $intent['tipo_intent'],
                ];
            }

            $prevPayload = json_decode((string)($intent['payload_json'] ?? '{}'), true);
            if (!is_array($prevPayload)) $prevPayload = [];
            $prevPayload['reversal'] = [
                'reason' => $reason,
                'at'     => gmdate('c'),
                'event'  => $rawPayload['type'] ?? $reason,
            ];

            $this->pdo->prepare("
                UPDATE apppagos_intentos
                SET estado_intent = 'fallido', payload_json = ?
                WHERE id_intent = ?
            ")->execute([json_encode($prevPayload, JSON_UNESCAPED_UNICODE), (int)$intent['id_intent']]);

            $result = [
                'alreadyReversed' => false,
                'reason'          => $reason,
                'type'            => $intent['tipo_intent'],
                'sessionId'       => $intent['session_id_intent'],
            ];

            if ($intent['tipo_intent'] === 'cuota' && !empty($intent['id_cuo'])) {
                $cuotaId = (int)$intent['id_cuo'];
                $noteSuffix = " [REVERTIDO POR " . strtoupper($reason) . " STRIPE " . date('Y-m-d H:i') . "]";
                $this->pdo->prepare("
                    UPDATE apppagos
                    SET estado_pag = 'rechazado', notas_pag = CONCAT(COALESCE(notas_pag, ''), ?)
                    WHERE id_cuo = ? AND estado_pag = 'verificado'
                ")->execute([$noteSuffix, $cuotaId]);

                $stmtCuo = $this->pdo->prepare("SELECT id_u, fechavencimiento_cuo FROM appcuotas WHERE id_cuo = ? LIMIT 1 FOR UPDATE");
                $stmtCuo->execute([$cuotaId]);
                $cuota = $stmtCuo->fetch();
                if ($cuota) {
                    $dueDate = (string)($cuota['fechavencimiento_cuo'] ?? '');
                    $newStatus = ($dueDate !== '' && $dueDate < date('Y-m-d')) ? 'vencida' : 'pendiente';
                    $this->pdo->prepare("UPDATE appcuotas SET estado_cuo = ? WHERE id_cuo = ?")->execute([$newStatus, $cuotaId]);

                    $ownerId = (int)$cuota['id_u'];
                    $stmtOverdue = $this->pdo->prepare("SELECT COUNT(*) FROM appcuotas WHERE id_u = ? AND estado_cuo = 'vencida'");
                    $stmtOverdue->execute([$ownerId]);
                    $hasOverdue = ((int)$stmtOverdue->fetchColumn() > 0);
                    if ($hasOverdue) {
                        $this->pdo->prepare("UPDATE usuarios SET id_eu = 3, qractivo_u = 'n' WHERE id_u = ?")->execute([$ownerId]);
                    }
                    $result['cuotaStatus'] = $newStatus;
                    $result['residentSuspended'] = $hasOverdue;
                }
            } elseif ($intent['tipo_intent'] === 'licencia' && !empty($intent['id_lic'])) {
                $this->pdo->prepare("
                    UPDATE applicencias
                    SET estado_lic = 'inactivo', fechamodif_lic = NOW()
                    WHERE id_lic = ?
                ")->execute([(int)$intent['id_lic']]);
                $result['licenseSuspended'] = true;
            }

            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getIntentStatus(string $sessionId, int $actorUserId, string $actorRole, bool $isGeneralAdmin = false, int $actorCommunityId = 0): array {
        $stmt = $this->pdo->prepare("SELECT * FROM apppagos_intentos WHERE session_id_intent = ? LIMIT 1");
        $stmt->execute([$sessionId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('Intento de pago no encontrado.', 404);
        }
        if ($actorRole === 'RESIDENTE' && (int)$row['id_u'] !== $actorUserId) {
            throw new RuntimeException('No autorizado para consultar esta sesión de pago.', 403);
        }
        if ($actorRole !== 'RESIDENTE' && !$isGeneralAdmin && $actorCommunityId > 0 && (int)$row['id_se'] !== $actorCommunityId) {
            throw new RuntimeException('No autorizado para consultar sesiones de pago de otro fraccionamiento.', 403);
        }

        // Conciliación server-to-server con Stripe si el webhook aún está en tránsito
        if ($row['estado_intent'] === 'pendiente' && $row['proveedor_intent'] === 'stripe' && str_starts_with($sessionId, 'pi_')) {
            $pi = PaymentGatewayService::retrievePaymentIntent($sessionId);
            if ($pi && ($pi['status'] ?? '') === 'succeeded') {
                $verification = [
                    'amountCents' => isset($pi['amount_received']) ? (int)$pi['amount_received'] : (isset($pi['amount']) ? (int)$pi['amount'] : null),
                    'currency'    => isset($pi['currency']) ? strtolower((string)$pi['currency']) : null,
                ];
                $this->fulfillIntent($sessionId, $sessionId, ['reconciled_from_stripe_api' => true, 'status' => 'succeeded'], $verification);
                $stmt->execute([$sessionId]);
                $row = $stmt->fetch();
            }
        }
        $folio = null;
        $licenseValidUntil = null;
        if ($row['estado_intent'] === 'pagado') {
            if ($row['tipo_intent'] === 'cuota' && !empty($row['id_cuo'])) {
                $stmtF = $this->pdo->prepare("SELECT folio_pag, id_u FROM apppagos WHERE id_cuo = ? ORDER BY id_pag DESC LIMIT 1");
                $stmtF->execute([(int)$row['id_cuo']]);
                $payRow = $stmtF->fetch();
                $folio = $payRow['folio_pag'] ?? null;
                if (!empty($payRow['id_u'])) {
                    $ownerId = (int)$payRow['id_u'];
                    $stmtOv = $this->pdo->prepare("SELECT COUNT(*) FROM appcuotas WHERE id_u = ? AND estado_cuo = 'vencida'");
                    $stmtOv->execute([$ownerId]);
                    if ((int)$stmtOv->fetchColumn() === 0) {
                        $this->pdo->prepare("UPDATE usuarios SET id_eu = 1, qractivo_u = 'y' WHERE id_u = ? AND id_ro = 5")->execute([$ownerId]);
                    }
                }
            } elseif ($row['tipo_intent'] === 'licencia' && !empty($row['id_se'])) {
                $stmtV = $this->pdo->prepare("SELECT l.fechavencimiento_lic FROM servicios s INNER JOIN applicencias l ON l.id_lic = s.id_li WHERE s.id_se = ? LIMIT 1");
                $stmtV->execute([(int)$row['id_se']]);
                $licenseValidUntil = $stmtV->fetchColumn() ?: null;
            }
        }
        return [
            'sessionId'         => $row['session_id_intent'],
            'type'              => $row['tipo_intent'],
            'provider'          => $row['proveedor_intent'],
            'amount'            => (float)$row['monto_intent'],
            'currency'          => $row['moneda_intent'],
            'status'            => $row['estado_intent'],
            'paidAt'            => $row['fechapago_intent'],
            'communityId'       => (int)$row['id_se'],
            'cuotaId'           => $row['id_cuo'] ? (int)$row['id_cuo'] : null,
            'licenseId'         => $row['id_lic'] ? (int)$row['id_lic'] : null,
            'folio'             => $folio,
            'licenseValidUntil' => $licenseValidUntil,
        ];
    }

    public function listActivePlans(): array {
        $stmt = $this->pdo->query("
            SELECT id_plan, codigo_plan, nombre_plan, descripcion_plan,
                   max_activaciones_plan, duracion_meses_plan, precio_plan
            FROM appplanes
            WHERE activo_plan = 'y'
            ORDER BY max_activaciones_plan ASC, id_plan ASC
        ");
        return array_map(fn(array $r) => [
            'id'             => (int)$r['id_plan'],
            'code'           => $r['codigo_plan'],
            'name'           => $r['nombre_plan'],
            'description'    => $r['descripcion_plan'],
            'maxActivations' => (int)$r['max_activaciones_plan'],
            'durationMonths' => (int)$r['duracion_meses_plan'],
            'price'          => (float)$r['precio_plan'],
        ], $stmt->fetchAll());
    }
}
