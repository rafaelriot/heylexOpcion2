<?php
// backend/models/VisitModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';

class VisitModel extends BaseModel {
    /**
     * Obtiene visitas programadas creadas por residentes
     */
    public function getScheduledVisits(int $limit, int $id_se, ?int $id_u = null): array {
        $sql = "SELECT * FROM appvisitasprogramadas WHERE id_se = :id_se";
        if ($id_u !== null) {
            $sql .= " AND id_u = :id_u";
        }
        $sql .= " ORDER BY id_vp DESC LIMIT :lim";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':id_se', $id_se, PDO::PARAM_INT);
        if ($id_u !== null) {
            $stmt->bindValue(':id_u', $id_u, PDO::PARAM_INT);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        return array_map(function(array $row) {
            $visitType = strtolower((string)($row['tipovisita_vp'] ?? 'unica'));
            $entryType = strtolower((string)($row['tipocruce_vp'] ?? 'vehicular')) === 'peatonal' ? 'PEATONAL' : 'VEHICULAR';
            $validFrom = "{$row['fechainicial_vp']} {$row['horainicial_vp']}";
            $validUntil = "{$row['fechafinal_vp']} {$row['horafinal_vp']}";
            $hoursDiff = (strtotime($validUntil) - strtotime($validFrom)) / 3600;
            $accessType = $visitType === 'unica' ? 'SINGLE_USE' : ($hoursDiff >= 36 ? 'WEEKEND' : 'TEMPORARY_DAY');
            $rawStatus = strtolower((string)($row['estado_vp'] ?? 'activo'));
            $statusUpper = $rawStatus === 'activo' ? 'ACTIVE' : strtoupper($rawStatus);

            return [
                'id' => (int)$row['id_vp'],
                'qrCode' => $row['tokenqr_vp'],
                'visitorName' => $row['nombre_vp'],
                'visitorPhone' => $row['telefono_vp'],
                'visitType' => $visitType,
                'accessType' => $accessType,
                'entryType' => $entryType,
                'validFrom' => $validFrom,
                'validTo' => $validUntil,
                'validUntil' => $validUntil,
                'vehiclePlate' => $row['observacionguardia_vp'],
                'visitorMessage' => $row['observacionvisitante_vp'],
                'notes' => $row['asunto_vp'],
                'reason' => $row['asunto_vp'],
                'status' => $statusUpper
            ];
        }, $rows);
    }

    /**
     * Obtiene todas las visitas vinculadas con el anfitrión/residente
     */
    public function getAllVisits(int $limit, int $id_se): array {
        $sql = "
            SELECT 
                vp.*,
                u.nombre_u,
                u.apaterno_u,
                u.amaterno_u,
                u.calle_u,
                u.numero_u
            FROM appvisitasprogramadas vp
            LEFT JOIN usuarios u ON vp.id_u = u.id_u
            WHERE vp.id_se = :id_se
            ORDER BY vp.id_vp DESC
            LIMIT :lim
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':id_se', $id_se, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        return array_map(function(array $r) {
            $hostName = trim("{$r['nombre_u']} {$r['apaterno_u']} {$r['amaterno_u']}") ?: 'Residente';
            $hostUnit = trim("{$r['calle_u']} {$r['numero_u']}") ?: 'Sin Asignar';
            return [
                'id' => (int)$r['id_vp'],
                'visitorName' => $r['nombre_vp'],
                'visitorPhone' => $r['telefono_vp'],
                'hostName' => $hostName,
                'hostUnit' => $hostUnit,
                'visitType' => $r['tipovisita_vp'],
                'validFrom' => "{$r['fechainicial_vp']} {$r['horainicial_vp']}",
                'validUntil' => "{$r['fechafinal_vp']} {$r['horafinal_vp']}",
                'vehiclePlate' => $r['observacionguardia_vp'],
                'qrCode' => $r['tokenqr_vp'],
                'reason' => $r['asunto_vp'],
                'status' => $r['estado_vp']
            ];
        }, $rows);
    }

