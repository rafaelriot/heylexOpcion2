<?php
// backend/models/IncidentModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';

class IncidentModel extends BaseModel {
    private static bool $schemaChecked = false;

    public static function ensureSchema(PDO $pdo): void {
        if (self::$schemaChecked) {
            return;
        }
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `appincidencias` (
              `id_inc` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
              `id_se` double UNSIGNED NOT NULL DEFAULT 0,
              `id_u` int(10) UNSIGNED NOT NULL,
              `tipo_inc` enum('emergencia','seguridad','mantenimiento','ruido','otro') NOT NULL DEFAULT 'mantenimiento',
              `prioridad_inc` enum('baja','media','alta','critica') NOT NULL DEFAULT 'media',
              `titulo_inc` varchar(160) NOT NULL,
              `descripcion_inc` text NOT NULL,
              `ubicacion_inc` varchar(160) NOT NULL DEFAULT '',
              `estado_inc` enum('abierto','en_proceso','resuelto','cerrado') NOT NULL DEFAULT 'abierto',
              `respuesta_inc` text DEFAULT NULL,
              `idatendio_inc` int(10) UNSIGNED DEFAULT NULL,
              `fechaalta_inc` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `fechacierre_inc` datetime DEFAULT NULL,
              PRIMARY KEY (`id_inc`),
              KEY `idx_inc_se_estado` (`id_se`, `estado_inc`, `tipo_inc`),
              KEY `idx_inc_usuario` (`id_u`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        self::$schemaChecked = true;
    }

    private function formatRow(array $r): array {
        $reporter = trim(($r['nombre_u'] ?? '') . ' ' . ($r['apaterno_u'] ?? '') . ' ' . ($r['amaterno_u'] ?? ''));
        $unit = trim(($r['calle_u'] ?? '') . ' ' . ($r['numero_u'] ?? '')) ?: 'General';
        $phone = ($r['telefonomovil_u'] ?? '') ?: ($r['telefonocasa_u'] ?? '');
        $handler = trim(($r['handler_nombre'] ?? '') . ' ' . ($r['handler_apaterno'] ?? ''));

        return [
            'id'           => (int)$r['id_inc'],
            'communityId'  => (int)$r['id_se'],
            'residentId'   => (int)$r['id_u'],
            'residentName' => $reporter ?: 'Residente',
            'unit'         => $unit,
            'phone'        => $phone,
            'type'         => $r['tipo_inc'],
            'priority'     => $r['prioridad_inc'],
            'title'        => $r['titulo_inc'],
            'description'  => $r['descripcion_inc'],
            'location'     => $r['ubicacion_inc'] ?: $unit,
            'status'       => $r['estado_inc'],
            'response'     => $r['respuesta_inc'] ?? '',
            'handledBy'    => $handler ?: null,
            'createdAt'    => $r['fechaalta_inc'],
            'closedAt'     => $r['fechacierre_inc'],
        ];
    }

    public function listIncidents(int $idSe, ?int $residentId = null, string $status = '', string $type = '', bool $onlyActiveEmergencies = false): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $sql = "
            SELECT i.*,
                   u.nombre_u, u.apaterno_u, u.amaterno_u, u.calle_u, u.numero_u, u.telefonomovil_u, u.telefonocasa_u,
                   h.nombre_u AS handler_nombre, h.apaterno_u AS handler_apaterno
            FROM appincidencias i
            INNER JOIN usuarios u ON u.id_u = i.id_u
            LEFT JOIN usuarios h ON h.id_u = i.idatendio_inc
            WHERE i.id_se = :id_se
        ";
        $params = [':id_se' => $idSe];

        if ($residentId !== null && $residentId > 0) {
            $sql .= " AND i.id_u = :id_u";
            $params[':id_u'] = $residentId;
        }
        if ($onlyActiveEmergencies) {
            $sql .= " AND i.tipo_inc = 'emergencia' AND i.estado_inc IN ('abierto', 'en_proceso')";
        } else {
            if ($status !== '' && $status !== 'todos') {
                $sql .= " AND i.estado_inc = :st";
                $params[':st'] = $status;
            }
            if ($type !== '' && $type !== 'todos') {
                $sql .= " AND i.tipo_inc = :tp";
                $params[':tp'] = $type;
            }
        }

        $sql .= " ORDER BY CASE WHEN i.tipo_inc = 'emergencia' AND i.estado_inc = 'abierto' THEN 0 ELSE 1 END ASC, i.id_inc DESC LIMIT 150";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return array_map(fn(array $r) => $this->formatRow($r), $stmt->fetchAll());
    }

    public function findById(int $idInc): ?array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);
        $stmt = $this->pdo->prepare("
            SELECT i.*,
                   u.nombre_u, u.apaterno_u, u.amaterno_u, u.calle_u, u.numero_u, u.telefonomovil_u, u.telefonocasa_u,
                   h.nombre_u AS handler_nombre, h.apaterno_u AS handler_apaterno
            FROM appincidencias i
            INNER JOIN usuarios u ON u.id_u = i.id_u
            LEFT JOIN usuarios h ON h.id_u = i.idatendio_inc
            WHERE i.id_inc = ? LIMIT 1
        ");
        $stmt->execute([$idInc]);
        $row = $stmt->fetch();
        return $row ? $this->formatRow($row) : null;
    }

