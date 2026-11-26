<?php
// backend/models/LicenseModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';

class LicenseModel extends BaseModel {
    private function generateLicenseKey(): string {
        $raw = strtoupper(bin2hex(random_bytes(10)));
        return implode('-', str_split($raw, 4));
    }

    private function formatRow(array $r): array {
        return [
            'id' => (int)$r['id_lic'],
            'plan' => $r['tipo_lic'],
            'key' => $r['clave_lic'],
            'validFrom' => (!empty($r['fechaactivacion_lic']) && $r['fechaactivacion_lic'] !== '0000-00-00') ? $r['fechaactivacion_lic'] : '',
            'validUntil' => (!empty($r['fechavencimiento_lic']) && $r['fechavencimiento_lic'] !== '0000-00-00') ? $r['fechavencimiento_lic'] : '',
            'status' => $r['estado_lic'],
            'maxActivations' => (int)$r['maximasactivaciones_lic'],
            'currentActivations' => (int)($r['current_activations'] ?? $r['activacionesactuales_lic'] ?? 0),
            'assignedCount' => (int)($r['assigned_count'] ?? 0),
            'active' => $r['activo_lic'] === 'y'
        ];
    }

    private function selectSubqueries(): string {
        return "
            (SELECT COUNT(*) FROM servicios s WHERE s.id_li = l.id_lic AND s.activo_se = 'y') AS assigned_count,
            (SELECT COUNT(DISTINCT su.id_u)
             FROM servicios s
             INNER JOIN serviciosusuarios su ON s.id_se = su.id_se
             INNER JOIN usuarios u ON su.id_u = u.id_u
             WHERE s.id_li = l.id_lic AND s.activo_se = 'y' AND u.activo_u = 'y') AS current_activations
        ";
    }