    /**
     * Crea una nueva visita programada (invitado o paquetería) y devuelve el objeto completo para el portal
     */
    public function createVisit(array $data): array {
        $this->requireConnection();
        $id_se = (int)($data['communityId'] ?? 0);
        $id_u = (int)($data['residentId'] ?? 0);
        if ($id_se <= 0 || $id_u <= 0) {
            throw new InvalidArgumentException('Comunidad o residente inválidos para la invitación.');
        }

        $visitorName = trim((string)($data['visitorName'] ?? ''));
        if ($visitorName === '') {
            throw new InvalidArgumentException('El nombre del visitante o empresa de paquetería es obligatorio.');
        }

        $accessType = strtoupper(trim((string)($data['accessType'] ?? '')));
        $rawVisitType = strtolower(trim((string)($data['visitType'] ?? '')));
        if ($rawVisitType === 'periodo' || in_array($accessType, ['TEMPORARY_DAY', 'WEEKEND'], true)) {
            $visitType = 'periodo';
        } else {
            $visitType = 'unica';
        }
        if ($accessType === '') {
            $accessType = $visitType === 'periodo' ? 'TEMPORARY_DAY' : 'SINGLE_USE';
        }

        $entryRaw = strtolower(trim((string)($data['entryType'] ?? 'vehicular')));
        $entryTypeDb = ($entryRaw === 'peatonal') ? 'peatonal' : 'vehicular';
        $entryTypeUi = strtoupper($entryTypeDb);

        $nowTs = time();
        $defaultHours = ($accessType === 'WEEKEND') ? 48 : 24;
        $endTs = $nowTs + ($defaultHours * 3600);

        $validFromDate = trim((string)($data['validFromDate'] ?? '')) ?: date('Y-m-d', $nowTs);
        $validFromTime = trim((string)($data['validFromTime'] ?? '')) ?: date('H:i:s', $nowTs);
        $validUntilDate = trim((string)($data['validUntilDate'] ?? '')) ?: date('Y-m-d', $endTs);
        $validUntilTime = trim((string)($data['validUntilTime'] ?? '')) ?: date('H:i:s', $endTs);

        $reason = trim((string)($data['notes'] ?? $data['reason'] ?? '')) ?: 'Visita Residencial';
        $vehiclePlate = strtoupper(trim((string)($data['vehiclePlate'] ?? '')));
        $visitorPhone = trim((string)($data['visitorPhone'] ?? ''));
        $visitorMessage = trim((string)($data['visitorMessage'] ?? ''));
        $tokenQR = 'HLX-VISIT-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));

        $stmt = $this->pdo->prepare("
            INSERT INTO appvisitasprogramadas (
                id_se, id_u, origen_vp, nombre_vp, asunto_vp, telefono_vp,
                tipovisita_vp, tipocruce_vp, fechainicial_vp, horainicial_vp, fechafinal_vp, horafinal_vp,
                tokenqr_vp, qractivo_vp, observacionguardia_vp, observacionvisitante_vp, estado_vp
            ) VALUES (
                ?, ?, 'web', ?, ?, ?,
                ?, ?, ?, ?, ?, ?,
                ?, 'y', ?, ?, 'activo'
            )
        ");
        $stmt->execute([
            $id_se,
            $id_u,
            $visitorName,
            $reason,
            $visitorPhone,
            $visitType,
            $entryTypeDb,
            $validFromDate,
            $validFromTime,
            $validUntilDate,
            $validUntilTime,
            $tokenQR,
            $vehiclePlate,
            $visitorMessage
        ]);

        $newId = (int)$this->pdo->lastInsertId();
        $validFromFull = "{$validFromDate} {$validFromTime}";
        $validUntilFull = "{$validUntilDate} {$validUntilTime}";

        return [
            'id' => $newId,
            'qrCode' => $tokenQR,
            'invitation' => [
                'id' => $newId,
                'visitorName' => $visitorName,
                'visitorPhone' => $visitorPhone,
                'vehiclePlate' => $vehiclePlate,
                'entryType' => $entryTypeUi,
                'accessType' => $accessType,
                'visitType' => $visitType,
                'validFrom' => $validFromFull,
                'validTo' => $validUntilFull,
                'validUntil' => $validUntilFull,
                'notes' => $reason,
                'reason' => $reason,
                'status' => 'ACTIVE',
                'qrCode' => $tokenQR,
                'createdAt' => date('c')
            ]
        ];
    }

    /**
     * Cancela una visita programada (estado_vp = 'cancelado') validando pertenencia
     */
    public function cancelVisit(int $visitId, int $userId, bool $isAdmin, int $idSe): bool {
        $this->requireConnection();
        if ($visitId <= 0) {
            return false;
        }
        if ($isAdmin) {
            $stmt = $this->pdo->prepare("UPDATE appvisitasprogramadas SET estado_vp = 'cancelado', qractivo_vp = 'n' WHERE id_vp = ? AND id_se = ?");
            $stmt->execute([$visitId, $idSe]);
        } else {
            $stmt = $this->pdo->prepare("UPDATE appvisitasprogramadas SET estado_vp = 'cancelado', qractivo_vp = 'n' WHERE id_vp = ? AND id_u = ?");
            $stmt->execute([$visitId, $userId]);
        }
        return $stmt->rowCount() > 0;
    }
}

