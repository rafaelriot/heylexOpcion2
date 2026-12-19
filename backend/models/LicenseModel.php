<?php
// backend/models/LicenseModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';
require_once __DIR__ . '/PlanModel.php';

class LicenseModel extends BaseModel {
    private function generateLicenseKey(string $planCode = ''): string {
        $raw = strtoupper(bin2hex(random_bytes(8)));
        $chunks = implode('-', str_split($raw, 4));
        $prefix = preg_replace('/[^A-Z0-9]/', '', strtoupper($planCode)) ?: 'HLX';
        $prefix = substr($prefix, 0, 6);
        return "HLX-{$prefix}-{$chunks}";
    }

    private function generateUniqueLicenseKey(string $planCode = ''): string {
        for ($i = 0; $i < 10; $i++) {
            $candidate = $this->generateLicenseKey($planCode);
            $stmt = $this->pdo->prepare("SELECT id_lic FROM applicencias WHERE UPPER(clave_lic) = ? LIMIT 1");
            $stmt->execute([$candidate]);
            if (!$stmt->fetch()) {
                return $candidate;
            }
        }
        return $this->generateLicenseKey($planCode) . '-' . strtoupper(bin2hex(random_bytes(2)));
    }

    private function formatRow(array $r): array {
        $max = (int)$r['maximasactivaciones_lic'];
        $used = (int)($r['current_activations'] ?? $r['activacionesactuales_lic'] ?? 0);
        $assignedCount = (int)($r['assigned_count'] ?? 0);
        return [
            'id' => (int)$r['id_lic'],
            'planId' => (int)($r['id_plan'] ?? 0),
            'planCode' => $r['codigo_plan'] ?? '',
            'plan' => $r['plan_name'] ?? $r['tipo_lic'],
            'key' => $r['clave_lic'],
            'createdAt' => (!empty($r['fechacreacion_lic']) && $r['fechacreacion_lic'] !== '0000-00-00') ? $r['fechacreacion_lic'] : '',
            'activatedAt' => (!empty($r['fechaactivacion_lic']) && $r['fechaactivacion_lic'] !== '0000-00-00') ? $r['fechaactivacion_lic'] : '',
            'validFrom' => (!empty($r['fechaactivacion_lic']) && $r['fechaactivacion_lic'] !== '0000-00-00') ? $r['fechaactivacion_lic'] : '',
            'validUntil' => (!empty($r['fechavencimiento_lic']) && $r['fechavencimiento_lic'] !== '0000-00-00') ? $r['fechavencimiento_lic'] : '',
            'status' => $r['estado_lic'],
            'maxActivations' => $max,
            'currentActivations' => $used,
            'availableActivations' => max(0, $max - $used),
            'assignedCount' => $assignedCount,
            'isAssigned' => $assignedCount > 0,
            'assignedCommunityId' => (int)($r['assigned_community_id'] ?? 0),
            'assignedCommunityName' => $r['assigned_community_name'] ?? null,
            'active' => $r['activo_lic'] === 'y'
        ];
    }

    private function selectSubqueries(): string {
        return "
            p.codigo_plan,
            COALESCE(p.nombre_plan, l.tipo_lic) AS plan_name,
            (SELECT COUNT(*) FROM servicios s WHERE s.id_li = l.id_lic AND s.activo_se = 'y') AS assigned_count,
            (SELECT s.id_se FROM servicios s WHERE s.id_li = l.id_lic AND s.activo_se = 'y' ORDER BY s.id_se ASC LIMIT 1) AS assigned_community_id,
            (SELECT s.nombre_se FROM servicios s WHERE s.id_li = l.id_lic AND s.activo_se = 'y' ORDER BY s.id_se ASC LIMIT 1) AS assigned_community_name,
            (SELECT COUNT(DISTINCT su.id_u)
             FROM servicios s
             INNER JOIN serviciosusuarios su ON s.id_se = su.id_se
             INNER JOIN usuarios u ON su.id_u = u.id_u
             WHERE s.id_li = l.id_lic AND s.activo_se = 'y' AND u.activo_u = 'y' AND u.id_ro = 5) AS current_activations
        ";
    }

