<?php
// backend/models/PlanModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';

class PlanModel extends BaseModel {
    private static bool $schemaEnsured = false;

    /**
     * Crea tabla appplanes, agrega applicencias.id_plan, siembra planes base
     * y vincula licencias existentes sin pérdida de datos (idempotente).
     */
    public static function ensureSchema(PDO $pdo): void {
        if (self::$schemaEnsured) {
            return;
        }
        // Nunca ejecutar DDL (CREATE/ALTER) dentro de una transacción activa en MySQL (causa implicit commit)
        if ($pdo->inTransaction()) {
            return;
        }
        self::$schemaEnsured = true;

        try {
            $tableExists = (bool)$pdo->query("SHOW TABLES LIKE 'appplanes'")->fetch();
            if (!$tableExists) {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS appplanes (
                        id_plan INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                        codigo_plan VARCHAR(40) NOT NULL,
                        nombre_plan VARCHAR(100) NOT NULL,
                        descripcion_plan VARCHAR(255) NOT NULL DEFAULT '',
                        max_activaciones_plan INT(10) UNSIGNED NOT NULL DEFAULT 50,
                        duracion_meses_plan INT(10) UNSIGNED NOT NULL DEFAULT 12,
                        precio_plan DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                        activo_plan ENUM('y','n') NOT NULL DEFAULT 'y',
                        idalta_plan INT(10) UNSIGNED NOT NULL DEFAULT 0,
                        fechaalta_plan DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        idmodif_plan INT(10) UNSIGNED DEFAULT NULL,
                        fechamodif_plan DATETIME DEFAULT NULL,
                        PRIMARY KEY (id_plan),
                        UNIQUE KEY uk_plan_codigo (codigo_plan)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Catálogo de planes SaaS HEYLEX'
                ");
            }

            // Asegurar columna id_plan en applicencias
            $colCheck = $pdo->query("SHOW COLUMNS FROM applicencias LIKE 'id_plan'")->fetch();
            if (!$colCheck) {
                $pdo->exec("ALTER TABLE applicencias ADD COLUMN id_plan INT(10) UNSIGNED NOT NULL DEFAULT 0 AFTER id_se");
                try {
                    $pdo->exec("ALTER TABLE applicencias ADD KEY idx_lic_plan (id_plan)");
                } catch (Throwable $e) {
                    // Índice opcional si ya existe
                }
            }

            // Sembrar catálogo inicial si está vacío
            $count = (int)$pdo->query("SELECT COUNT(*) FROM appplanes")->fetchColumn();
            if ($count === 0) {
                $stmtSeed = $pdo->prepare("
                    INSERT INTO appplanes (codigo_plan, nombre_plan, descripcion_plan, max_activaciones_plan, duracion_meses_plan, precio_plan, activo_plan)
                    VALUES (?, ?, ?, ?, ?, ?, 'y')
                ");
                $defaults = [
                    ['PILOTO',     'Plan Piloto / Evaluación',  'Ideal para pruebas operativas de caseta y portal hasta 15 residentes.',  15,  1,    0.00],
                    ['BASICO',     'Plan Residencial Básico',   'Fraccionamientos y privadas pequeñas hasta 50 residentes activos.',      50, 12, 1990.00],
                    ['PRO',        'Plan Residencial Pro',      'Residenciales y condominios medianos hasta 200 residentes activos.',    200, 12, 3990.00],
                    ['ENTERPRISE', 'Plan Enterprise / Macro',   'Desarrollos grandes y corporativos hasta 500 residentes activos.',      500, 12, 7490.00],
                ];
                foreach ($defaults as $row) {
                    $stmtSeed->execute($row);
                }
            }

            // Vincular licencias legacy que aún tengan id_plan = 0 al plan más acorde
            $unlinked = $pdo->query("SELECT id_lic, maximasactivaciones_lic FROM applicencias WHERE id_plan = 0")->fetchAll();
            if ($unlinked) {
                $plans = $pdo->query("
                    SELECT id_plan, max_activaciones_plan
                    FROM appplanes
                    WHERE activo_plan = 'y'
                    ORDER BY max_activaciones_plan ASC
                ")->fetchAll();

                if ($plans) {
                    $upd = $pdo->prepare("UPDATE applicencias SET id_plan = ? WHERE id_lic = ?");
                    foreach ($unlinked as $lic) {
                        $cap = (int)$lic['maximasactivaciones_lic'];
                        $chosenId = (int)$plans[count($plans) - 1]['id_plan'];
                        foreach ($plans as $p) {
                            if ($cap <= (int)$p['max_activaciones_plan']) {
                                $chosenId = (int)$p['id_plan'];
                                break;
                            }
                        }
                        $upd->execute([$chosenId, (int)$lic['id_lic']]);
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[HEYLEX PlanModel::ensureSchema] ' . $e->getMessage());
        }
    }

    private function formatRow(array $r): array {
        return [
            'id' => (int)$r['id_plan'],
            'code' => $r['codigo_plan'],
            'name' => $r['nombre_plan'],
            'description' => $r['descripcion_plan'] ?? '',
            'maxActivations' => (int)$r['max_activaciones_plan'],
            'durationMonths' => (int)$r['duracion_meses_plan'],
            'price' => (float)$r['precio_plan'],
            'licensesCount' => (int)($r['licenses_count'] ?? 0),
            'active' => $r['activo_plan'] === 'y'
        ];
    }

    public function listPlans(string $search = ''): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $search = trim($search);
        $sql = "
            SELECT p.*,
                   (SELECT COUNT(*) FROM applicencias l WHERE l.id_plan = p.id_plan AND l.activo_lic = 'y') AS licenses_count
            FROM appplanes p
            WHERE p.activo_plan = 'y'
        ";
        $params = [];
        if ($search !== '') {
            $sql .= " AND (p.nombre_plan LIKE :q1 OR p.codigo_plan LIKE :q2 OR p.descripcion_plan LIKE :q3)";
            $like = "%{$search}%";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
        }
        $sql .= " ORDER BY p.max_activaciones_plan ASC, p.id_plan ASC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return array_map(fn(array $r) => $this->formatRow($r), $stmt->fetchAll());
    }

    public function findById(int $idPlan): ?array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $stmt = $this->pdo->prepare("
            SELECT p.*,
                   (SELECT COUNT(*) FROM applicencias l WHERE l.id_plan = p.id_plan AND l.activo_lic = 'y') AS licenses_count
            FROM appplanes p
            WHERE p.id_plan = ? AND p.activo_plan = 'y'
            LIMIT 1
        ");
        $stmt->execute([$idPlan]);
        $row = $stmt->fetch();
        return $row ? $this->formatRow($row) : null;
    }

    private function normalizeCode(string $rawCode, string $fallbackName): string {
        $base = trim($rawCode) !== '' ? $rawCode : $fallbackName;
        $slug = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', $base) ?? '');
        $slug = trim($slug, '_');
        if ($slug === '') {
            $slug = 'PLAN_' . strtoupper(bin2hex(random_bytes(3)));
        }
        return substr($slug, 0, 40);
    }

    public function createPlan(array $data, int $creatorId): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('El nombre del plan es obligatorio.');
        }

        $code = $this->normalizeCode((string)($data['code'] ?? ''), $name);
        $description = trim((string)($data['description'] ?? ''));
        $maxActivations = (int)($data['maxActivations'] ?? 0);
        if ($maxActivations < 1) {
            throw new InvalidArgumentException('El límite de residentes/activaciones debe ser al menos 1.');
        }
        $durationMonths = max(1, min(60, (int)($data['durationMonths'] ?? 12)));
        $price = max(0.0, (float)($data['price'] ?? 0));

        $stmtDup = $this->pdo->prepare("SELECT id_plan FROM appplanes WHERE UPPER(codigo_plan) = ? LIMIT 1");
        $stmtDup->execute([$code]);
        if ($stmtDup->fetch()) {
            throw new RuntimeException('Ya existe un plan con ese código.', 409);
        }

        $stmtIns = $this->pdo->prepare("
            INSERT INTO appplanes (
                codigo_plan, nombre_plan, descripcion_plan,
                max_activaciones_plan, duracion_meses_plan, precio_plan,
                activo_plan, idalta_plan
            ) VALUES (?, ?, ?, ?, ?, ?, 'y', ?)
        ");
        $stmtIns->execute([$code, $name, $description, $maxActivations, $durationMonths, $price, $creatorId]);
        $newId = (int)$this->pdo->lastInsertId();

        return $this->findById($newId);
    }

    public function updatePlan(int $idPlan, array $data, int $modifierId): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $existing = $this->findById($idPlan);
        if (!$existing) {
            throw new RuntimeException('Plan no encontrado.', 404);
        }

        $name = trim((string)($data['name'] ?? $existing['name']));
        if ($name === '') {
            throw new InvalidArgumentException('El nombre del plan es obligatorio.');
        }

        $code = array_key_exists('code', $data) && trim((string)$data['code']) !== ''
            ? $this->normalizeCode((string)$data['code'], $name)
            : $existing['code'];
        $description = array_key_exists('description', $data)
            ? trim((string)$data['description'])
            : $existing['description'];
        $maxActivations = array_key_exists('maxActivations', $data)
            ? (int)$data['maxActivations']
            : $existing['maxActivations'];
        if ($maxActivations < 1) {
            throw new InvalidArgumentException('El límite de residentes/activaciones debe ser al menos 1.');
        }
        $durationMonths = max(1, min(60, (int)($data['durationMonths'] ?? $existing['durationMonths'])));
        $price = max(0.0, (float)($data['price'] ?? $existing['price']));

        $stmtDup = $this->pdo->prepare("SELECT id_plan FROM appplanes WHERE UPPER(codigo_plan) = ? AND id_plan <> ? LIMIT 1");
        $stmtDup->execute([$code, $idPlan]);
        if ($stmtDup->fetch()) {
            throw new RuntimeException('Ya existe otro plan con ese código.', 409);
        }

        // Validar que ninguna licencia vinculada a este plan exceda el nuevo tope fijo
        $stmtPeak = $this->pdo->prepare("
            SELECT COALESCE(MAX(sub.cnt), 0) AS peak_residents
            FROM (
                SELECT l.id_lic, COUNT(DISTINCT su.id_u) AS cnt
                FROM applicencias l
                INNER JOIN servicios s ON s.id_li = l.id_lic AND s.activo_se = 'y'
                INNER JOIN serviciosusuarios su ON su.id_se = s.id_se
                INNER JOIN usuarios u ON u.id_u = su.id_u AND u.activo_u = 'y' AND u.id_ro = 5
                WHERE l.id_plan = ? AND l.activo_lic = 'y'
                GROUP BY l.id_lic
            ) sub
        ");
        $stmtPeak->execute([$idPlan]);
        $peakResidents = (int)$stmtPeak->fetchColumn();
        if ($maxActivations < $peakResidents) {
            throw new InvalidArgumentException(
                "No puedes reducir el límite del plan a {$maxActivations} residentes porque una licencia vinculada ya tiene {$peakResidents} residentes activos."
            );
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("
                UPDATE appplanes SET
                    codigo_plan = ?, nombre_plan = ?, descripcion_plan = ?,
                    max_activaciones_plan = ?, duracion_meses_plan = ?, precio_plan = ?,
                    idmodif_plan = ?, fechamodif_plan = NOW()
                WHERE id_plan = ?
            ")->execute([$code, $name, $description, $maxActivations, $durationMonths, $price, $modifierId, $idPlan]);

            // Propagar nombre y cupo fijo a todas las licencias activas de este plan
            $this->pdo->prepare("
                UPDATE applicencias
                SET tipo_lic = ?, maximasactivaciones_lic = ?, idmodif_lic = ?, fechamodif_lic = NOW()
                WHERE id_plan = ? AND activo_lic = 'y'
            ")->execute([$name, $maxActivations, $modifierId, $idPlan]);

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $this->findById($idPlan);
    }

    public function deletePlan(int $idPlan, int $modifierId): void {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $existing = $this->findById($idPlan);
        if (!$existing) {
            throw new RuntimeException('Plan no encontrado.', 404);
        }

        if ($existing['licensesCount'] > 0) {
            throw new InvalidArgumentException(
                "No se puede eliminar el plan \"{$existing['name']}\" porque tiene {$existing['licensesCount']} licencia(s) activa(s) vinculada(s)."
            );
        }

        $this->pdo->prepare("
            UPDATE appplanes SET activo_plan = 'n', idmodif_plan = ?, fechamodif_plan = NOW()
            WHERE id_plan = ?
        ")->execute([$modifierId, $idPlan]);
    }
}