    public function createIncident(int $idSe, int $userId, array $data): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $rawType = strtolower(trim((string)($data['type'] ?? 'mantenimiento')));
        $type = in_array($rawType, ['emergencia', 'seguridad', 'mantenimiento', 'ruido', 'otro'], true) ? $rawType : 'mantenimiento';
        $rawPrio = strtolower(trim((string)($data['priority'] ?? ($type === 'emergencia' ? 'critica' : 'media'))));
        $priority = in_array($rawPrio, ['baja', 'media', 'alta', 'critica'], true) ? $rawPrio : 'media';
        if ($type === 'emergencia') {
            $priority = 'critica';
        }

        $title = substr(trim((string)($data['title'] ?? ($type === 'emergencia' ? 'ALERTA DE EMERGENCIA SOS' : ''))), 0, 160);
        $description = trim((string)($data['description'] ?? ($type === 'emergencia' ? 'Solicitud inmediata de apoyo a Caseta de Seguridad.' : '')));
        $location = substr(trim((string)($data['location'] ?? '')), 0, 160);

        if ($title === '' || $description === '') {
            throw new InvalidArgumentException('Título y descripción del reporte son obligatorios.');
        }

        $this->pdo->prepare("
            INSERT INTO appincidencias (
                id_se, id_u, tipo_inc, prioridad_inc, titulo_inc, descripcion_inc, ubicacion_inc, estado_inc, fechaalta_inc
            ) VALUES (?, ?, ?, ?, ?, ?, ?, 'abierto', NOW())
        ")->execute([$idSe, $userId, $type, $priority, $title, $description, $location]);

        return $this->findById((int)$this->pdo->lastInsertId());
    }

    public function updateIncident(int $idInc, int $handlerId, array $data): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);
        $existing = $this->findById($idInc);
        if (!$existing) {
            throw new RuntimeException('Incidencia no encontrada.', 404);
        }

        $rawStatus = strtolower(trim((string)($data['status'] ?? $existing['status'])));
        $status = in_array($rawStatus, ['abierto', 'en_proceso', 'resuelto', 'cerrado'], true) ? $rawStatus : $existing['status'];
        $response = array_key_exists('response', $data) ? trim((string)$data['response']) : $existing['response'];
        $closedAt = in_array($status, ['resuelto', 'cerrado'], true) ? date('Y-m-d H:i:s') : null;

        $this->pdo->prepare("
            UPDATE appincidencias
            SET estado_inc = ?, respuesta_inc = ?, idatendio_inc = ?, fechacierre_inc = COALESCE(?, fechacierre_inc)
            WHERE id_inc = ?
        ")->execute([$status, $response, $handlerId, $closedAt, $idInc]);

        return $this->findById($idInc);
    }
}