    /**
     * Cuenta los residentes activos (id_ro = 5) que consumen activaciones en esta licencia.
     * Solo los residentes consumen cupo; guardias y administradores NO descuentan activaciones.
     */
    public static function countUsedActivations(PDO $pdo, int $idLic): int {
        if ($idLic <= 0) {
            return 0;
        }
        $stmt = $pdo->prepare("
            SELECT COUNT(DISTINCT su.id_u)
            FROM servicios s
            INNER JOIN serviciosusuarios su ON s.id_se = su.id_se
            INNER JOIN usuarios u ON su.id_u = u.id_u
            WHERE s.id_li = ? AND s.activo_se = 'y' AND u.activo_u = 'y' AND u.id_ro = 5
        ");
        $stmt->execute([$idLic]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Cuenta los residentes activos (id_ro = 5) asignados directamente a un fraccionamiento.
     */
    public static function countCommunityResidents(PDO $pdo, int $idSe): int {
        if ($idSe <= 0) {
            return 0;
        }
        $stmt = $pdo->prepare("
            SELECT COUNT(DISTINCT su.id_u)
            FROM serviciosusuarios su
            INNER JOIN usuarios u ON su.id_u = u.id_u
            WHERE su.id_se = ? AND u.activo_u = 'y' AND u.id_ro = 5
        ");
        $stmt->execute([$idSe]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Sincroniza la columna física applicencias.activacionesactuales_lic con el conteo real de residentes.
     */
    public static function syncCurrentActivations(PDO $pdo, int $idLic): int {
        if ($idLic <= 0) {
            return 0;
        }
        $used = self::countUsedActivations($pdo, $idLic);
        $pdo->prepare("UPDATE applicencias SET activacionesactuales_lic = ? WHERE id_lic = ?")
            ->execute([$used, $idLic]);
        return $used;
    }

    /**
     * Sincroniza activacionesactuales_lic para la licencia actualmente vinculada a un fraccionamiento.
     */
    public static function syncCommunityActivations(PDO $pdo, int $idSe): void {
        if ($idSe <= 0) {
            return;
        }
        $stmt = $pdo->prepare("SELECT id_li FROM servicios WHERE id_se = ? LIMIT 1");
        $stmt->execute([$idSe]);
        $idLic = (int)($stmt->fetchColumn() ?: 0);
        if ($idLic > 0) {
            self::syncCurrentActivations($pdo, $idLic);
        }
    }

    /**
     * Garantiza exclusividad estricta 1 Código de Licencia = 1 Fraccionamiento activo.
     */
    public static function assertLicenseExclusiveToCommunity(PDO $pdo, int $idLic, int $targetIdSe = 0): void {
        if ($idLic <= 0) {
            return;
        }
        $sql = "SELECT id_se, nombre_se FROM servicios WHERE id_li = ? AND activo_se = 'y'";
        $params = [$idLic];
        if ($targetIdSe > 0) {
            $sql .= " AND id_se <> ?";
            $params[] = $targetIdSe;
        }
        $sql .= " LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $other = $stmt->fetch();
        if ($other) {
            throw new RuntimeException(
                "Esta clave de licencia ya está vinculada exclusivamente a \"{$other['nombre_se']}\". Cada licencia solo puede asignarse a un fraccionamiento.",
                409
            );
        }
    }

    /**
     * Valida licencia activa/vigente y cupo de residentes según el rol a registrar:
     * - Rol 6 (ADMINISTRADOR_GENERAL): nunca requiere licencia ni consume cupo.
     * - Rol 4 (ADMINISTRADOR local): permitido incluso si la licencia está pendiente de activación
     *   (para que pueda iniciar sesión e ingresar su clave de licencia); no consume cupo.
     * - Rol 3 (GUARDIA): requiere licencia activa y vigente, pero NO consume cupo de residentes.
     * - Rol 5 (RESIDENTE): requiere licencia activa y vigente Y cupo libre (usados < max del Plan).
     */
    public static function assertCommunityHasActivationSlot(PDO $pdo, int $idSe, int $targetRoleId = 5): void {
        if ($targetRoleId === 6) {
            return;
        }

        PlanModel::ensureSchema($pdo);

        $stmtLic = $pdo->prepare("
            SELECT l.id_lic, l.id_plan, l.tipo_lic, l.maximasactivaciones_lic, l.estado_lic, l.fechavencimiento_lic, l.activo_lic
            FROM servicios s
            LEFT JOIN applicencias l ON l.id_lic = s.id_li AND l.activo_lic = 'y'
            WHERE s.id_se = ? AND s.activo_se = 'y'
            LIMIT 1
        ");
        $stmtLic->execute([$idSe]);
        $lic = $stmtLic->fetch();

        // El Administrador local puede crearse antes de activar la licencia para poder activarla en su panel
        if ($targetRoleId === 4) {
            return;
        }

        if (!$lic || empty($lic['id_lic'])) {
            throw new InvalidArgumentException('El fraccionamiento no tiene una licencia asignada. Activa una licencia pagada antes de registrar residentes o guardias.');
        }

        if (strtolower((string)$lic['estado_lic']) !== 'activo') {
            throw new InvalidArgumentException("La licencia del fraccionamiento ({$lic['tipo_lic']}) no está activa.");
        }

        $validUntil = (string)($lic['fechavencimiento_lic'] ?? '');
        if ($validUntil !== '' && $validUntil !== '0000-00-00' && strtotime($validUntil . ' 23:59:59') < time()) {
            throw new InvalidArgumentException("La licencia del fraccionamiento ({$lic['tipo_lic']}) venció el {$validUntil}.");
        }

        // Guardias no descuentan cupo de residentes
        if ($targetRoleId !== 5) {
            return;
        }

        $idLic = (int)$lic['id_lic'];
        if ($pdo->inTransaction()) {
            $lockStmt = $pdo->prepare("SELECT maximasactivaciones_lic FROM applicencias WHERE id_lic = ? FOR UPDATE");
            $lockStmt->execute([$idLic]);
            $lockedMax = $lockStmt->fetchColumn();
            if ($lockedMax !== false) {
                $lic['maximasactivaciones_lic'] = $lockedMax;
            }
        }

        $max = (int)$lic['maximasactivaciones_lic'];
        if ($max <= 0) {
            throw new InvalidArgumentException("El plan \"{$lic['tipo_lic']}\" no tiene cupo de residentes configurado.");
        }

        $used = self::countUsedActivations($pdo, $idLic);
        if ($used >= $max) {
            throw new InvalidArgumentException(
                "El plan \"{$lic['tipo_lic']}\" alcanzó su límite fijo de {$max} residentes ({$used}/{$max}). Actualiza a un plan superior para registrar más residentes."
            );
        }
    }

    /**
     * Lista el catálogo de licencias emitidas con su Plan y fraccionamiento asignado
     */
    public function listLicenses(string $search = ''): array {
        $this->requireConnection();
        PlanModel::ensureSchema($this->pdo);
        $search = trim($search);

        $sql = "
            SELECT l.*,
                   {$this->selectSubqueries()}
            FROM applicencias l
            LEFT JOIN appplanes p ON p.id_plan = l.id_plan
            WHERE l.activo_lic = 'y'
        ";
        $params = [];

        if ($search !== '') {
            $sql .= " AND (l.tipo_lic LIKE :q1 OR l.clave_lic LIKE :q2 OR p.nombre_plan LIKE :q3 OR p.codigo_plan LIKE :q4)";
            $like = "%{$search}%";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }

        $sql .= " ORDER BY l.id_lic DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map(fn(array $r) => $this->formatRow($r), $stmt->fetchAll());
    }

    private function resolvePlanForLicense(array $data): array {
        $planModel = new PlanModel();
        $planId = (int)($data['planId'] ?? 0);
        if ($planId <= 0) {
            throw new InvalidArgumentException('Debes seleccionar un Plan del catálogo para emitir o actualizar la licencia.');
        }
        $plan = $planModel->findById($planId);
        if (!$plan) {
            throw new InvalidArgumentException('El Plan seleccionado no existe o fue dado de baja.');
        }
        return $plan;
    }

    /**
     * Crea una nueva licencia ligada obligatoriamente a un Plan (cupo fijo heredado del Plan)
     */
    public function createLicense(array $data, int $creatorId): array {
        $this->requireConnection();
        PlanModel::ensureSchema($this->pdo);

        $plan = $this->resolvePlanForLicense($data);
        $planId = (int)$plan['id'];
        $planName = (string)$plan['name'];
        $maxActivations = (int)$plan['maxActivations'];
        $durationMonths = max(1, (int)$plan['durationMonths']);

        $key = strtoupper(trim((string)($data['key'] ?? ''))) ?: $this->generateUniqueLicenseKey((string)$plan['code']);
        $stmtDup = $this->pdo->prepare("SELECT id_lic FROM applicencias WHERE UPPER(clave_lic) = ? LIMIT 1");
        $stmtDup->execute([$key]);
        if ($stmtDup->fetch()) {
            throw new RuntimeException('Ya existe una licencia con esa clave.', 409);
        }

        // Regla de negocio: todo código de activación nace INACTIVO (sin fecha de activación) hasta confirmar pago
        $baseDate = trim((string)($data['validFrom'] ?? '')) ?: date('Y-m-d');
        $validUntil = trim((string)($data['validUntil'] ?? '')) ?: date('Y-m-d', strtotime("{$baseDate} +{$durationMonths} months"));
        $status = 'inactivo';
        $activatedAt = null;

        $stmtIns = $this->pdo->prepare("
            INSERT INTO applicencias (
                id_cl, id_se, id_plan, tipo_lic, clave_lic, validarchecksum_lic,
                fechacreacion_lic, fechaactivacion_lic, fechavencimiento_lic,
                estado_lic, maximasactivaciones_lic, activacionesactuales_lic, activo_lic, idalta_lic
            ) VALUES (
                0, 0, ?, ?, ?, 'y',
                CURDATE(), ?, ?,
                ?, ?, 0, 'y', ?
            )
        ");
        $stmtIns->execute([$planId, $planName, $key, $activatedAt, $validUntil, $status, $maxActivations, $creatorId]);
        $newId = (int)$this->pdo->lastInsertId();

        $stmtRead = $this->pdo->prepare("
            SELECT l.*, {$this->selectSubqueries()}
            FROM applicencias l
            LEFT JOIN appplanes p ON p.id_plan = l.id_plan
            WHERE l.id_lic = ? LIMIT 1
        ");
        $stmtRead->execute([$newId]);
        return $this->formatRow($stmtRead->fetch());
    }

    /**
     * Actualiza una licencia existente (mantiene cupo fijo según el Plan elegido)
     */
    public function updateLicense(int $idLic, array $data, int $modifierId): array {
        $this->requireConnection();
        PlanModel::ensureSchema($this->pdo);

        $stmtCheck = $this->pdo->prepare("SELECT * FROM applicencias WHERE id_lic = ? AND activo_lic = 'y' LIMIT 1");
        $stmtCheck->execute([$idLic]);
        $existing = $stmtCheck->fetch();
        if (!$existing) {
            throw new RuntimeException('Licencia no encontrada.', 404);
        }

        $planIdIn = isset($data['planId']) && (int)$data['planId'] > 0
            ? (int)$data['planId']
            : (int)($existing['id_plan'] ?? 0);
        $plan = $this->resolvePlanForLicense(['planId' => $planIdIn]);
        $planId = (int)$plan['id'];
        $planName = (string)$plan['name'];
        $maxActivations = (int)$plan['maxActivations'];

        // Verificar que al cambiar a un plan más pequeño no quede por debajo de residentes activos actuales
        $used = self::countUsedActivations($this->pdo, $idLic);
        if ($used > $maxActivations) {
            throw new InvalidArgumentException(
                "No puedes cambiar al plan \"{$planName}\" (tope {$maxActivations} residentes) porque esta licencia tiene actualmente {$used} residentes activos."
            );
        }

        $key = strtoupper(trim((string)($data['key'] ?? ''))) ?: $existing['clave_lic'];
        $stmtDup = $this->pdo->prepare("SELECT id_lic FROM applicencias WHERE UPPER(clave_lic) = ? AND id_lic <> ? LIMIT 1");
        $stmtDup->execute([$key, $idLic]);
        if ($stmtDup->fetch()) {
            throw new RuntimeException('Ya existe otra licencia con esa clave.', 409);
        }

        $status = in_array(($data['status'] ?? $existing['estado_lic']), ['activo', 'inactivo', 'expirado'], true)
            ? ($data['status'] ?? $existing['estado_lic'])
            : 'activo';
        $existingAct = (!empty($existing['fechaactivacion_lic']) && $existing['fechaactivacion_lic'] !== '0000-00-00')
            ? $existing['fechaactivacion_lic']
            : null;
        $rawValidFrom = trim((string)($data['validFrom'] ?? ''));
        $validFrom = $rawValidFrom !== ''
            ? $rawValidFrom
            : ($status === 'activo' ? ($existingAct ?: date('Y-m-d')) : $existingAct);
        $validUntil = trim((string)($data['validUntil'] ?? '')) ?: ($existing['fechavencimiento_lic'] ?: date('Y-m-d', strtotime('+1 year')));

        $this->pdo->prepare("
            UPDATE applicencias SET
                id_plan = ?, tipo_lic = ?, clave_lic = ?,
                fechaactivacion_lic = ?, fechavencimiento_lic = ?,
                estado_lic = ?, maximasactivaciones_lic = ?, activacionesactuales_lic = ?,
                idmodif_lic = ?, fechamodif_lic = NOW()
            WHERE id_lic = ?
        ")->execute([$planId, $planName, $key, $validFrom, $validUntil, $status, $maxActivations, $used, $modifierId, $idLic]);

        // Sincronizar clave en comunidades que tengan esta licencia asignada
        $this->pdo->prepare("UPDATE appcomunidades SET codigo_li = ? WHERE id_li = ?")->execute([$key, $idLic]);

        $stmtRead = $this->pdo->prepare("
            SELECT l.*, {$this->selectSubqueries()}
            FROM applicencias l
            LEFT JOIN appplanes p ON p.id_plan = l.id_plan
            WHERE l.id_lic = ? LIMIT 1
        ");
        $stmtRead->execute([$idLic]);
        return $this->formatRow($stmtRead->fetch());
    }

    /**
     * Baja lógica de una licencia (bloqueada si está asignada a un fraccionamiento activo)
     */
    public function deleteLicense(int $idLic, int $modifierId): void {
        $this->requireConnection();

        $stmtCheck = $this->pdo->prepare("SELECT id_lic FROM applicencias WHERE id_lic = ? AND activo_lic = 'y' LIMIT 1");
        $stmtCheck->execute([$idLic]);
        if (!$stmtCheck->fetch()) {
            throw new RuntimeException('Licencia no encontrada.', 404);
        }

        $stmtInUse = $this->pdo->prepare("SELECT COUNT(*) FROM servicios WHERE id_li = ? AND activo_se = 'y'");
        $stmtInUse->execute([$idLic]);
        if ((int)$stmtInUse->fetchColumn() > 0) {
            throw new InvalidArgumentException('No se puede eliminar esta licencia porque está asignada a un fraccionamiento activo.');
        }

        $this->pdo->prepare("
            UPDATE applicencias SET activo_lic = 'n', estado_lic = 'inactivo', idmodif_lic = ?, fechamodif_lic = NOW()
            WHERE id_lic = ?
        ")->execute([$modifierId, $idLic]);
    }

    /**
     * Obtiene el estado completo de la licencia y cupo de residentes vinculados a un fraccionamiento
     */
    public function getCommunityLicenseStatus(int $idSe): array {
        $this->requireConnection();
        PlanModel::ensureSchema($this->pdo);

        $stmt = $this->pdo->prepare("
            SELECT l.id_lic, l.id_plan, l.tipo_lic, l.clave_lic, l.estado_lic,
                   l.fechaactivacion_lic, l.fechavencimiento_lic, l.maximasactivaciones_lic, l.activo_lic,
                   p.codigo_plan, COALESCE(p.nombre_plan, l.tipo_lic) AS plan_name
            FROM servicios s
            INNER JOIN applicencias l ON l.id_lic = s.id_li
            LEFT JOIN appplanes p ON p.id_plan = l.id_plan
            WHERE s.id_se = ? AND s.activo_se = 'y' AND l.activo_lic = 'y'
            LIMIT 1
        ");
        $stmt->execute([$idSe]);
        $lic = $stmt->fetch();

        if (!$lic) {
            $usedInComm = self::countCommunityResidents($this->pdo, $idSe);
            return [
                'id' => 0,
                'planId' => 0,
                'planCode' => '',
                'plan' => null,
                'key' => null,
                'status' => 'inactivo',
                'validFrom' => null,
                'validUntil' => null,
                'maxActivations' => 0,
                'currentActivations' => $usedInComm,
                'availableActivations' => 0,
                'isActive' => false
            ];
        }

        $validFrom = (!empty($lic['fechaactivacion_lic']) && $lic['fechaactivacion_lic'] !== '0000-00-00')
            ? $lic['fechaactivacion_lic']
            : null;
        $validUntil = (!empty($lic['fechavencimiento_lic']) && $lic['fechavencimiento_lic'] !== '0000-00-00')
            ? $lic['fechavencimiento_lic']
            : null;
        $isExpired = ($validUntil !== null && strtotime($validUntil . ' 23:59:59') < time());
        $status = $isExpired ? 'expirado' : strtolower((string)$lic['estado_lic']);
        $isActive = ($status === 'activo' && $lic['activo_lic'] === 'y' && !$isExpired);

        $max = (int)$lic['maximasactivaciones_lic'];
        $used = self::countUsedActivations($this->pdo, (int)$lic['id_lic']);

        return [
            'id' => (int)$lic['id_lic'],
            'planId' => (int)($lic['id_plan'] ?? 0),
            'planCode' => $lic['codigo_plan'] ?? '',
            'plan' => $lic['plan_name'] ?? $lic['tipo_lic'],
            'key' => $lic['clave_lic'],
            'status' => $status,
            'validFrom' => $validFrom,
            'validUntil' => $validUntil,
            'maxActivations' => $max,
            'currentActivations' => $used,
            'availableActivations' => max(0, $max - $used),
            'isActive' => $isActive
        ];
    }

    /**
     * Vincula y activa una licencia exclusiva (1:1) en un fraccionamiento usando su clave_lic.
     * Exige que la licencia esté marcada como pagada/activa por el Administrador General,
     * no pertenezca a otro fraccionamiento y tenga cupo suficiente para los residentes actuales.
     */
    public function activateForCommunity(string $code, int $idSe, int $adminUserId): array {
        $this->requireConnection();
        PlanModel::ensureSchema($this->pdo);

        $code = strtoupper(trim($code));
        if ($code === '') {
            throw new InvalidArgumentException('Ingresa el código de licencia asignado.');
        }

        $stmt = $this->pdo->prepare("
            SELECT id_lic, id_plan, tipo_lic, clave_lic, estado_lic, fechavencimiento_lic, maximasactivaciones_lic, activo_lic
            FROM applicencias
            WHERE UPPER(clave_lic) = ? AND activo_lic = 'y'
            LIMIT 1
        ");
        $stmt->execute([$code]);
        $lic = $stmt->fetch();

        if (!$lic) {
            throw new RuntimeException('El código de licencia no existe o fue dado de baja.', 404);
        }

        $validUntil = (!empty($lic['fechavencimiento_lic']) && $lic['fechavencimiento_lic'] !== '0000-00-00')
            ? $lic['fechavencimiento_lic']
            : null;
        if ($validUntil !== null && strtotime($validUntil . ' 23:59:59') < time()) {
            throw new InvalidArgumentException("La licencia ({$lic['tipo_lic']}) venció el {$validUntil}. Solicita una renovación al Administrador General.");
        }

        if (strtolower((string)$lic['estado_lic']) !== 'activo') {
            throw new InvalidArgumentException('Esta licencia aún se encuentra inactiva por falta de pago. Solicita al Administrador General que la active.');
        }

        $idLic = (int)$lic['id_lic'];

        // Exclusividad estricta: 1 Código de Licencia = 1 Fraccionamiento
        self::assertLicenseExclusiveToCommunity($this->pdo, $idLic, $idSe);

        // Validar que el plan de esta licencia cubra los residentes activos que ya existen en el fraccionamiento
        $maxCap = (int)$lic['maximasactivaciones_lic'];
        $currentResidents = self::countCommunityResidents($this->pdo, $idSe);
        if ($maxCap > 0 && $currentResidents > $maxCap) {
            throw new InvalidArgumentException(
                "El fraccionamiento tiene {$currentResidents} residentes activos y el plan \"{$lic['tipo_lic']}\" admite un máximo de {$maxCap}. Selecciona una licencia de un plan superior."
            );
        }

        $stmtPrev = $this->pdo->prepare("SELECT id_li FROM servicios WHERE id_se = ? LIMIT 1");
        $stmtPrev->execute([$idSe]);
        $prevLicId = (int)($stmtPrev->fetchColumn() ?: 0);

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("
                UPDATE servicios SET id_li = ?, idmodif_se = ?, fechamodif_se = NOW()
                WHERE id_se = ?
            ")->execute([$idLic, $adminUserId, $idSe]);

            $this->pdo->prepare("
                UPDATE appcomunidades SET id_li = ?, codigo_li = ?, idmodif_com = ?, fechamodif_com = NOW()
                WHERE id_com = ?
            ")->execute([$idLic, $lic['clave_lic'], $adminUserId, $idSe]);

            if ($prevLicId > 0 && $prevLicId !== $idLic) {
                $this->pdo->prepare("UPDATE applicencias SET id_se = 0 WHERE id_lic = ?")->execute([$prevLicId]);
                self::syncCurrentActivations($this->pdo, $prevLicId);
            }

            $this->pdo->prepare("
                UPDATE applicencias
                SET id_se = ?,
                    fechaactivacion_lic = COALESCE(NULLIF(fechaactivacion_lic, '0000-00-00'), CURDATE()),
                    idmodif_lic = ?,
                    fechamodif_lic = NOW()
                WHERE id_lic = ?
            ")->execute([$idSe, $adminUserId, $idLic]);
            self::syncCurrentActivations($this->pdo, $idLic);

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $this->getCommunityLicenseStatus($idSe);
    }
}
