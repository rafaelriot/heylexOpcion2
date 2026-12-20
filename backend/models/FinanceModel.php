<?php
// backend/models/FinanceModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';

class FinanceModel extends BaseModel {
    /**
     * Transiciona automáticamente cuotas 'pendiente' cuya fecha límite ya venció (< CURDATE())
     * a estado 'vencida' y suspende el acceso QR de los residentes afectados (RN-07).
     */
    public static function syncOverdueCuotas(PDO $pdo, ?int $idSe = null, ?int $userId = null): int {
        if ($pdo->inTransaction()) {
            return 0;
        }
        try {
            $where = "estado_cuo = 'pendiente' AND fechavencimiento_cuo < CURDATE()";
            $params = [];
            if ($idSe !== null && $idSe > 0) {
                $where .= " AND id_se = ?";
                $params[] = $idSe;
            }
            if ($userId !== null && $userId > 0) {
                $where .= " AND id_u = ?";
                $params[] = $userId;
            }

            $stmtFind = $pdo->prepare("SELECT DISTINCT id_u FROM appcuotas WHERE {$where}");
            $stmtFind->execute($params);
            $affectedUsers = array_map('intval', $stmtFind->fetchAll(PDO::FETCH_COLUMN));
            if (!$affectedUsers) {
                return 0;
            }

            $stmtUpd = $pdo->prepare("UPDATE appcuotas SET estado_cuo = 'vencida' WHERE {$where}");
            $stmtUpd->execute($params);
            $updated = $stmtUpd->rowCount();

            if ($updated > 0) {
                $placeholders = implode(',', array_fill(0, count($affectedUsers), '?'));
                $stmtSusp = $pdo->prepare("UPDATE usuarios SET id_eu = 3, qractivo_u = 'n' WHERE id_ro = 5 AND id_u IN ({$placeholders})");
                $stmtSusp->execute($affectedUsers);
            }

            return $updated;
        } catch (Throwable $e) {
            error_log('[HEYLEX FinanceModel::syncOverdueCuotas] ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Obtiene cuotas filtradas por comunidad, residente y estatus
     */
    public function getCuotas(int $id_se = 2, ?int $id_u = null, string $status = ''): array {
        $this->requireConnection();
        self::syncOverdueCuotas($this->pdo, $id_se, $id_u);
        $sql = "
            SELECT 
                c.*,
                u.nombre_u,
                u.apaterno_u,
                u.amaterno_u,
                u.calle_u,
                u.numero_u,
                u.numerointerior_u,
                u.id_eu,
                u.qractivo_u,
                (SELECT COUNT(*) FROM appcuotas c2 WHERE c2.id_u = c.id_u AND c2.estado_cuo = 'vencida') AS resident_overdue_count,
                (SELECT COALESCE(SUM(c2.monto_cuo), 0) FROM appcuotas c2 WHERE c2.id_u = c.id_u AND c2.estado_cuo = 'vencida') AS resident_overdue_amount,
                (SELECT p.id_pag FROM apppagos p WHERE p.id_cuo = c.id_cuo AND p.estado_pag = 'en_revision' ORDER BY p.id_pag DESC LIMIT 1) AS pending_proof_id,
                (SELECT p.notas_pag FROM apppagos p WHERE p.id_cuo = c.id_cuo AND p.estado_pag = 'rechazado' ORDER BY p.id_pag DESC LIMIT 1) AS last_rejected_note
            FROM appcuotas c
            INNER JOIN usuarios u ON c.id_u = u.id_u
            WHERE c.id_se = :id_se
        ";
        $params = [':id_se' => $id_se];

        if ($id_u !== null && $id_u > 0) {
            $sql .= " AND c.id_u = :id_u";
            $params[':id_u'] = $id_u;
        }

        if (!empty($status) && $status !== 'todas') {
            $sql .= " AND c.estado_cuo = :status";
            $params[':status'] = $status;
        }

        $sql .= " ORDER BY c.fechavencimiento_cuo DESC, c.id_cuo DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        return array_map(function(array $r) {
            $fullName = trim("{$r['nombre_u']} {$r['apaterno_u']} {$r['amaterno_u']}");
            $unit = trim("{$r['calle_u']} {$r['numero_u']} {$r['numerointerior_u']}") ?: 'Lote Condominal';
            return [
                'id' => (int)$r['id_cuo'],
                'communityId' => (int)$r['id_se'],
                'residentId' => (int)$r['id_u'],
                'residentName' => $fullName,
                'unit' => $unit,
                'concept' => $r['concepto_cuo'],
                'type' => $r['tipo_cuo'],
                'amount' => (float)$r['monto_cuo'],
                'dueDate' => $r['fechavencimiento_cuo'],
                'status' => $r['estado_cuo'],
                'createdAt' => $r['fechageneracion_cuo'],
                'residentAccessStatus' => ((int)$r['id_eu'] === 1 && $r['qractivo_u'] === 'y') ? 'ACTIVO' : 'SUSPENDIDO',
                'residentOverdueCount' => (int)($r['resident_overdue_count'] ?? 0),
                'residentOverdueAmount' => (float)($r['resident_overdue_amount'] ?? 0),
                'pendingProofId' => !empty($r['pending_proof_id']) ? (int)$r['pending_proof_id'] : null,
                'lastRejectedNote' => $r['last_rejected_note'] ?? null
            ];
        }, $rows);
    }

    /**
     * Crea una nueva cuota para un residente (o masivamente para todos los residentes activos del fraccionamiento)
     */
    public function createCuota(int $id_se, int $id_u, string $concept, string $type, float $amount, string $dueDate): int {
        $allowedTypes = ['ordinaria', 'extraordinaria', 'amenidad', 'multa'];
        if (!in_array($type, $allowedTypes, true)) {
            $type = 'ordinaria';
        }
        $status = (strtotime($dueDate . ' 23:59:59') < strtotime(date('Y-m-d 00:00:00'))) ? 'vencida' : 'pendiente';
        $stmt = $this->pdo->prepare("
            INSERT INTO appcuotas (id_se, id_u, concepto_cuo, tipo_cuo, monto_cuo, fechavencimiento_cuo, estado_cuo, fechageneracion_cuo)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$id_se, $id_u, $concept, $type, $amount, $dueDate, $status]);
        $newId = (int)$this->pdo->lastInsertId();
        if ($status === 'vencida') {
            $this->pdo->prepare("UPDATE usuarios SET id_eu = 3, qractivo_u = 'n' WHERE id_ro = 5 AND id_u = ?")->execute([$id_u]);
        }
        return $newId;
    }