    /**
     * Valida que la licencia asignada al fraccionamiento tenga cupo disponible y esté vigente
     */
    public static function assertCommunityHasActivationSlot(PDO $pdo, int $idSe): void {
        $stmtLic = $pdo->prepare("
            SELECT l.id_lic, l.tipo_lic, l.maximasactivaciones_lic, l.estado_lic, l.fechavencimiento_lic
            FROM servicios s
            INNER JOIN applicencias l ON s.id_li = l.id_lic
            WHERE s.id_se = ? AND s.activo_se = 'y' AND l.activo_lic = 'y'
            LIMIT 1
        ");
        $stmtLic->execute([$idSe]);
        $lic = $stmtLic->fetch();
        if (!$lic) {
            return;
        }

        if (strtolower((string)$lic['estado_lic']) !== 'activo') {
            throw new InvalidArgumentException("La licencia del fraccionamiento ({$lic['tipo_lic']}) no está activa.");
        }

        $validUntil = (string)($lic['fechavencimiento_lic'] ?? '');
        if ($validUntil !== '' && $validUntil !== '0000-00-00' && strtotime($validUntil . ' 23:59:59') < time()) {
            throw new InvalidArgumentException("La licencia del fraccionamiento ({$lic['tipo_lic']}) venció el {$validUntil}.");
        }

        $max = (int)$lic['maximasactivaciones_lic'];
        if ($max <= 0) {
            return;
        }

        $stmtCount = $pdo->prepare("
            SELECT COUNT(DISTINCT su.id_u)
            FROM servicios s
            INNER JOIN serviciosusuarios su ON s.id_se = su.id_se
            INNER JOIN usuarios u ON su.id_u = u.id_u
            WHERE s.id_li = ? AND s.activo_se = 'y' AND u.activo_u = 'y'
        ");
        $stmtCount->execute([(int)$lic['id_lic']]);
        $used = (int)$stmtCount->fetchColumn();

        if ($used >= $max) {
            throw new InvalidArgumentException("El plan \"{$lic['tipo_lic']}\" alcanzó su límite de {$max} activaciones ({$used}/{$max}).");
        }
    }

    /**
     * Lista el catálogo independiente de planes y licencias activas
     */
    public function listLicenses(string $search = ''): array {
        $this->requireConnection();
        $search = trim($search);

        $sql = "
            SELECT l.*,
                   {$this->selectSubqueries()}
            FROM applicencias l
            WHERE l.activo_lic = 'y'
        ";
        $params = [];

        if ($search !== '') {
            $sql .= " AND (l.tipo_lic LIKE :q1 OR l.clave_lic LIKE :q2)";
            $like = "%{$search}%";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }

        $sql .= " ORDER BY l.id_lic DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map(fn(array $r) => $this->formatRow($r), $stmt->fetchAll());
    }

    /**
     * Crea una nueva licencia / plan en el catálogo
     */
    public function createLicense(array $data, int $creatorId): array {
        $this->requireConnection();

        $plan = trim((string)($data['plan'] ?? ''));
        if ($plan === '') {
            throw new InvalidArgumentException('El nombre del plan es obligatorio.');
        }

        $key = strtoupper(trim((string)($data['key'] ?? ''))) ?: $this->generateLicenseKey();
        $stmtDup = $this->pdo->prepare("SELECT id_lic FROM applicencias WHERE clave_lic = ? LIMIT 1");
        $stmtDup->execute([$key]);
        if ($stmtDup->fetch()) {
            throw new RuntimeException('Ya existe una licencia con esa clave.', 409);
        }

        $validFrom = trim((string)($data['validFrom'] ?? '')) ?: date('Y-m-d');
        $validUntil = trim((string)($data['validUntil'] ?? '')) ?: date('Y-m-d', strtotime('+1 year'));
        $status = in_array(($data['status'] ?? 'activo'), ['activo', 'inactivo', 'expirado'], true)
            ? $data['status']
            : 'activo';
        $maxActivations = max(1, (int)($data['maxActivations'] ?? 200));

        $stmtIns = $this->pdo->prepare("
            INSERT INTO applicencias (
                id_cl, id_se, tipo_lic, clave_lic, validarchecksum_lic,
                fechacreacion_lic, fechaactivacion_lic, fechavencimiento_lic,
                estado_lic, maximasactivaciones_lic, activacionesactuales_lic, activo_lic, idalta_lic
            ) VALUES (
                0, 0, ?, ?, 'y',
                CURDATE(), ?, ?,
                ?, ?, 0, 'y', ?
            )
        ");
        $stmtIns->execute([$plan, $key, $validFrom, $validUntil, $status, $maxActivations, $creatorId]);
        $newId = (int)$this->pdo->lastInsertId();

        $stmtRead = $this->pdo->prepare("
            SELECT l.*, {$this->selectSubqueries()}
            FROM applicencias l WHERE l.id_lic = ? LIMIT 1
        ");
        $stmtRead->execute([$newId]);
        return $this->formatRow($stmtRead->fetch());
    }

    /**
     * Actualiza un plan o licencia existente del catálogo
     */
    public function updateLicense(int $idLic, array $data, int $modifierId): array {
        $this->requireConnection();

        $stmtCheck = $this->pdo->prepare("SELECT * FROM applicencias WHERE id_lic = ? AND activo_lic = 'y' LIMIT 1");
        $stmtCheck->execute([$idLic]);
        $existing = $stmtCheck->fetch();
        if (!$existing) {
            throw new RuntimeException('Licencia no encontrada.', 404);
        }

        $plan = trim((string)($data['plan'] ?? ''));
        if ($plan === '') {
            throw new InvalidArgumentException('El nombre del plan es obligatorio.');
        }

        $key = strtoupper(trim((string)($data['key'] ?? ''))) ?: $existing['clave_lic'];
        $stmtDup = $this->pdo->prepare("SELECT id_lic FROM applicencias WHERE clave_lic = ? AND id_lic <> ? LIMIT 1");
        $stmtDup->execute([$key, $idLic]);
        if ($stmtDup->fetch()) {
            throw new RuntimeException('Ya existe otra licencia con esa clave.', 409);
        }

        $validFrom = trim((string)($data['validFrom'] ?? '')) ?: ($existing['fechaactivacion_lic'] ?: date('Y-m-d'));
        $validUntil = trim((string)($data['validUntil'] ?? '')) ?: date('Y-m-d', strtotime('+1 year'));
        $status = in_array(($data['status'] ?? $existing['estado_lic']), ['activo', 'inactivo', 'expirado'], true)
            ? $data['status']
            : 'activo';
        $maxActivations = max(1, (int)($data['maxActivations'] ?? $existing['maximasactivaciones_lic']));

        $this->pdo->prepare("
            UPDATE applicencias SET
                tipo_lic = ?, clave_lic = ?,
                fechaactivacion_lic = ?, fechavencimiento_lic = ?,
                estado_lic = ?, maximasactivaciones_lic = ?,
                idmodif_lic = ?, fechamodif_lic = NOW()
            WHERE id_lic = ?
        ")->execute([$plan, $key, $validFrom, $validUntil, $status, $maxActivations, $modifierId, $idLic]);

        // Sincronizar clave en comunidades que tengan esta licencia asignada
        $this->pdo->prepare("UPDATE appcomunidades SET codigo_li = ? WHERE id_li = ?")->execute([$key, $idLic]);

        $stmtRead = $this->pdo->prepare("
            SELECT l.*, {$this->selectSubqueries()}
            FROM applicencias l WHERE l.id_lic = ? LIMIT 1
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
            throw new InvalidArgumentException('No se puede eliminar esta licencia porque está asignada a uno o más fraccionamientos activos.');
        }

        $this->pdo->prepare("
            UPDATE applicencias SET activo_lic = 'n', estado_lic = 'inactivo', idmodif_lic = ?, fechamodif_lic = NOW()
            WHERE id_lic = ?
        ")->execute([$modifierId, $idLic]);
    }
}
