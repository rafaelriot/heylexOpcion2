<?php
// backend/models/LeadModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';

class LeadModel extends BaseModel {
    private static bool $schemaEnsured = false;

    /**
     * Crea la tabla appleads de forma idempotente (nunca dentro de una transacción).
     */
    public static function ensureSchema(PDO $pdo): void {
        if (self::$schemaEnsured || $pdo->inTransaction()) {
            return;
        }
        self::$schemaEnsured = true;
        try {
            $exists = (bool)$pdo->query("SHOW TABLES LIKE 'appleads'")->fetch();
            if (!$exists) {
                $pdo->exec("
                    CREATE TABLE IF NOT EXISTS appleads (
                        id_lead INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                        folio_lead VARCHAR(30) NOT NULL,
                        nombre_lead VARCHAR(120) NOT NULL,
                        telefono_lead VARCHAR(30) NOT NULL,
                        email_lead VARCHAR(120) NOT NULL,
                        sector_lead VARCHAR(80) NOT NULL DEFAULT 'Residencial / Fraccionamiento',
                        ciudad_lead VARCHAR(100) NOT NULL DEFAULT '',
                        unidades_lead VARCHAR(80) NOT NULL DEFAULT '',
                        comentarios_lead TEXT DEFAULT NULL,
                        estado_lead ENUM('nuevo','contactado','cotizado','cerrado') NOT NULL DEFAULT 'nuevo',
                        notas_internas_lead TEXT DEFAULT NULL,
                        activo_lead ENUM('y','n') NOT NULL DEFAULT 'y',
                        fechaalta_lead DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        fechamodif_lead DATETIME DEFAULT NULL,
                        PRIMARY KEY (id_lead),
                        UNIQUE KEY uk_lead_folio (folio_lead),
                        KEY idx_lead_estado (estado_lead)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Solicitudes B2B de cotización desde Landing Page'
                ");
            }
        } catch (Throwable $e) {
            error_log('[HEYLEX LeadModel::ensureSchema] ' . $e->getMessage());
        }
    }

    private function formatRow(array $r): array {
        return [
            'id' => (int)$r['id_lead'],
            'folio' => $r['folio_lead'],
            'name' => $r['nombre_lead'],
            'phone' => $r['telefono_lead'],
            'email' => $r['email_lead'],
            'sector' => $r['sector_lead'],
            'city' => $r['ciudad_lead'],
            'units' => $r['unidades_lead'],
            'comments' => $r['comentarios_lead'] ?? '',
            'status' => $r['estado_lead'],
            'internalNotes' => $r['notas_internas_lead'] ?? '',
            'createdAt' => $r['fechaalta_lead']
        ];
    }

    public function createLead(array $data): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $name = trim((string)($data['name'] ?? ''));
        $phone = trim((string)($data['phone'] ?? ''));
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $sector = trim((string)($data['sector'] ?? 'Residencial / Fraccionamiento'));
        $city = trim((string)($data['city'] ?? ''));
        $units = trim((string)($data['units'] ?? ''));
        $comments = trim((string)($data['comments'] ?? ''));

        if ($name === '') {
            throw new InvalidArgumentException('El nombre de contacto es obligatorio.');
        }
        $digits = preg_replace('/\D+/', '', $phone);
        if (strlen((string)$digits) < 10) {
            throw new InvalidArgumentException('Ingresa un teléfono válido de al menos 10 dígitos.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Ingresa un correo electrónico válido.');
        }

        $folio = 'HLX-' . date('Y') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $stmt = $this->pdo->prepare("
            INSERT INTO appleads (
                folio_lead, nombre_lead, telefono_lead, email_lead,
                sector_lead, ciudad_lead, unidades_lead, comentarios_lead, estado_lead
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'nuevo')
        ");
        $stmt->execute([$folio, $name, $phone, $email, $sector, $city, $units, $comments]);
        $id = (int)$this->pdo->lastInsertId();

        $stmtRead = $this->pdo->prepare("SELECT * FROM appleads WHERE id_lead = ? LIMIT 1");
        $stmtRead->execute([$id]);
        return $this->formatRow($stmtRead->fetch());
    }

    public function listLeads(string $status = '', string $search = ''): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $sql = "SELECT * FROM appleads WHERE activo_lead = 'y'";
        $params = [];
        $status = strtolower(trim($status));
        if ($status !== '' && $status !== 'todos' && in_array($status, ['nuevo', 'contactado', 'cotizado', 'cerrado'], true)) {
            $sql .= " AND estado_lead = :status";
            $params[':status'] = $status;
        }
        $search = trim($search);
        if ($search !== '') {
            $sql .= " AND (folio_lead LIKE :q1 OR nombre_lead LIKE :q2 OR email_lead LIKE :q3 OR ciudad_lead LIKE :q4 OR sector_lead LIKE :q5)";
            $like = "%{$search}%";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }
        $sql .= " ORDER BY id_lead DESC LIMIT 200";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return array_map(fn(array $r) => $this->formatRow($r), $stmt->fetchAll());
    }

    public function updateLeadStatus(int $idLead, string $status, string $internalNotes = ''): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $status = strtolower(trim($status));
        if (!in_array($status, ['nuevo', 'contactado', 'cotizado', 'cerrado'], true)) {
            throw new InvalidArgumentException('Estatus de cotización inválido.');
        }

        $stmtCheck = $this->pdo->prepare("SELECT * FROM appleads WHERE id_lead = ? AND activo_lead = 'y' LIMIT 1");
        $stmtCheck->execute([$idLead]);
        if (!$stmtCheck->fetch()) {
            throw new RuntimeException('Solicitud de cotización no encontrada.', 404);
        }

        $this->pdo->prepare("
            UPDATE appleads SET estado_lead = ?, notas_internas_lead = ?, fechamodif_lead = NOW()
            WHERE id_lead = ?
        ")->execute([$status, trim($internalNotes), $idLead]);

        $stmtCheck->execute([$idLead]);
        return $this->formatRow($stmtCheck->fetch());
    }

    public function deleteLead(int $idLead): void {
        $this->requireConnection();
        self::ensureSchema($this->pdo);
        $this->pdo->prepare("DELETE FROM appleads WHERE id_lead = ?")->execute([$idLead]);
    }
}