    /**
     * Genera la misma cuota a todos los residentes activos del fraccionamiento (evita duplicados por mismo concepto)
     */
    public function createCuotasBulk(int $id_se, string $concept, string $type, float $amount, string $dueDate): array {
        $this->requireConnection();
        $allowedTypes = ['ordinaria', 'extraordinaria', 'amenidad', 'multa'];
        if (!in_array($type, $allowedTypes, true)) {
            $type = 'ordinaria';
        }
        $status = (strtotime($dueDate . ' 23:59:59') < strtotime(date('Y-m-d 00:00:00'))) ? 'vencida' : 'pendiente';

        $stmtRes = $this->pdo->prepare("
            SELECT DISTINCT u.id_u
            FROM usuarios u
            INNER JOIN serviciosusuarios su ON su.id_u = u.id_u
            WHERE su.id_se = ? AND u.id_ro = 5 AND u.activo_u = 'y'
        ");
        $stmtRes->execute([$id_se]);
        $residentIds = array_map('intval', $stmtRes->fetchAll(PDO::FETCH_COLUMN));
        if (!$residentIds) {
            throw new InvalidArgumentException('No hay residentes activos en este fraccionamiento para generar cuotas.');
        }

        $stmtDup = $this->pdo->prepare("
            SELECT id_cuo FROM appcuotas
            WHERE id_se = ? AND id_u = ? AND LOWER(concepto_cuo) = LOWER(?) AND estado_cuo <> 'cancelada'
            LIMIT 1
        ");
        $stmtIns = $this->pdo->prepare("
            INSERT INTO appcuotas (id_se, id_u, concepto_cuo, tipo_cuo, monto_cuo, fechavencimiento_cuo, estado_cuo, fechageneracion_cuo)
            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
        ");

        $created = 0;
        $skipped = 0;
        $this->pdo->beginTransaction();
        try {
            foreach ($residentIds as $rid) {
                $stmtDup->execute([$id_se, $rid, $concept]);
                if ($stmtDup->fetchColumn()) {
                    $skipped++;
                    continue;
                }
                $stmtIns->execute([$id_se, $rid, $concept, $type, $amount, $dueDate, $status]);
                if ($status === 'vencida') {
                    $this->pdo->prepare("UPDATE usuarios SET id_eu = 3, qractivo_u = 'n' WHERE id_ro = 5 AND id_u = ?")->execute([$rid]);
                }
                $created++;
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return ['createdCount' => $created, 'skippedCount' => $skipped, 'totalResidents' => count($residentIds)];
    }

    /**
     * Edita una cuota no pagada (ni cancelada)
     */
    public function updateCuota(int $id_cuo, string $concept, string $type, float $amount, string $dueDate): array {
        $this->requireConnection();
        $cuota = $this->getCuotaById($id_cuo);
        if (!$cuota) {
            throw new RuntimeException('La cuota especificada no existe.', 404);
        }
        if ($cuota['estado_cuo'] === 'pagada') {
            throw new RuntimeException('No se puede editar una cuota que ya fue pagada.', 409);
        }
        if ($cuota['estado_cuo'] === 'cancelada') {
            throw new RuntimeException('No se puede editar una cuota cancelada.', 409);
        }

        $allowedTypes = ['ordinaria', 'extraordinaria', 'amenidad', 'multa'];
        if (!in_array($type, $allowedTypes, true)) {
            $type = (string)$cuota['tipo_cuo'];
        }
        $newStatus = (strtotime($dueDate . ' 23:59:59') < strtotime(date('Y-m-d 00:00:00'))) ? 'vencida' : 'pendiente';

        $this->pdo->prepare("
            UPDATE appcuotas
            SET concepto_cuo = ?, tipo_cuo = ?, monto_cuo = ?, fechavencimiento_cuo = ?, estado_cuo = ?
            WHERE id_cuo = ?
        ")->execute([$concept, $type, $amount, $dueDate, $newStatus, $id_cuo]);

        $id_u = (int)$cuota['id_u'];
        $stmtOver = $this->pdo->prepare("SELECT COUNT(*) FROM appcuotas WHERE id_u = ? AND estado_cuo = 'vencida'");
        $stmtOver->execute([$id_u]);
        $overdueCount = (int)$stmtOver->fetchColumn();
        if ($overdueCount === 0) {
            $this->pdo->prepare("UPDATE usuarios SET id_eu = 1, qractivo_u = 'y' WHERE id_ro = 5 AND id_u = ?")->execute([$id_u]);
        } else {
            $this->pdo->prepare("UPDATE usuarios SET id_eu = 3, qractivo_u = 'n' WHERE id_ro = 5 AND id_u = ?")->execute([$id_u]);
        }

        return [
            'id' => $id_cuo,
            'concept' => $concept,
            'type' => $type,
            'amount' => $amount,
            'dueDate' => $dueDate,
            'status' => $newStatus
        ];
    }

    /**
     * Cancela una cuota no pagada y reactiva al residente si ya no tiene cuotas vencidas
     */
    public function cancelCuota(int $id_cuo): array {
        $this->requireConnection();
        $cuota = $this->getCuotaById($id_cuo);
        if (!$cuota) {
            throw new RuntimeException('La cuota especificada no existe.', 404);
        }
        if ($cuota['estado_cuo'] === 'pagada') {
            throw new RuntimeException('No se puede cancelar una cuota que ya fue pagada.', 409);
        }

        $this->pdo->prepare("UPDATE appcuotas SET estado_cuo = 'cancelada' WHERE id_cuo = ?")->execute([$id_cuo]);

        $id_u = (int)$cuota['id_u'];
        $stmtOver = $this->pdo->prepare("SELECT COUNT(*) FROM appcuotas WHERE id_u = ? AND estado_cuo = 'vencida'");
        $stmtOver->execute([$id_u]);
        $overdueCount = (int)$stmtOver->fetchColumn();
        $accessReactivated = false;
        if ($overdueCount === 0) {
            $this->pdo->prepare("UPDATE usuarios SET id_eu = 1, qractivo_u = 'y' WHERE id_ro = 5 AND id_u = ?")->execute([$id_u]);
            $accessReactivated = true;
        }

        return [
            'cancelledId' => $id_cuo,
            'overdueRemaining' => $overdueCount,
            'accessReactivated' => $accessReactivated
        ];
    }

    /**
     * Obtiene el listado de pagos registrados
     */
    public function getPagos(int $id_se = 2, ?int $id_u = null, int $limit = 100): array {
        $sql = "
            SELECT 
                p.*,
                c.concepto_cuo,
                c.tipo_cuo,
                u.nombre_u,
                u.apaterno_u,
                u.amaterno_u,
                u.calle_u,
                u.numero_u,
                admin.nombre_u AS admin_nombre,
                admin.apaterno_u AS admin_apaterno
            FROM apppagos p
            INNER JOIN appcuotas c ON p.id_cuo = c.id_cuo
            INNER JOIN usuarios u ON p.id_u = u.id_u
            LEFT JOIN usuarios admin ON p.id_ua = admin.id_u
            WHERE c.id_se = :id_se
        ";
        $params = [':id_se' => $id_se];

        if ($id_u !== null && $id_u > 0) {
            $sql .= " AND p.id_u = :id_u";
            $params[':id_u'] = $id_u;
        }

        $sql .= " ORDER BY p.fechapago_pag DESC, p.id_pag DESC LIMIT :lim";
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        return array_map(function(array $r) {
            $residentName = trim("{$r['nombre_u']} {$r['apaterno_u']} {$r['amaterno_u']}");
            $adminName = trim("{$r['admin_nombre']} {$r['admin_apaterno']}") ?: 'Administración Central';
            $unit = trim("{$r['calle_u']} {$r['numero_u']}") ?: 'Condominio';
            return [
                'id' => (int)$r['id_pag'],
                'cuotaId' => (int)$r['id_cuo'],
                'folio' => $r['folio_pag'],
                'residentId' => (int)$r['id_u'],
                'residentName' => $residentName,
                'unit' => $unit,
                'concept' => $r['concepto_cuo'],
                'type' => $r['tipo_cuo'],
                'amount' => (float)$r['monto_pag'],
                'paymentMethod' => $r['metodo_pag'],
                'reference' => $r['referencia_pag'],
                'receiptUrl' => $r['comprobante_url_pag'],
                'paidAt' => $r['fechapago_pag'],
                'status' => $r['estado_pag'],
                'adminName' => $adminName,
                'notes' => $r['notas_pag']
            ];
        }, $rows);
    }

    /**
     * Obtiene una cuota por su ID (o null si no existe)
     */
    public function getCuotaById(int $id_cuo): ?array {
        $stmt = $this->pdo->prepare("SELECT * FROM appcuotas WHERE id_cuo = ? LIMIT 1");
        $stmt->execute([$id_cuo]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function getPaymentById(int $id_pag): ?array {
        $this->requireConnection();
        $stmt = $this->pdo->prepare("
            SELECT p.*, c.id_se, c.concepto_cuo, c.estado_cuo, c.monto_cuo
            FROM apppagos p
            INNER JOIN appcuotas c ON p.id_cuo = c.id_cuo
            WHERE p.id_pag = ? LIMIT 1
        ");
        $stmt->execute([$id_pag]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Registra un comprobante SPEI subido por el residente en estado 'en_revision' para validación administrativa.
     */
    public function submitPaymentProof(int $id_cuo, int $actorUserId, string $reference, string $notes, string $proofRelPath): array {
        $this->requireConnection();
        $this->pdo->beginTransaction();
        try {
            $stmtCuo = $this->pdo->prepare("SELECT * FROM appcuotas WHERE id_cuo = ? LIMIT 1 FOR UPDATE");
            $stmtCuo->execute([$id_cuo]);
            $cuota = $stmtCuo->fetch();
            if (!$cuota) {
                $this->pdo->rollBack();
                throw new RuntimeException('La cuota especificada no existe.', 404);
            }
            if (!in_array(strtolower((string)$cuota['estado_cuo']), ['pendiente', 'vencida'], true)) {
                $this->pdo->rollBack();
                throw new RuntimeException('Esta cuota ya fue pagada o cancelada.', 409);
            }

            $stmtDup = $this->pdo->prepare("SELECT id_pag FROM apppagos WHERE id_cuo = ? AND estado_pag = 'en_revision' LIMIT 1");
            $stmtDup->execute([$id_cuo]);
            if ($stmtDup->fetch()) {
                $this->pdo->rollBack();
                throw new RuntimeException('Ya existe un comprobante SPEI en revisión para esta cuota. Espera la validación de la administración.', 409);
            }

            $ownerId = (int)$cuota['id_u'];
            $monto = (float)$cuota['monto_cuo'];
            $folio = 'REV-' . date('Y') . '-' . str_pad((string)random_int(100, 99999), 5, '0', STR_PAD_LEFT);
            $refClean = trim($reference) !== '' ? substr(trim($reference), 0, 100) : ('SPEI-' . strtoupper(bin2hex(random_bytes(3))));
            $notesClean = trim($notes) !== '' ? substr(trim($notes), 0, 500) : 'Comprobante SPEI enviado desde portal residente';

            $this->pdo->prepare("
                INSERT INTO apppagos (
                    id_cuo, id_u, id_ua, folio_pag, monto_pag, metodo_pag,
                    referencia_pag, comprobante_url_pag, fechapago_pag, estado_pag, notas_pag, fecharegistro_pag
                ) VALUES (?, ?, ?, ?, ?, 'transferencia', ?, ?, NOW(), 'en_revision', ?, NOW())
            ")->execute([$id_cuo, $ownerId, $actorUserId, $folio, $monto, $refClean, $proofRelPath, $notesClean]);

            $paymentId = (int)$this->pdo->lastInsertId();
            $this->pdo->commit();

            return [
                'paymentId'  => $paymentId,
                'cuotaId'    => $id_cuo,
                'folio'      => $folio,
                'amount'     => $monto,
                'reference'  => $refClean,
                'status'     => 'en_revision',
                'receiptUrl' => $proofRelPath,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Aprueba o rechaza un comprobante SPEI en estado 'en_revision' (1 clic desde Finanzas Admin).
     */
    public function reviewPaymentProof(int $paymentId, string $decision, string $notes, int $adminUserId): array {
        $this->requireConnection();
        $decision = strtolower(trim($decision));
        if (!in_array($decision, ['approve', 'reject'], true)) {
            throw new InvalidArgumentException("Decisión inválida (usa 'approve' o 'reject').");
        }

        $this->pdo->beginTransaction();
        try {
            $stmtPag = $this->pdo->prepare("SELECT * FROM apppagos WHERE id_pag = ? LIMIT 1 FOR UPDATE");
            $stmtPag->execute([$paymentId]);
            $pago = $stmtPag->fetch();
            if (!$pago) {
                $this->pdo->rollBack();
                throw new RuntimeException('Comprobante de pago no encontrado.', 404);
            }
            if (($pago['estado_pag'] ?? '') !== 'en_revision') {
                $this->pdo->rollBack();
                throw new RuntimeException('Este comprobante ya fue procesado anteriormente.', 409);
            }

            $cuotaId = (int)$pago['id_cuo'];
            $ownerId = (int)$pago['id_u'];

            if ($decision === 'reject') {
                $reason = trim($notes) !== '' ? substr(trim($notes), 0, 400) : 'Comprobante ilegible o transferencia no reflejada en cuenta.';
                $this->pdo->prepare("
                    UPDATE apppagos
                    SET estado_pag = 'rechazado', id_ua = ?, notas_pag = ?
                    WHERE id_pag = ?
                ")->execute([$adminUserId, "Rechazado: {$reason}", $paymentId]);
                $this->pdo->commit();
                return [
                    'paymentId' => $paymentId,
                    'cuotaId'   => $cuotaId,
                    'status'    => 'rechazado',
                    'reason'    => $reason,
                ];
            }

            // Aprobar: generar folio oficial REC-..., liquidar cuota y reactivar QR si ya no tiene adeudos vencidos
            $stmtCuo = $this->pdo->prepare("SELECT * FROM appcuotas WHERE id_cuo = ? LIMIT 1 FOR UPDATE");
            $stmtCuo->execute([$cuotaId]);
            $cuota = $stmtCuo->fetch();
            if (!$cuota) {
                $this->pdo->rollBack();
                throw new RuntimeException('La cuota asociada no existe.', 404);
            }

            $officialFolio = 'REC-' . date('Y') . '-' . str_pad((string)random_int(100, 99999), 5, '0', STR_PAD_LEFT);
            $noteFinal = trim($notes) !== '' ? substr(trim($notes), 0, 400) : 'Comprobante SPEI verificado y aprobado por administración';

            $this->pdo->prepare("
                UPDATE apppagos
                SET estado_pag = 'verificado', folio_pag = ?, id_ua = ?, fechapago_pag = NOW(), notas_pag = ?
                WHERE id_pag = ?
            ")->execute([$officialFolio, $adminUserId, $noteFinal, $paymentId]);

            $this->pdo->prepare("UPDATE appcuotas SET estado_cuo = 'pagada' WHERE id_cuo = ?")
                ->execute([$cuotaId]);

            $stmtOver = $this->pdo->prepare("SELECT COUNT(*) FROM appcuotas WHERE id_u = ? AND estado_cuo = 'vencida'");
            $stmtOver->execute([$ownerId]);
            $remainingOverdue = (int)$stmtOver->fetchColumn();
            $reactivated = false;
            if ($remainingOverdue === 0) {
                $this->pdo->prepare("UPDATE usuarios SET id_eu = 1, qractivo_u = 'y' WHERE id_u = ?")->execute([$ownerId]);
                $reactivated = true;
            }

            $this->pdo->commit();
            return [
                'paymentId'           => $paymentId,
                'cuotaId'             => $cuotaId,
                'folio'               => $officialFolio,
                'status'              => 'verificado',
                'residentReactivated' => $reactivated,
                'remainingOverdue'    => $remainingOverdue,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Registra un pago verificando cuota y reactivando accesos si no quedan adeudos
     */
    public function registerPayment(int $id_cuo, float $monto, string $metodo, string $referencia, string $notas, int $id_ua): array {
        // Consultar cuota
        $stmtCuo = $this->pdo->prepare("SELECT * FROM appcuotas WHERE id_cuo = ? LIMIT 1");
        $stmtCuo->execute([$id_cuo]);
        $cuota = $stmtCuo->fetch();

        if (!$cuota) {
            throw new InvalidArgumentException('La cuota especificada no existe.');
        }

        $id_u = (int)$cuota['id_u'];
        $folio = 'REC-' . date('Y') . '-' . sprintf('%05d', rand(100, 99999));

        $this->pdo->beginTransaction();
        try {
            // 1. Insertar el pago
            $stmtIns = $this->pdo->prepare("
                INSERT INTO apppagos (
                    id_cuo, id_u, id_ua, folio_pag, monto_pag, metodo_pag,
                    referencia_pag, comprobante_url_pag, fechapago_pag, estado_pag, notas_pag, fecharegistro_pag
                ) VALUES (
                    ?, ?, ?, ?, ?, ?,
                    ?, '', NOW(), 'verificado', ?, NOW()
                )
            ");
            $stmtIns->execute([$id_cuo, $id_u, $id_ua, $folio, $monto, $metodo, $referencia, $notas]);
            $id_pag = (int)$this->pdo->lastInsertId();

            // 2. Marcar cuota como pagada
            $stmtUpd = $this->pdo->prepare("UPDATE appcuotas SET estado_cuo = 'pagada' WHERE id_cuo = ?");
            $stmtUpd->execute([$id_cuo]);

            // 3. Verificar si el residente aún tiene cuotas vencidas
            $stmtCheck = $this->pdo->prepare("SELECT COUNT(*) AS total_vencidas FROM appcuotas WHERE id_u = ? AND estado_cuo = 'vencida'");
            $stmtCheck->execute([$id_u]);
            $overdueCount = (int)$stmtCheck->fetchColumn();

            $accessReactivated = false;
            // Si ya no tiene vencidas, reactivar acceso automáticamente
            if ($overdueCount === 0) {
                $stmtReactivate = $this->pdo->prepare("UPDATE usuarios SET id_eu = 1, qractivo_u = 'y' WHERE id_u = ?");
                $stmtReactivate->execute([$id_u]);
                $accessReactivated = true;
            }

            $this->pdo->commit();

            return [
                'paymentId' => $id_pag,
                'folio' => $folio,
                'cuotaId' => $id_cuo,
                'residentId' => $id_u,
                'amount' => $monto,
                'overdueRemaining' => $overdueCount,
                'accessReactivated' => $accessReactivated
            ];
        } catch (Exception $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Calcula métricas financieras consolidadas (ingresos del mes, cartera vencida, tasa cobranza)
     */
    public function getMetrics(int $id_se = 2): array {
        $this->requireConnection();
        self::syncOverdueCuotas($this->pdo, $id_se);
        // Total cobrado en el mes (solo pagos verificados)
        $stmtRec = $this->pdo->prepare("
            SELECT COALESCE(SUM(p.monto_pag), 0) AS total_mes
            FROM apppagos p
            INNER JOIN appcuotas c ON p.id_cuo = c.id_cuo
            WHERE c.id_se = ? AND p.estado_pag = 'verificado' AND MONTH(p.fechapago_pag) = MONTH(CURRENT_DATE()) AND YEAR(p.fechapago_pag) = YEAR(CURRENT_DATE())
        ");
        $stmtRec->execute([$id_se]);
        $totalMes = (float)$stmtRec->fetchColumn();

        // Comprobantes SPEI en revisión pendientes de aprobar
        $stmtRev = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM apppagos p
            INNER JOIN appcuotas c ON p.id_cuo = c.id_cuo
            WHERE c.id_se = ? AND p.estado_pag = 'en_revision'
        ");
        $stmtRev->execute([$id_se]);
        $pendingProofsCount = (int)$stmtRev->fetchColumn();

        // Cartera vencida
        $stmtVenc = $this->pdo->prepare("
            SELECT COALESCE(SUM(monto_cuo), 0) AS cartera_vencida, COUNT(*) AS count_vencidas
            FROM appcuotas
            WHERE id_se = ? AND estado_cuo = 'vencida'
        ");
        $stmtVenc->execute([$id_se]);
        $vencRow = $stmtVenc->fetch();
        $carteraVencida = (float)($vencRow['cartera_vencida'] ?? 0);
        $totalVencidas = (int)($vencRow['count_vencidas'] ?? 0);

        // Pendientes
        $stmtPend = $this->pdo->prepare("
            SELECT COALESCE(SUM(monto_cuo), 0) AS total_pendiente, COUNT(*) AS count_pendientes
            FROM appcuotas
            WHERE id_se = ? AND estado_cuo = 'pendiente'
        ");
        $stmtPend->execute([$id_se]);
        $pendRow = $stmtPend->fetch();
        $totalPendiente = (float)($pendRow['total_pendiente'] ?? 0);
        $countPendientes = (int)($pendRow['count_pendientes'] ?? 0);

        // Tasa de cobranza
        $totalEmitido = $totalMes + $carteraVencida + $totalPendiente;
        $tasaCobranza = $totalEmitido > 0 ? round(($totalMes / $totalEmitido) * 100, 1) : 100.0;

        return [
            'totalCollectedMonth' => $totalMes,
            'overdueDebt' => $carteraVencida,
            'overdueCount' => $totalVencidas,
            'pendingAmount' => $totalPendiente,
            'pendingCount' => $countPendientes,
            'pendingProofsCount' => $pendingProofsCount,
            'collectionRate' => $tasaCobranza
        ];
    }
}

