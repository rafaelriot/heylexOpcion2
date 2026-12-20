<?php
// backend/models/VehicleModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';

class VehicleModel extends BaseModel {
    private static bool $schemaChecked = false;

    public static function ensureSchema(PDO $pdo): void {
        if (self::$schemaChecked) {
            return;
        }
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `appvehiculos` (
              `id_veh` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
              `id_se` double UNSIGNED NOT NULL DEFAULT 0,
              `id_u` int(10) UNSIGNED NOT NULL,
              `placas_veh` varchar(20) NOT NULL,
              `marca_veh` varchar(60) NOT NULL DEFAULT '',
              `modelo_veh` varchar(60) NOT NULL DEFAULT '',
              `color_veh` varchar(40) NOT NULL DEFAULT '',
              `anio_veh` varchar(10) NOT NULL DEFAULT '',
              `tag_veh` varchar(40) NOT NULL DEFAULT '',
              `activo_veh` enum('y','n') NOT NULL DEFAULT 'y',
              `fechaalta_veh` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id_veh`),
              KEY `idx_veh_se_placas` (`id_se`, `placas_veh`),
              KEY `idx_veh_usuario` (`id_u`, `activo_veh`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        self::$schemaChecked = true;
    }

    public static function normalizePlate(string $plate): string {
        $clean = strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', trim($plate)));
        return substr($clean, 0, 20);
    }

    private function formatRow(array $r): array {
        $ownerName = trim(($r['nombre_u'] ?? '') . ' ' . ($r['apaterno_u'] ?? '') . ' ' . ($r['amaterno_u'] ?? ''));
        $unit = trim(($r['calle_u'] ?? '') . ' ' . ($r['numero_u'] ?? '')) ?: 'General';
        return [
            'id'           => (int)$r['id_veh'],
            'communityId'  => (int)$r['id_se'],
            'residentId'   => (int)$r['id_u'],
            'residentName' => $ownerName ?: 'Residente',
            'unit'         => $unit,
            'plate'        => $r['placas_veh'],
            'brand'        => $r['marca_veh'],
            'model'        => $r['modelo_veh'],
            'color'        => $r['color_veh'],
            'year'         => $r['anio_veh'],
            'tag'          => $r['tag_veh'],
            'residentActive' => ((int)($r['id_eu'] ?? 1) === 1 && ($r['qractivo_u'] ?? 'y') === 'y'),
            'createdAt'    => $r['fechaalta_veh'],
        ];
    }

    public function listVehicles(int $idSe, ?int $residentId = null, string $search = ''): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $sql = "
            SELECT v.*, u.nombre_u, u.apaterno_u, u.amaterno_u, u.calle_u, u.numero_u, u.id_eu, u.qractivo_u
            FROM appvehiculos v
            INNER JOIN usuarios u ON u.id_u = v.id_u
            WHERE v.activo_veh = 'y' AND v.id_se = :id_se
        ";
        $params = [':id_se' => $idSe];

        if ($residentId !== null && $residentId > 0) {
            $sql .= " AND v.id_u = :id_u";
            $params[':id_u'] = $residentId;
        }
        $search = trim($search);
        if ($search !== '') {
            $sql .= " AND (v.placas_veh LIKE :q1 OR v.marca_veh LIKE :q2 OR v.modelo_veh LIKE :q3 OR u.nombre_u LIKE :q4 OR u.apaterno_u LIKE :q5 OR u.calle_u LIKE :q6)";
            $like = "%{$search}%";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
            $params[':q6'] = $like;
        }

        $sql .= " ORDER BY v.id_veh DESC LIMIT 200";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return array_map(fn(array $r) => $this->formatRow($r), $stmt->fetchAll());
    }

    public static function getByUser(PDO $pdo, int $userId): array {
        self::ensureSchema($pdo);
        $stmt = $pdo->prepare("
            SELECT id_veh, placas_veh, marca_veh, modelo_veh, color_veh, anio_veh, tag_veh
            FROM appvehiculos
            WHERE id_u = ? AND activo_veh = 'y'
            ORDER BY id_veh DESC
        ");
        $stmt->execute([$userId]);
        return array_map(fn(array $r) => [
            'id'    => (int)$r['id_veh'],
            'plate' => $r['placas_veh'],
            'brand' => $r['marca_veh'],
            'model' => $r['modelo_veh'],
            'color' => $r['color_veh'],
            'year'  => $r['anio_veh'],
            'tag'   => $r['tag_veh'],
        ], $stmt->fetchAll());
    }

    public function findById(int $idVeh): ?array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);
        $stmt = $this->pdo->prepare("
            SELECT v.*, u.nombre_u, u.apaterno_u, u.amaterno_u, u.calle_u, u.numero_u, u.id_eu, u.qractivo_u
            FROM appvehiculos v
            INNER JOIN usuarios u ON u.id_u = v.id_u
            WHERE v.id_veh = ? AND v.activo_veh = 'y' LIMIT 1
        ");
        $stmt->execute([$idVeh]);
        $row = $stmt->fetch();
        return $row ? $this->formatRow($row) : null;
    }

    public function createVehicle(int $idSe, int $residentId, array $data): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $plate = self::normalizePlate((string)($data['plate'] ?? ''));
        $brand = substr(trim((string)($data['brand'] ?? '')), 0, 60);
        $model = substr(trim((string)($data['model'] ?? '')), 0, 60);
        $color = substr(trim((string)($data['color'] ?? '')), 0, 40);
        $year  = substr(trim((string)($data['year'] ?? '')), 0, 10);
        $tag   = substr(trim((string)($data['tag'] ?? '')), 0, 40);

        if (strlen($plate) < 4) {
            throw new InvalidArgumentException('Ingresa un número de placa válido (mínimo 4 caracteres).');
        }
        if ($brand === '' || $model === '') {
            throw new InvalidArgumentException('Marca y modelo del vehículo son obligatorios.');
        }

        $stmtDup = $this->pdo->prepare("SELECT id_veh FROM appvehiculos WHERE id_se = ? AND UPPER(REPLACE(placas_veh, '-', '')) = ? AND activo_veh = 'y' LIMIT 1");
        $stmtDup->execute([$idSe, str_replace('-', '', $plate)]);
        if ($stmtDup->fetch()) {
            throw new RuntimeException("Las placas {$plate} ya están registradas en este fraccionamiento.", 409);
        }

        $this->pdo->prepare("
            INSERT INTO appvehiculos (id_se, id_u, placas_veh, marca_veh, modelo_veh, color_veh, anio_veh, tag_veh, activo_veh, fechaalta_veh)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'y', NOW())
        ")->execute([$idSe, $residentId, $plate, $brand, $model, $color, $year, $tag]);

        return $this->findById((int)$this->pdo->lastInsertId());
    }

    public function updateVehicle(int $idVeh, array $data): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);
        $existing = $this->findById($idVeh);
        if (!$existing) {
            throw new RuntimeException('Vehículo no encontrado.', 404);
        }

        $plate = array_key_exists('plate', $data) ? self::normalizePlate((string)$data['plate']) : $existing['plate'];
        $brand = array_key_exists('brand', $data) ? substr(trim((string)$data['brand']), 0, 60) : $existing['brand'];
        $model = array_key_exists('model', $data) ? substr(trim((string)$data['model']), 0, 60) : $existing['model'];
        $color = array_key_exists('color', $data) ? substr(trim((string)$data['color']), 0, 40) : $existing['color'];
        $year  = array_key_exists('year', $data) ? substr(trim((string)$data['year']), 0, 10) : $existing['year'];
        $tag   = array_key_exists('tag', $data) ? substr(trim((string)$data['tag']), 0, 40) : $existing['tag'];

        if (strlen($plate) < 4 || $brand === '' || $model === '') {
            throw new InvalidArgumentException('Placas, marca y modelo son obligatorios.');
        }

        $stmtDup = $this->pdo->prepare("SELECT id_veh FROM appvehiculos WHERE id_se = ? AND UPPER(REPLACE(placas_veh, '-', '')) = ? AND activo_veh = 'y' AND id_veh <> ? LIMIT 1");
        $stmtDup->execute([$existing['communityId'], str_replace('-', '', $plate), $idVeh]);
        if ($stmtDup->fetch()) {
            throw new RuntimeException("Las placas {$plate} ya están registradas en otro vehículo activo.", 409);
        }

        $this->pdo->prepare("
            UPDATE appvehiculos
            SET placas_veh = ?, marca_veh = ?, modelo_veh = ?, color_veh = ?, anio_veh = ?, tag_veh = ?
            WHERE id_veh = ?
        ")->execute([$plate, $brand, $model, $color, $year, $tag, $idVeh]);

        return $this->findById($idVeh);
    }

    public function deleteVehicle(int $idVeh): void {
        $this->requireConnection();
        self::ensureSchema($this->pdo);
        $this->pdo->prepare("UPDATE appvehiculos SET activo_veh = 'n' WHERE id_veh = ?")->execute([$idVeh]);
    }
}
