<?php
// backend/controllers/FinanceController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/FinanceModel.php';
require_once __DIR__ . '/../models/AuditModel.php';
require_once __DIR__ . '/../services/NotificationService.php';

class FinanceController extends BaseController {
    private FinanceModel $financeModel;

    public function __construct() {
        $this->financeModel = new FinanceModel();
    }

    /**
     * Determina el residente a consultar: un residente solo puede ver sus propios datos;
     * un administrador puede filtrar por cualquier residente (o ninguno = todos).
     */
    private function resolveResidentFilter(): ?int {
        if ($this->isResident()) {
            return $this->authUserId();
        }
        $raw = $_GET['id_u'] ?? null;
        return ($raw !== null && (int)$raw > 0) ? (int)$raw : null;
    }

    /**
     * Endpoint /cuotas: GET lista cuotas, POST genera nueva cuota
     */
    public function cuotas(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            $id_se = $this->resolveCommunityId($this->requestedCommunityId());
            $id_u = $this->resolveResidentFilter();
            $status = $this->getQueryString('status', '');

            $cuotas = $this->financeModel->getCuotas($id_se, $id_u, $status);
            Response::success(['cuotas' => $cuotas]);
        } elseif ($method === 'POST') {
            if (!$this->isAdmin()) {
                Response::error('Solo un administrador puede generar cuotas.', 403);
            }
            $input = $this->getJsonInput();
            $id_se = $this->resolveCommunityId(isset($input['communityId']) ? (int)$input['communityId'] : null);
            $id_u = (int)($input['residentId'] ?? 0);
            $concept = trim((string)($input['concept'] ?? 'Cuota de Mantenimiento'));
            $type = trim((string)($input['type'] ?? 'ordinaria'));
            $amount = (float)($input['amount'] ?? 0.00);
            $dueDate = trim((string)($input['dueDate'] ?? date('Y-m-d', strtotime('+10 days'))));

            if (!empty($input['applyToAllResidents'])) {
                if ($amount <= 0 || $concept === '') {
                    Response::error('Concepto y monto válido son obligatorios.', 400);
                }
                $date = DateTime::createFromFormat('Y-m-d', $dueDate);
                if (!$date || $date->format('Y-m-d') !== $dueDate) {
                    Response::error('Fecha de vencimiento inválida (formato AAAA-MM-DD).', 400);
                }
                try {
                    $bulk = $this->financeModel->createCuotasBulk($id_se, $concept, $type, $amount, $dueDate);
                } catch (InvalidArgumentException $e) {
                    Response::error($e->getMessage(), 400);
                }
                AuditModel::record($id_se, $this->authUserId(), $this->authRole(), 'finanzas', 'create_cuota_bulk', (string)$id_se, "Emisión masiva de cuota '{$concept}' (\${$amount} MXN) a {$bulk['createdCount']} residente(s)");
                Response::success($bulk, "Se generaron {$bulk['createdCount']} cuota(s) en el fraccionamiento.");
            }

            if ($id_u <= 0 || $amount <= 0) {
                Response::error('Datos de cuota incompletos o monto inválido.', 400);
            }
            $date = DateTime::createFromFormat('Y-m-d', $dueDate);
            if (!$date || $date->format('Y-m-d') !== $dueDate) {
                Response::error('Fecha de vencimiento inválida (formato AAAA-MM-DD).', 400);
            }
            if (!in_array($id_se, (new UserModel())->getServiceIds($id_u), true)) {
                Response::error('El residente no pertenece a la comunidad indicada.', 400);
            }

            $id_cuo = $this->financeModel->createCuota($id_se, $id_u, $concept, $type, $amount, $dueDate);
            AuditModel::record($id_se, $this->authUserId(), $this->authRole(), 'finanzas', 'create_cuota', (string)$id_cuo, "Emisión de cuota '{$concept}' (\${$amount} MXN) para residente #{$id_u}");
            Response::success([
                'id' => $id_cuo,
                'concept' => $concept,
                'amount' => $amount,
                'dueDate' => $dueDate
            ], 'Cuota generada exitosamente');
        } elseif ($method === 'PUT' || $method === 'PATCH') {
            if (!$this->isAdmin()) {
                Response::error('Solo un administrador puede editar cuotas.', 403);
            }
            $input = $this->getJsonInput();
            $id_cuo = (int)($input['id'] ?? $this->getQueryInt('id', 0));
            if ($id_cuo <= 0) {
                Response::error('ID de cuota inválido.', 400);
            }
            $cuota = $this->financeModel->getCuotaById($id_cuo);
            if (!$cuota) {
                Response::error('La cuota especificada no existe.', 404);
            }
            if (!$this->canAccessCommunity((int)$cuota['id_se'])) {
                Response::error('La cuota no pertenece a una comunidad bajo su administración.', 403);
            }
            $concept = trim((string)($input['concept'] ?? $cuota['concepto_cuo']));
            $type = trim((string)($input['type'] ?? $cuota['tipo_cuo']));
            $amount = (float)($input['amount'] ?? $cuota['monto_cuo']);
            $dueDate = trim((string)($input['dueDate'] ?? $cuota['fechavencimiento_cuo']));
            if ($concept === '' || $amount <= 0) {
                Response::error('Concepto y monto válido son obligatorios.', 400);
            }
            $date = DateTime::createFromFormat('Y-m-d', $dueDate);
            if (!$date || $date->format('Y-m-d') !== $dueDate) {
                Response::error('Fecha de vencimiento inválida (formato AAAA-MM-DD).', 400);
            }
            try {
                $updated = $this->financeModel->updateCuota($id_cuo, $concept, $type, $amount, $dueDate);
            } catch (RuntimeException $e) {
                $code = in_array($e->getCode(), [404, 409], true) ? $e->getCode() : 400;
                Response::error($e->getMessage(), $code);
            }
            AuditModel::record((int)$cuota['id_se'], $this->authUserId(), $this->authRole(), 'finanzas', 'update_cuota', (string)$id_cuo, "Edición de cuota #{$id_cuo} ('{$concept}', \${$amount} MXN)");
            Response::success(['cuota' => $updated], 'Cuota actualizada correctamente.');
        } elseif ($method === 'DELETE') {
            if (!$this->isAdmin()) {
                Response::error('Solo un administrador puede cancelar cuotas.', 403);
            }
            $input = $this->getJsonInput();
            $id_cuo = (int)($this->getQueryInt('id', 0) ?: ($input['id'] ?? 0));
            if ($id_cuo <= 0) {
                Response::error('ID de cuota inválido.', 400);
            }
            $cuota = $this->financeModel->getCuotaById($id_cuo);
            if (!$cuota) {
                Response::error('La cuota especificada no existe.', 404);
            }
            if (!$this->canAccessCommunity((int)$cuota['id_se'])) {
                Response::error('La cuota no pertenece a una comunidad bajo su administración.', 403);
            }
            try {
                $res = $this->financeModel->cancelCuota($id_cuo);
            } catch (RuntimeException $e) {
                $code = in_array($e->getCode(), [404, 409], true) ? $e->getCode() : 400;
                Response::error($e->getMessage(), $code);
            }
            AuditModel::record((int)$cuota['id_se'], $this->authUserId(), $this->authRole(), 'finanzas', 'cancel_cuota', (string)$id_cuo, "Cancelación de cuota #{$id_cuo} ('{$cuota['concepto_cuo']}')");
            Response::success($res, 'Cuota cancelada correctamente.');
        } else {
            Response::error('Method Not Allowed', 405);
        }
    }

    /**
     * Endpoint /pagos: GET lista pagos
     */
    public function pagos(): void {
        $this->requireMethod('GET');
        $id_se = $this->resolveCommunityId($this->requestedCommunityId());
        $id_u = $this->resolveResidentFilter();

        $pagos = $this->financeModel->getPagos($id_se, $id_u);
        Response::success(['pagos' => $pagos]);
    }

    /**
     * Endpoint /register_payment: POST registra pago y actualiza estatus
     */
    public function registerPayment(): void {
        $this->requireMethod('POST');
        $input = $this->getJsonInput();

        $id_cuo = (int)($input['cuotaId'] ?? 0);
        $monto = (float)($input['amount'] ?? 0.00);
        $metodo = trim((string)($input['method'] ?? 'transferencia'));
        $referencia = trim((string)($input['reference'] ?? 'SPEI-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6))));
        $notas = trim((string)($input['notes'] ?? 'Pago verificado por administración'));
        // El administrador que registra es siempre el usuario autenticado (no se acepta del cliente)
        $id_ua = $this->authUserId();

        if ($id_cuo <= 0 || $monto <= 0) {
            Response::error('Parámetros de cuota o monto inválidos.', 400);
        }

        $cuota = $this->financeModel->getCuotaById($id_cuo);
        if (!$cuota) {
            Response::error('La cuota especificada no existe.', 404);
        }
        if (!$this->canAccessCommunity((int)$cuota['id_se'])) {
            Response::error('La cuota no pertenece a una comunidad bajo su administración.', 403);
        }
        if ($cuota['estado_cuo'] === 'pagada') {
            Response::error('La cuota ya se encuentra pagada.', 409);
        }

        try {
            $result = $this->financeModel->registerPayment($id_cuo, $monto, $metodo, $referencia, $notas, $id_ua);
            AuditModel::record((int)$cuota['id_se'], $this->authUserId(), $this->authRole(), 'finanzas', 'register_payment', (string)$id_cuo, "Cobro manual registrado (\${$monto} MXN, {$metodo}) · Folio {$result['folio']}");
            $pdo = Database::getConnection();
            if ($pdo) {
                NotificationService::notifyPaymentReceipt($pdo, (int)$cuota['id_se'], (int)$cuota['id_u'], (string)$result['folio'], (string)$cuota['concepto_cuo'], $monto, $metodo);
            }
            Response::success($result, 'Pago registrado correctamente.');
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 404);
        }
    }

    /**
     * Endpoint POST ?action=upload_payment_proof:
     * Residente (o Admin) sube comprobante SPEI (imagen JPG/PNG/WEBP o PDF, máx 5 MB) para validación.
     */
    public function uploadPaymentProof(): void {
        $this->requireMethod('POST');

        $cuotaId = 0;
        $reference = '';
        $notes = '';
        $binary = '';

        if (!empty($_FILES['proof']) && is_uploaded_file($_FILES['proof']['tmp_name'])) {
            $cuotaId = (int)($_POST['cuotaId'] ?? 0);
            $reference = trim((string)($_POST['reference'] ?? ''));
            $notes = trim((string)($_POST['notes'] ?? ''));
            if ((int)$_FILES['proof']['size'] > 5 * 1024 * 1024) {
                Response::error('El comprobante excede el tamaño máximo permitido de 5 MB.', 400);
            }
            $binary = (string)file_get_contents($_FILES['proof']['tmp_name']);
        } else {
            $input = $this->getJsonInput();
            $cuotaId = (int)($input['cuotaId'] ?? 0);
            $reference = trim((string)($input['reference'] ?? ''));
            $notes = trim((string)($input['notes'] ?? ''));
            $b64 = trim((string)($input['proofBase64'] ?? ''));
            if ($b64 !== '') {
                if (str_contains($b64, ',')) {
                    $b64 = substr($b64, strpos($b64, ',') + 1);
                }
                $decoded = base64_decode($b64, true);
                if ($decoded === false) {
                    Response::error('Archivo de comprobante en formato base64 inválido.', 400);
                }
                if (strlen($decoded) > 5 * 1024 * 1024) {
                    Response::error('El comprobante excede el tamaño máximo permitido de 5 MB.', 400);
                }
                $binary = $decoded;
            }
        }

        if ($cuotaId <= 0) {
            Response::error('ID de cuota inválido.', 400);
        }
        if ($binary === '') {
            Response::error('Debes adjuntar una imagen (JPG/PNG/WEBP) o PDF de tu comprobante SPEI.', 400);
        }

        $cuota = $this->financeModel->getCuotaById($cuotaId);
        if (!$cuota) {
            Response::error('La cuota especificada no existe.', 404);
        }
        if ($this->isResident() && (int)$cuota['id_u'] !== $this->authUserId()) {
            Response::error('No tienes permiso para subir comprobantes de otro residente.', 403);
        }
        if (!$this->isResident() && !$this->canAccessCommunity((int)$cuota['id_se'])) {
            Response::error('La cuota no pertenece a una comunidad bajo su administración.', 403);
        }

        // Validación estricta por contenido binario real (MIME / magic bytes — anti webshell)
        $mime = '';
        if (function_exists('finfo_open')) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            if ($fi) {
                $mime = (string)finfo_buffer($fi, $binary);
                finfo_close($fi);
            }
        }
        if ($mime === '') {
            if (str_starts_with($binary, "\xFF\xD8\xFF")) $mime = 'image/jpeg';
            elseif (str_starts_with($binary, "\x89PNG\r\n\x1A\n")) $mime = 'image/png';
            elseif (str_starts_with($binary, '%PDF-')) $mime = 'application/pdf';
            elseif (str_starts_with($binary, 'RIFF') && substr($binary, 8, 4) === 'WEBP') $mime = 'image/webp';
        }

        $allowedMap = [
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
            'image/webp'      => 'webp',
            'application/pdf' => 'pdf',
        ];
        if (!isset($allowedMap[$mime])) {
            Response::error('Formato no permitido. Solo se aceptan imágenes JPG, PNG, WEBP o documentos PDF.', 400);
        }

        $ext = $allowedMap[$mime];
        $uploadDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'comprobantes';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }
        $safeFilename = 'spei_' . $cuotaId . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $fullPath = $uploadDir . DIRECTORY_SEPARATOR . $safeFilename;
        if (file_put_contents($fullPath, $binary) === false) {
            Response::error('No se pudo guardar el archivo del comprobante en el servidor.', 500);
        }

        $relPath = 'uploads/comprobantes/' . $safeFilename;
        try {
            $res = $this->financeModel->submitPaymentProof($cuotaId, $this->authUserId(), $reference, $notes, $relPath);
        } catch (RuntimeException $e) {
            @unlink($fullPath);
            $code = in_array($e->getCode(), [404, 409], true) ? $e->getCode() : 400;
            Response::error($e->getMessage(), $code);
        }

        AuditModel::record(
            (int)$cuota['id_se'],
            $this->authUserId(),
            $this->authRole(),
            'finanzas',
            'upload_spei_proof',
            (string)$res['paymentId'],
            "Comprobante SPEI subido para cuota #{$cuotaId} (Ref: {$res['reference']})"
        );
        $pdo = Database::getConnection();
        if ($pdo) {
            NotificationModel::record(
                $pdo,
                (int)$cuota['id_se'],
                0,
                'pago',
                'Nuevo comprobante SPEI por validar',
                "Se recibió un comprobante SPEI para \"{$cuota['concepto_cuo']}\" (Ref: {$res['reference']}).",
                null,
                'app',
                'omitido',
                ['paymentId' => $res['paymentId'], 'cuotaId' => $cuotaId]
            );
        }

        Response::success($res, 'Comprobante SPEI enviado correctamente. La administración lo revisará para aprobar tu pago.');
    }

    /**
     * Endpoint POST ?action=review_payment_proof:
     * Administrador aprueba o rechaza en 1 clic un comprobante SPEI en revisión.
     */
    public function reviewPaymentProof(): void {
        $this->requireMethod('POST');
        if (!$this->isAdmin()) {
            Response::error('Solo administradores pueden validar comprobantes SPEI.', 403);
        }

        $input = $this->getJsonInput();
        $paymentId = (int)($input['paymentId'] ?? 0);
        $decision = strtolower(trim((string)($input['decision'] ?? '')));
        $notes = trim((string)($input['notes'] ?? ''));

        if ($paymentId <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
            Response::error('Parámetros paymentId o decision inválidos.', 400);
        }

        $pago = $this->financeModel->getPaymentById($paymentId);
        if (!$pago) {
            Response::error('Comprobante de pago no encontrado.', 404);
        }
        if (!$this->canAccessCommunity((int)$pago['id_se'])) {
            Response::error('El comprobante no pertenece a una comunidad bajo su administración.', 403);
        }

        try {
            $res = $this->financeModel->reviewPaymentProof($paymentId, $decision, $notes, $this->authUserId());
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (RuntimeException $e) {
            $code = in_array($e->getCode(), [404, 409], true) ? $e->getCode() : 400;
            Response::error($e->getMessage(), $code);
        }

        $summary = $decision === 'approve'
            ? "Comprobante SPEI #{$paymentId} aprobado · Folio oficial {$res['folio']}"
            : "Comprobante SPEI #{$paymentId} rechazado ({$res['reason']})";
        AuditModel::record((int)$pago['id_se'], $this->authUserId(), $this->authRole(), 'finanzas', 'review_spei_' . $decision, (string)$paymentId, $summary);

        $pdo = Database::getConnection();
        if ($pdo) {
            if ($decision === 'approve') {
                NotificationService::notifyPaymentReceipt(
                    $pdo,
                    (int)$pago['id_se'],
                    (int)$pago['id_u'],
                    (string)$res['folio'],
                    (string)($pago['concepto_cuo'] ?? 'Cuota Condominal'),
                    (float)($pago['monto_pag'] ?? $pago['monto_cuo'] ?? 0),
                    'transferencia SPEI'
                );
            } else {
                NotificationModel::record(
                    $pdo,
                    (int)$pago['id_se'],
                    (int)$pago['id_u'],
                    'pago',
                    'Comprobante SPEI rechazado',
                    "Tu comprobante para \"" . ($pago['concepto_cuo'] ?? 'Cuota') . "\" fue rechazado: {$res['reason']}. Puedes subir un nuevo comprobante desde tu estado de cuenta.",
                    null,
                    'app',
                    'omitido',
                    ['paymentId' => $paymentId, 'cuotaId' => (int)$pago['id_cuo']]
                );
            }
        }

        $msg = $decision === 'approve'
            ? 'Comprobante SPEI aprobado, recibo emitido y acceso actualizado.'
            : 'Comprobante SPEI rechazado. El residente podrá volver a subir un comprobante válido.';
        Response::success($res, $msg);
    }

    /**
     * Endpoint GET ?action=payment_proof_file&id=<paymentId>:
     * Sirve de forma autenticada y segura el archivo del comprobante SPEI (sin acceso público directo).
     */
    public function paymentProofFile(): void {
        $this->requireMethod('GET');
        $paymentId = $this->getQueryInt('id', 0);
        if ($paymentId <= 0) {
            Response::error('ID de pago inválido.', 400);
        }
        $pago = $this->financeModel->getPaymentById($paymentId);
        if (!$pago || empty($pago['comprobante_url_pag'])) {
            Response::error('Comprobante no encontrado.', 404);
        }
        if ($this->isResident() && (int)$pago['id_u'] !== $this->authUserId()) {
            Response::error('No tiene permiso para visualizar este comprobante.', 403);
        }
        if (!$this->isResident() && !$this->canAccessCommunity((int)$pago['id_se'])) {
            Response::error('El comprobante no pertenece a su fraccionamiento.', 403);
        }

        $baseDir = realpath(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'comprobantes');
        $targetFile = realpath(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string)$pago['comprobante_url_pag']));
        if (!$baseDir || !$targetFile || !str_starts_with($targetFile, $baseDir) || !is_file($targetFile)) {
            Response::error('Archivo físico de comprobante no disponible.', 404);
        }

        $ext = strtolower(pathinfo($targetFile, PATHINFO_EXTENSION));
        $mimeMap = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];
        $mime = $mimeMap[$ext] ?? 'application/octet-stream';

        http_response_code(200);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string)filesize($targetFile));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Disposition: inline; filename="' . basename($targetFile) . '"');
        readfile($targetFile);
        exit;
    }

    /**
     * Endpoint /finance_metrics: GET métricas financieras consolidadas
     */
    public function metrics(): void {
        $this->requireMethod('GET');
        $id_se = $this->resolveCommunityId($this->requestedCommunityId());
        $metrics = $this->financeModel->getMetrics($id_se);
        Response::success($metrics);
    }

    /**
     * Endpoint GET ?action=finance_history&months=6:
     * Serie comparativa mensual (Recaudado vs Cartera Vencida vs Pendiente) + config recurrente.
     */
    public function history(): void {
        $this->requireMethod('GET');
        if (!$this->isAdmin()) {
            Response::error('Solo administradores pueden consultar el historial financiero.', 403);
        }
        $id_se = $this->resolveCommunityId($this->requestedCommunityId());
        $months = $this->getQueryInt('months', 6);
        $data = $this->financeModel->getFinanceHistory($id_se, $months);
        Response::success($data);
    }

    /**
     * Endpoint GET/POST ?action=generate_monthly_cuotas:
     * - GET: devuelve configuración recurrente actual del fraccionamiento y periodo sugerido (YYYY-MM).
     * - POST: guarda configuración (si se solicita) y emite idempotentemente las mensualidades del periodo.
     */
    public function generateMonthlyCuotas(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!$this->isAdmin()) {
            Response::error('Solo administradores pueden emitir cuotas mensuales.', 403);
        }

        if ($method === 'GET') {
            $id_se = $this->resolveCommunityId($this->requestedCommunityId());
            $cfg = $this->financeModel->getMonthlyConfig($id_se);
            Response::success([
                'config'        => $cfg,
                'defaultPeriod' => date('Y-m'),
            ]);
        }

        if ($method !== 'POST') {
            Response::error('Method Not Allowed', 405);
        }

        $input = $this->getJsonInput();
        $id_se = $this->resolveCommunityId(isset($input['communityId']) ? (int)$input['communityId'] : null);
        $period = trim((string)($input['period'] ?? date('Y-m')));
        $conceptBase = isset($input['conceptBase']) ? trim((string)$input['conceptBase']) : null;
        $amount = isset($input['amount']) && is_numeric($input['amount']) ? (float)$input['amount'] : null;
        $dueDay = isset($input['dueDay']) && is_numeric($input['dueDay']) ? (int)$input['dueDay'] : null;
        $autoGenerate = isset($input['autoGenerate']) ? (bool)$input['autoGenerate'] : null;
        $notifyEmail = isset($input['notifyEmail']) ? (bool)$input['notifyEmail'] : null;
        $saveOnly = !empty($input['saveConfigOnly']);

        try {
            $curCfg = $this->financeModel->getMonthlyConfig($id_se);
            if (!empty($input['saveConfig']) || $saveOnly) {
                $curCfg = $this->financeModel->saveMonthlyConfig(
                    $id_se,
                    $conceptBase !== null && $conceptBase !== '' ? $conceptBase : $curCfg['conceptBase'],
                    $amount !== null && $amount > 0 ? $amount : (float)$curCfg['defaultAmount'],
                    $dueDay !== null ? $dueDay : (int)$curCfg['dueDay'],
                    $autoGenerate !== null ? $autoGenerate : (bool)$curCfg['autoGenerate'],
                    $notifyEmail !== null ? $notifyEmail : (bool)$curCfg['notifyEmail']
                );
                if ($saveOnly) {
                    AuditModel::record($id_se, $this->authUserId(), $this->authRole(), 'finanzas', 'save_monthly_config', (string)$id_se, "Configuración mensual guardada (\${$curCfg['defaultAmount']} MXN, día {$curCfg['dueDay']})");
                    Response::success(['config' => $curCfg], 'Configuración de mensualidades guardada.');
                }
            }

            $res = $this->financeModel->generateMonthlyCuotas(
                $id_se,
                $period,
                $amount,
                $dueDay,
                $conceptBase,
                $notifyEmail
            );
            $res['config'] = $curCfg;
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        }

        AuditModel::record(
            $id_se,
            $this->authUserId(),
            $this->authRole(),
            'finanzas',
            'generate_monthly_cuotas',
            $period,
            "Emisión mensual {$period} ({$res['concept']}): {$res['createdCount']} creadas, {$res['skippedCount']} omitidas"
        );

        $msg = $res['createdCount'] > 0
            ? "Mensualidad {$period} emitida: {$res['createdCount']} cuota(s) generada(s), {$res['skippedCount']} omitida(s) por duplicidad."
            : "No se generaron cuotas nuevas: los {$res['skippedCount']} residente(s) activos ya contaban con mensualidad para {$period}.";
        Response::success($res, $msg);
    }
}
