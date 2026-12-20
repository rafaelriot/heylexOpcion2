<?php
// backend/models/AuditModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';

class AuditModel extends BaseModel {
    private static bool $schemaChecked = false;

    public static function ensureSchema(PDO $pdo): void {
        if (self::$schemaChecked) {
            return;
        }
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `appauditoria` (
              `id_aud` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
              `id_se` double UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Fraccionamiento (0 = global)',
              `id_u` int(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Usuario actor',
              `actor_nombre_aud` varchar(150) NOT NULL DEFAULT '',
              `rol_aud` varchar(40) NOT NULL DEFAULT '',
              `modulo_aud` varchar(50) NOT NULL DEFAULT '',
              `accion_aud` varchar(60) NOT NULL DEFAULT '',
              `entidad_id_aud` varchar(80) NOT NULL DEFAULT '',
              `resumen_aud` varchar(255) NOT NULL DEFAULT '',
              `detalle_json` mediumtext DEFAULT NULL,
              `ip_aud` varchar(64) NOT NULL DEFAULT '',
              `fecha_aud` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id_aud`),
              KEY `idx_aud_se_fecha` (`id_se`, `fecha_aud`),
              KEY `idx_aud_modulo` (`modulo_aud`),
              KEY `idx_aud_actor` (`id_u`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            COMMENT='Bitácora forense de auditoría administrativa HEYLEX'
        ");
        self::$schemaChecked = true;
    }

    public static function getClientIp(): string {
        $raw = $_SERVER['HTTP_CF_CONNECTING_IP']
            ?? (isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR'])[0] : null)
            ?? ($_SERVER['REMOTE_ADDR'] ?? '');
        $ip = trim((string)$raw);
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : 'unknown';
    }

    public static function roleNameFromId(int $roleId): string {
        return match ($roleId) {
            6 => 'ADMINISTRADOR_GENERAL',
            4 => 'ADMINISTRADOR',
            3 => 'GUARDIA',
            5 => 'RESIDENTE',
            default => 'SISTEMA',
        };
    }

    /**
     * Registra un evento administrativo en appauditoria de forma segura (nunca rompe el flujo principal si falla).
     */
    public static function record(
        int $idSe,
        int $actorUserId,
        int $actorRoleId,
        string $module,
        string $action,
        string $entityId,
        string $summary,
        array $details = [],
        ?string $actorName = null
    ): void {
        try {
            $pdo = Database::getConnection();
            if (!$pdo) {
                return;
            }
            self::ensureSchema($pdo);

            $name = trim((string)($actorName ?? ''));
            if ($name === '' && $actorUserId > 0) {
                $st = $pdo->prepare("SELECT nombre_u, apaterno_u, email_u FROM usuarios WHERE id_u = ? LIMIT 1");
                $st->execute([$actorUserId]);
                $u = $st->fetch();
                if ($u) {
                    $name = trim("{$u['nombre_u']} {$u['apaterno_u']}") ?: (string)$u['email_u'];
                }
            }
            if ($name === '') {
                $name = 'Sistema';
            }

            $stmt = $pdo->prepare("
                INSERT INTO appauditoria (
                    id_se, id_u, actor_nombre_aud, rol_aud, modulo_aud,
                    accion_aud, entidad_id_aud, resumen_aud, detalle_json, ip_aud, fecha_aud
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([
                max(0, $idSe),
                max(0, $actorUserId),
                substr($name, 0, 150),
                self::roleNameFromId($actorRoleId),
                substr(strtolower(trim($module)), 0, 50),
                substr(strtolower(trim($action)), 0, 60),
                substr($entityId, 0, 80),
                substr($summary, 0, 255),
                $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
                self::getClientIp(),
            ]);
        } catch (Throwable $e) {
            error_log('[HEYLEX AUDIT] ' . $e->getMessage());
        }
    }

    public function listLogs(int $idSe, bool $isGeneralAdmin, string $module = '', string $search = '', int $limit = 120): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $sql = "SELECT * FROM appauditoria WHERE 1=1";
        $params = [];

        if ($isGeneralAdmin) {
            if ($idSe > 0) {
                $sql .= " AND (id_se = :id_se OR id_se = 0)";
                $params[':id_se'] = $idSe;
            }
        } else {
            $sql .= " AND id_se = :id_se";
            $params[':id_se'] = $idSe;
        }

        $module = strtolower(trim($module));
        if ($module !== '' && $module !== 'all') {
            $sql .= " AND modulo_aud = :mod";
            $params[':mod'] = $module;
        }

        $search = trim($search);
        if ($search !== '') {
            $sql .= " AND (actor_nombre_aud LIKE :q1 OR resumen_aud LIKE :q2 OR accion_aud LIKE :q3 OR entidad_id_aud LIKE :q4 OR ip_aud LIKE :q5)";
            $like = "%{$search}%";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }

        $limit = max(1, min(300, $limit));
        $sql .= " ORDER BY id_aud DESC LIMIT {$limit}";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return array_map(fn(array $r) => [
            'id'        => (int)$r['id_aud'],
            'communityId' => (int)$r['id_se'],
            'actorId'   => (int)$r['id_u'],
            'actorName' => $r['actor_nombre_aud'],
            'role'      => $r['rol_aud'],
            'module'    => $r['modulo_aud'],
            'action'    => $r['accion_aud'],
            'entityId'  => $r['entidad_id_aud'],
            'summary'   => $r['resumen_aud'],
            'details'   => !empty($r['detalle_json']) ? json_decode((string)$r['detalle_json'], true) : null,
            'ip'        => $r['ip_aud'],
            'createdAt' => $r['fecha_aud'],
        ], $stmt->fetchAll());
    }
}
