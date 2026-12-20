<?php
// backend/models/ReservationModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';
require_once __DIR__ . '/FinanceModel.php';

class ReservationModel extends BaseModel {
    private static bool $schemaChecked = false;

    public static function ensureSchema(PDO $pdo): void {
        if (self::$schemaChecked) {
            return;
        }
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `appreservas` (
              `id_res` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
              `id_se` double UNSIGNED NOT NULL DEFAULT 0,
              `id_rec` double UNSIGNED NOT NULL,
              `id_u` int(10) UNSIGNED NOT NULL,
              `fecha_res` date NOT NULL,
              `horainicio_res` time NOT NULL,
              `horafin_res` time NOT NULL,
              `invitados_res` int(10) UNSIGNED NOT NULL DEFAULT 1,
              `notas_res` varchar(300) NOT NULL DEFAULT '',
              `costo_res` decimal(10,2) NOT NULL DEFAULT 0.00,
              `id_cuo` double UNSIGNED DEFAULT NULL,
              `estado_res` enum('confirmada','pendiente_pago','cancelada','completada') NOT NULL DEFAULT 'confirmada',
              `fechaalta_res` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id_res`),
              KEY `idx_res_se_fecha` (`id_se`, `fecha_res`),
              KEY `idx_res_rec_fecha` (`id_rec`, `fecha_res`, `estado_res`),
              KEY `idx_res_usuario` (`id_u`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
        self::$schemaChecked = true;
    }

    private function formatRow(array $r): array {
        $residentName = trim(($r['nombre_u'] ?? '') . ' ' . ($r['apaterno_u'] ?? '') . ' ' . ($r['amaterno_u'] ?? ''));
        $unit = trim(($r['calle_u'] ?? '') . ' ' . ($r['numero_u'] ?? '')) ?: 'General';
        return [
            'id'           => (int)$r['id_res'],
            'communityId'  => (int)$r['id_se'],
            'amenidadId'   => (int)$r['id_rec'],
            'amenidadName' => $r['nombre_rec'] ?? 'Amenidad',
            'residentId'   => (int)$r['id_u'],
            'residentName' => $residentName ?: 'Residente',
            'unit'         => $unit,
            'date'         => $r['fecha_res'],
            'startTime'    => substr((string)$r['horainicio_res'], 0, 5),
            'endTime'      => substr((string)$r['horafin_res'], 0, 5),
            'guests'       => (int)$r['invitados_res'],
            'notes'        => $r['notas_res'] ?? '',
            'cost'         => (float)$r['costo_res'],
            'cuotaId'      => !empty($r['id_cuo']) ? (int)$r['id_cuo'] : null,
            'cuotaStatus'  => $r['estado_cuo'] ?? null,
            'status'       => $r['estado_res'],
            'createdAt'    => $r['fechaalta_res'],
        ];
    }

    public function listReservations(int $idSe, ?int $residentId = null, ?int $amenidadId = null, string $date = '', string $status = ''): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        // Sincronizar automáticamente reservas 'pendiente_pago' cuya cuota ya fue pagada -> 'confirmada'
        $this->pdo->prepare("
            UPDATE appreservas r
            INNER JOIN appcuotas c ON c.id_cuo = r.id_cuo
            SET r.estado_res = 'confirmada'
            WHERE r.id_se = ? AND r.estado_res = 'pendiente_pago' AND c.estado_cuo = 'pagada'
        ")->execute([$idSe]);

        $sql = "
            SELECT r.*, a.nombre_rec, u.nombre_u, u.apaterno_u, u.amaterno_u, u.calle_u, u.numero_u, c.estado_cuo
            FROM appreservas r
            INNER JOIN apprecursos a ON a.id_rec = r.id_rec
            INNER JOIN usuarios u ON u.id_u = r.id_u
            LEFT JOIN appcuotas c ON c.id_cuo = r.id_cuo
            WHERE r.id_se = :id_se
        ";
        $params = [':id_se' => $idSe];

        if ($residentId !== null && $residentId > 0) {
            $sql .= " AND r.id_u = :id_u";
            $params[':id_u'] = $residentId;
        }
        if ($amenidadId !== null && $amenidadId > 0) {
            $sql .= " AND r.id_rec = :id_rec";
            $params[':id_rec'] = $amenidadId;
        }
        if ($date !== '') {
            $sql .= " AND r.fecha_res = :fecha";
            $params[':fecha'] = $date;
        }
        if ($status !== '' && $status !== 'todas') {
            $sql .= " AND r.estado_res = :status";
            $params[':status'] = $status;
        }

        $sql .= " ORDER BY r.fecha_res DESC, r.horainicio_res ASC, r.id_res DESC LIMIT 150";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return array_map(fn(array $r) => $this->formatRow($r), $stmt->fetchAll());
    }

    /**
     * Devuelve bloques horarios ocupados para una amenidad y fecha (sin exponer datos privados de otros residentes)
     */
    public function getOccupiedSlots(int $idSe, int $amenidadId, string $date): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);
        $stmt = $this->pdo->prepare("
            SELECT horainicio_res, horafin_res, estado_res
            FROM appreservas
            WHERE id_se = ? AND id_rec = ? AND fecha_res = ? AND estado_res IN ('confirmada', 'pendiente_pago')
            ORDER BY horainicio_res ASC
        ");
        $stmt->execute([$idSe, $amenidadId, $date]);
        return array_map(fn(array $r) => [
            'startTime' => substr((string)$r['horainicio_res'], 0, 5),
            'endTime'   => substr((string)$r['horafin_res'], 0, 5),
            'status'    => $r['estado_res'],
        ], $stmt->fetchAll());
    }

    public function findById(int $idRes): ?array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);
        $stmt = $this->pdo->prepare("
            SELECT r.*, a.nombre_rec, u.nombre_u, u.apaterno_u, u.amaterno_u, u.calle_u, u.numero_u, c.estado_cuo
            FROM appreservas r
            INNER JOIN apprecursos a ON a.id_rec = r.id_rec
            INNER JOIN usuarios u ON u.id_u = r.id_u
            LEFT JOIN appcuotas c ON c.id_cuo = r.id_cuo
            WHERE r.id_res = ? LIMIT 1
        ");
        $stmt->execute([$idRes]);
        $row = $stmt->fetch();
        return $row ? $this->formatRow($row) : null;
    }

    /**
     * Crea una reserva validando disponibilidad anti-traslape (FOR UPDATE) y generando cuota si tiene costo.
     */
    public function createReservation(int $idSe, int $residentId, array $data): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);

        $amenidadId = (int)($data['amenidadId'] ?? 0);
        $date = trim((string)($data['date'] ?? ''));
        $start = trim((string)($data['startTime'] ?? ''));
        $end = trim((string)($data['endTime'] ?? ''));
        $guests = max(1, (int)($data['guests'] ?? 1));
        $notes = substr(trim((string)($data['notes'] ?? '')), 0, 300);

        if ($amenidadId <= 0) {
            throw new InvalidArgumentException('Selecciona una amenidad válida.');
        }
        $dt = DateTime::createFromFormat('Y-m-d', $date);
        if (!$dt || $dt->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('Fecha inválida (formato AAAA-MM-DD).');
        }
        if ($date < date('Y-m-d')) {
            throw new InvalidArgumentException('No puedes reservar una fecha en el pasado.');
        }
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $start) || !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $end)) {
            throw new InvalidArgumentException('Horario inválido (formato HH:MM).');
        }
        $startTime = strlen($start) === 5 ? $start . ':00' : $start;
        $endTime = strlen($end) === 5 ? $end . ':00' : $end;
        if ($endTime <= $startTime) {
            throw new InvalidArgumentException('La hora de término debe ser posterior a la hora de inicio.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmtAm = $this->pdo->prepare("SELECT * FROM apprecursos WHERE id_rec = ? AND id_se = ? AND activo_rec = 'y' LIMIT 1 FOR UPDATE");
            $stmtAm->execute([$amenidadId, $idSe]);
            $am = $stmtAm->fetch();
            if (!$am) {
                $this->pdo->rollBack();
                throw new RuntimeException('La amenidad seleccionada no existe en este fraccionamiento.', 404);
            }
            if (strtolower((string)$am['estado_rec']) !== 'disponible') {
                $this->pdo->rollBack();
                throw new InvalidArgumentException("La amenidad \"{$am['nombre_rec']}\" no se encuentra disponible actualmente ({$am['estado_rec']}).");
            }
            $maxCap = (int)($am['capacidad_rec'] ?? 0);
            if ($maxCap > 0 && $guests > $maxCap) {
                $this->pdo->rollBack();
                throw new InvalidArgumentException("El aforo máximo para \"{$am['nombre_rec']}\" es de {$maxCap} personas.");
            }

            // Validación estricta anti-traslape en el mismo día y amenidad
            $stmtOv = $this->pdo->prepare("
                SELECT horainicio_res, horafin_res
                FROM appreservas
                WHERE id_rec = ? AND fecha_res = ? AND estado_res IN ('confirmada', 'pendiente_pago')
                  AND horainicio_res < ? AND horafin_res > ?
                LIMIT 1 FOR UPDATE
            ");
            $stmtOv->execute([$amenidadId, $date, $endTime, $startTime]);
            $conflict = $stmtOv->fetch();
            if ($conflict) {
                $this->pdo->rollBack();
                $cStart = substr((string)$conflict['horainicio_res'], 0, 5);
                $cEnd = substr((string)$conflict['horafin_res'], 0, 5);
                throw new RuntimeException("Ya existe una reservación en ese horario ({$cStart} - {$cEnd}). Elige otro bloque disponible.", 409);
            }

            $cost = max(0.0, (float)($am['costo_rec'] ?? 0.0));
            $cuotaId = null;
            $status = 'confirmada';

            if ($cost > 0) {
                $concept = "Renta Amenidad: {$am['nombre_rec']} ({$date} " . substr($startTime, 0, 5) . "-" . substr($endTime, 0, 5) . ")";
                $dueDate = $date;
                $stmtCuo = $this->pdo->prepare("
                    INSERT INTO appcuotas (id_se, id_u, concepto_cuo, tipo_cuo, monto_cuo, fechavencimiento_cuo, estado_cuo, fechageneracion_cuo)
                    VALUES (?, ?, ?, 'amenidad', ?, ?, 'pendiente', NOW())
                ");
                $stmtCuo->execute([$idSe, $residentId, substr($concept, 0, 180), $cost, $dueDate]);
                $cuotaId = (int)$this->pdo->lastInsertId();
                $status = 'pendiente_pago';
            }

            $stmtIns = $this->pdo->prepare("
                INSERT INTO appreservas (
                    id_se, id_rec, id_u, fecha_res, horainicio_res, horafin_res,
                    invitados_res, notas_res, costo_res, id_cuo, estado_res, fechaalta_res
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmtIns->execute([$idSe, $amenidadId, $residentId, $date, $startTime, $endTime, $guests, $notes, $cost, $cuotaId, $status]);
            $newId = (int)$this->pdo->lastInsertId();

            $this->pdo->commit();
            return $this->findById($newId);
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function updateStatus(int $idRes, string $status): array {
        $this->requireConnection();
        self::ensureSchema($this->pdo);
        $allowed = ['confirmada', 'pendiente_pago', 'cancelada', 'completada'];
        if (!in_array($status, $allowed, true)) {
            throw new InvalidArgumentException('Estatus de reservación inválido.');
        }

        $res = $this->findById($idRes);
        if (!$res) {
            throw new RuntimeException('Reservación no encontrada.', 404);
        }

        $this->pdo->prepare("UPDATE appreservas SET estado_res = ? WHERE id_res = ?")->execute([$status, $idRes]);

        // Si se cancela y tenía cuota pendiente no pagada, cancelar la cuota asociada automáticamente
        if ($status === 'cancelada' && !empty($res['cuotaId'])) {
            $this->pdo->prepare("UPDATE appcuotas SET estado_cuo = 'cancelada' WHERE id_cuo = ? AND estado_cuo = 'pendiente'")
                ->execute([(int)$res['cuotaId']]);
        }

        return $this->findById($idRes);
    }
}
