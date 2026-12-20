<?php
// backend/models/GuardModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';
require_once __DIR__ . '/../services/NotificationService.php';
require_once __DIR__ . '/LicenseModel.php';
require_once __DIR__ . '/FinanceModel.php';
require_once __DIR__ . '/VehicleModel.php';

class GuardModel extends BaseModel {

    /**
     * Valida un pase QR en tiempo real para caseta (Residente o Visitante)
     */
    public function verifyPass(string $payload, int $id_se): array {
        $this->requireConnection();
        $payload = trim($payload);

        // Extraer parámetro ?token=... o ?qr=... si el payload es una URL de validación
        if (str_contains($payload, 'token=') || str_contains($payload, 'qr=')) {
            $parsedUrl = parse_url($payload);
            if (!empty($parsedUrl['query'])) {
                parse_str($parsedUrl['query'], $qs);
                if (!empty($qs['token'])) {
                    $payload = trim((string)$qs['token']);
                } elseif (!empty($qs['qr'])) {
                    $payload = trim((string)$qs['qr']);
                }
            }
        }

        // 1. Evaluar si es pase de Residente (HLX-RES|...) o token en usuarios
        if (str_starts_with($payload, 'HLX-RES|') || str_starts_with($payload, 'HLX-RES-')) {
            return $this->verifyResidentPass($payload, $id_se);
        }

        // 2. Evaluar si es pase de Visitante (HLX-VISIT-...)
        if (str_starts_with($payload, 'HLX-VISIT-') || str_starts_with($payload, 'HLX-VISIT|')) {
            return $this->verifyVisitorPass($payload, $id_se);
        }

        // 3. Búsqueda por tokenqr_u directo en usuarios
        $stmtUser = $this->pdo->prepare("SELECT * FROM usuarios WHERE tokenqr_u = ? LIMIT 1");
        $stmtUser->execute([$payload]);
        $user = $stmtUser->fetch();
        if ($user) {
            return $this->evaluateResidentAccess($user, $id_se);
        }

        // 4. Búsqueda por token en appvisitasprogramadas
        $visit = $this->findVisitByToken($payload, $payload);
        if ($visit) {
            return $this->evaluateVisitorAccess($visit, $id_se);
        }

        // 5. Búsqueda directa por placa de vehículo registrada en appvehiculos (dentro del fraccionamiento)
        $normPlate = str_replace('-', '', VehicleModel::normalizePlate($payload));
        if (strlen($normPlate) >= 4 && $id_se > 0) {
            VehicleModel::ensureSchema($this->pdo);
            $stmtVeh = $this->pdo->prepare("
                SELECT u.*, v.placas_veh
                FROM appvehiculos v
                INNER JOIN usuarios u ON u.id_u = v.id_u
                WHERE v.id_se = ? AND v.activo_veh = 'y' AND u.activo_u = 'y'
                  AND UPPER(REPLACE(v.placas_veh, '-', '')) = ?
                LIMIT 1
            ");
            $stmtVeh->execute([$id_se, $normPlate]);
            $vehUser = $stmtVeh->fetch();
            if ($vehUser) {
                $res = $this->evaluateResidentAccess($vehUser, $id_se);
                $res['matchedPlate'] = $vehUser['placas_veh'];
                return $res;
            }
        }

        return [
            'ok' => true,
            'type' => 'DESCONOCIDO',
            'permitted' => false,
            'reason' => 'Código QR no reconocido en el sistema.',
            'payload' => $payload
        ];
    }

    /**
     * Evalúa credencial QR de un residente (valida vigencia 180s + tolerancia ±15s en QR dinámicos)
     */
    private function verifyResidentPass(string $payload, int $id_se): array {
        $parts = explode('|', $payload);
        $residentId = isset($parts[1]) ? (int)$parts[1] : 0;
        $tokenPart = isset($parts[2]) ? trim($parts[2]) : '';
        $expiresPart = isset($parts[3]) ? trim($parts[3]) : '';

        if ($expiresPart !== '' && ctype_digit($expiresPart)) {
            if ((int)$expiresPart < (time() - 15)) {
                return [
                    'ok' => true,
                    'type' => 'RESIDENTE',
                    'permitted' => false,
                    'reason' => 'Código QR dinámico expirado (vigencia 180s). Solicita al residente actualizar su pase.',
                    'payload' => $payload
                ];
            }
        }

        if ($residentId > 0) {
            $stmt = $this->pdo->prepare("SELECT * FROM usuarios WHERE id_u = ? AND activo_u = 'y' LIMIT 1");
            $stmt->execute([$residentId]);
            $user = $stmt->fetch();
            if ($user) {
                $expectedToken = !empty($user['tokenqr_u'])
                    ? (string)$user['tokenqr_u']
                    : ('HLX-RES-' . str_pad((string)$residentId, 5, '0', STR_PAD_LEFT));
                if ($tokenPart !== '' && $tokenPart !== $expectedToken) {
                    return [
                        'ok' => true,
                        'type' => 'RESIDENTE',
                        'permitted' => false,
                        'reason' => 'Token de credencial de residente inválido.',
                        'payload' => $payload
                    ];
                }
                return $this->evaluateResidentAccess($user, $id_se);
            }
        }

        // Si no vino por ID directo, buscar por coincidencia en tokenqr_u
        $stmtToken = $this->pdo->prepare("SELECT * FROM usuarios WHERE activo_u = 'y' AND (tokenqr_u = ? OR ? LIKE CONCAT('%', tokenqr_u, '%')) LIMIT 1");
        $stmtToken->execute([$payload, $payload]);
        $user = $stmtToken->fetch();
        if ($user) {
            return $this->evaluateResidentAccess($user, $id_se);
        }

        return [
            'ok' => true,
            'type' => 'RESIDENTE',
            'permitted' => false,
            'reason' => 'Credencial de residente no encontrada.',
            'payload' => $payload
        ];
    }

    /**
     * Valida pertenencia al fraccionamiento, licencia SaaS activa y estatus de cuotas del residente
     */
    private function evaluateResidentAccess(array $user, int $id_se): array {
        $id_u = (int)$user['id_u'];
        $roleId = (int)($user['id_ro'] ?? 5);
        $fullName = trim("{$user['nombre_u']} {$user['apaterno_u']} {$user['amaterno_u']}");
        $unit = trim("{$user['calle_u']} {$user['numero_u']}") ?: 'General';
        $zone = $user['colonia_u'] ?: 'Residencial';

        if (($user['activo_u'] ?? 'y') !== 'y') {
            return [
                'ok' => true,
                'type' => 'RESIDENTE',
                'permitted' => false,
                'residentId' => $id_u,
                'name' => $fullName,
                'unit' => $unit,
                'zone' => $zone,
                'reason' => 'Cuenta de residente dada de baja o inactiva.'
            ];
        }

        // 0. Validar aislamiento estricto por fraccionamiento (RN-08) y licencia SaaS activa (RN-05)
        $effectiveSe = $id_se;
        if ($roleId !== 6) {
            if ($id_se > 0) {
                $stmtBelongs = $this->pdo->prepare("SELECT 1 FROM serviciosusuarios WHERE id_u = ? AND id_se = ? LIMIT 1");
                $stmtBelongs->execute([$id_u, $id_se]);
                if (!$stmtBelongs->fetchColumn()) {
                    return [
                        'ok' => true,
                        'type' => 'RESIDENTE',
                        'permitted' => false,
                        'residentId' => $id_u,
                        'name' => $fullName,
                        'unit' => $unit,
                        'zone' => $zone,
                        'reason' => 'Acceso Denegado: El residente no pertenece a este fraccionamiento.'
                    ];
                }
            } else {
                $stmtSe = $this->pdo->prepare("SELECT id_se FROM serviciosusuarios WHERE id_u = ? LIMIT 1");
                $stmtSe->execute([$id_u]);
                $effectiveSe = (int)($stmtSe->fetchColumn() ?: 0);
            }

            if ($effectiveSe > 0) {
                $licStatus = (new LicenseModel())->getCommunityLicenseStatus($effectiveSe);
                if (!$licStatus['isActive']) {
                    return [
                        'ok' => true,
                        'type' => 'RESIDENTE',
                        'permitted' => false,
                        'residentId' => $id_u,
                        'name' => $fullName,
                        'unit' => $unit,
                        'zone' => $zone,
                        'reason' => 'Acceso Denegado: La licencia SaaS del fraccionamiento se encuentra inactiva o expirada.'
                    ];
                }
            }
        }

        // 1. Transición automática de cuotas vencidas (RN-07) y verificación de mora
        FinanceModel::syncOverdueCuotas($this->pdo, $effectiveSe > 0 ? $effectiveSe : null, $id_u);
        $stmtCuotas = $this->pdo->prepare("SELECT COUNT(*) AS total_vencidas, SUM(monto_cuo) AS deuda_total FROM appcuotas WHERE id_u = ? AND estado_cuo = 'vencida'");
        $stmtCuotas->execute([$id_u]);
        $cuotas = $stmtCuotas->fetch();
        $totalVencidas = (int)($cuotas['total_vencidas'] ?? 0);
        $deudaTotal = (float)($cuotas['deuda_total'] ?? 0.00);

        // 2. Verificar estatus de usuario y QR + cargar vehículos autorizados en padrón
        $isUserSuspended = ((int)$user['id_eu'] === 3 || $user['qractivo_u'] === 'n' || $totalVencidas > 0);
        $vehicles = VehicleModel::getByUser($this->pdo, $id_u);

        if ($isUserSuspended) {
            return [
                'ok' => true,
                'type' => 'RESIDENTE',
                'permitted' => false,
                'residentId' => $id_u,
                'name' => $fullName,
                'unit' => $unit,
                'zone' => $zone,
                'phone' => $user['telefonomovil_u'] ?: $user['telefonocasa_u'],
                'vehicles' => $vehicles,
                'reason' => $totalVencidas > 0 
                    ? "Acceso Suspendido: Cuenta con {$totalVencidas} cuota(s) vencida(s) [\${$deudaTotal} MXN]." 
                    : "Acceso Suspendido por Administración.",
                'debtAmount' => $deudaTotal,
                'overdueCount' => $totalVencidas
            ];
        }

        return [
            'ok' => true,
            'type' => 'RESIDENTE',
            'permitted' => true,
            'residentId' => $id_u,
            'name' => $fullName,
            'unit' => $unit,
            'zone' => $zone,
            'phone' => $user['telefonomovil_u'] ?: $user['telefonocasa_u'],
            'vehicles' => $vehicles,
            'reason' => 'Residente Al Corriente. Acceso Autorizado.',
            'debtAmount' => 0.00,
            'overdueCount' => 0
        ];
    }

    /**
     * Evalúa pase de visita
     */
    private function verifyVisitorPass(string $payload, int $id_se): array {
        // Extraer código después de HLX-VISIT-
        $cleanCode = trim(str_replace('HLX-VISIT-', '', $payload));

        $visit = $this->findVisitByToken($payload, $cleanCode);

        if (!$visit) {
            return [
                'ok' => true,
                'type' => 'VISITANTE',
                'permitted' => false,
                'reason' => 'El pase de visitante no existe o fue revocado.',
                'payload' => $payload
            ];
        }

        return $this->evaluateVisitorAccess($visit, $id_se);
    }

    /**
     * Busca una visita programada (creada por el residente) por su token QR,
     * con los datos del residente anfitrión y la vigencia como fecha-hora completa.
     */
    private function findVisitByToken(string $token, string $code): ?array {
        $stmt = $this->pdo->prepare("
            SELECT 
                vp.*,
                CONCAT(vp.fechainicial_vp, ' ', vp.horainicial_vp) AS valid_from,
                CONCAT(vp.fechafinal_vp, ' ', vp.horafinal_vp) AS valid_to,
                u.nombre_u, u.apaterno_u, u.amaterno_u, u.calle_u, u.numero_u, u.colonia_u, u.id_eu, u.qractivo_u
            FROM appvisitasprogramadas vp
            LEFT JOIN usuarios u ON vp.id_u = u.id_u
            WHERE vp.tokenqr_vp = ? OR vp.tokenqr_vp = ?
            LIMIT 1
        ");
        $stmt->execute([$token, $code]);
        $visit = $stmt->fetch();
        return $visit ?: null;
    }

    /**
     * Valida estatus, vigencia y anfitrión de la visita
     */
    private function evaluateVisitorAccess(array $visit, int $id_se): array {
        $visitId = (int)$visit['id_vp'];
        $hostName = trim("{$visit['nombre_u']} {$visit['apaterno_u']} {$visit['amaterno_u']}") ?: 'Residente';
        $hostUnit = trim("{$visit['calle_u']} {$visit['numero_u']}") ?: 'General';
        $hostZone = $visit['colonia_u'] ?: 'Privada';
        $visitorName = $visit['nombre_vp'] ?: 'Visitante';
        $plate = $visit['observacionguardia_vp'] ?: '';
        $estatus = strtolower(trim((string)$visit['estado_vp']));

        $now = date('Y-m-d H:i:s');
        $validFrom = $visit['valid_from'];
        $validTo = $visit['valid_to'];
        $visitSe = (int)($visit['id_se'] ?? 0);

        // 0. Validar aislamiento estricto de fraccionamiento (RN-08) y licencia SaaS activa (RN-05)
        if ($id_se > 0 && $visitSe > 0 && $visitSe !== $id_se) {
            return [
                'ok' => true,
                'type' => 'VISITANTE',
                'permitted' => false,
                'visitId' => $visitId,
                'visitorName' => $visitorName,
                'vehiclePlate' => $plate,
                'hostName' => $hostName,
                'hostUnit' => $hostUnit,
                'reason' => 'Acceso Denegado: Este pase de visitante pertenece a otro fraccionamiento.'
            ];
        }
        if ($visitSe > 0) {
            $licStatus = (new LicenseModel())->getCommunityLicenseStatus($visitSe);
            if (!$licStatus['isActive']) {
                return [
                    'ok' => true,
                    'type' => 'VISITANTE',
                    'permitted' => false,
                    'visitId' => $visitId,
                    'visitorName' => $visitorName,
                    'vehiclePlate' => $plate,
                    'hostName' => $hostName,
                    'hostUnit' => $hostUnit,
                    'reason' => 'Acceso Denegado: La licencia SaaS del fraccionamiento se encuentra inactiva o expirada.'
                ];
            }
        }

        // 1. Transición automática de cuotas vencidas y validación de anfitrión en mora (RN-07)
        $hostId = (int)$visit['id_u'];
        if ($hostId > 0) {
            FinanceModel::syncOverdueCuotas($this->pdo, $visitSe > 0 ? $visitSe : null, $hostId);
        }
        $stmtCuotas = $this->pdo->prepare("SELECT COUNT(*) FROM appcuotas WHERE id_u = ? AND estado_cuo = 'vencida'");
        $stmtCuotas->execute([$hostId]);
        $hostOverdue = (int)$stmtCuotas->fetchColumn();

        if ($hostOverdue > 0 || (int)$visit['id_eu'] === 3 || ($visit['qractivo_u'] ?? 'y') === 'n') {
            return [
                'ok' => true,
                'type' => 'VISITANTE',
                'permitted' => false,
                'visitId' => $visitId,
                'visitorName' => $visitorName,
                'vehiclePlate' => $plate,
                'hostName' => $hostName,
                'hostUnit' => $hostUnit,
                'reason' => "Acceso Denegado: El residente anfitrión ({$hostName}, {$hostUnit}) tiene cuotas vencidas o acceso suspendido."
            ];
        }

        // 2. Validar estatus
        if ($estatus === 'usado' || $estatus === 'usada') {
            return [
                'ok' => true,
                'type' => 'VISITANTE',
                'permitted' => false,
                'visitId' => $visitId,
                'visitorName' => $visitorName,
                'vehiclePlate' => $plate,
                'hostName' => $hostName,
                'hostUnit' => $hostUnit,
                'reason' => 'Pase de un solo uso ya utilizado anteriormente.'
            ];
        }

        if ($estatus === 'cancelado' || $estatus === 'cancelada') {
            return [
                'ok' => true,
                'type' => 'VISITANTE',
                'permitted' => false,
                'visitId' => $visitId,
                'visitorName' => $visitorName,
                'vehiclePlate' => $plate,
                'hostName' => $hostName,
                'hostUnit' => $hostUnit,
                'reason' => 'Pase cancelado por el residente anfitrión.'
            ];
        }

        // 3. Validar vigencia temporal completa [valid_from, valid_to]
        if ($validFrom && $now < $validFrom) {
            return [
                'ok' => true,
                'type' => 'VISITANTE',
                'permitted' => false,
                'visitId' => $visitId,
                'visitorName' => $visitorName,
                'vehiclePlate' => $plate,
                'hostName' => $hostName,
                'hostUnit' => $hostUnit,
                'reason' => "Pase Aún No Vigente: Inicia el " . date('d/m/Y H:i', strtotime($validFrom))
            ];
        }

        if ($validTo && $now > $validTo) {
            return [
                'ok' => true,
                'type' => 'VISITANTE',
                'permitted' => false,
                'visitId' => $visitId,
                'visitorName' => $visitorName,
                'vehiclePlate' => $plate,
                'hostName' => $hostName,
                'hostUnit' => $hostUnit,
                'reason' => "Pase Expirado: Venció el " . date('d/m/Y H:i', strtotime($validTo))
            ];
        }

        return [
            'ok' => true,
            'type' => 'VISITANTE',
            'permitted' => true,
            'visitId' => $visitId,
            'visitorName' => $visitorName,
            'vehiclePlate' => $plate,
            'entryType' => ($visit['tipocruce_vp'] ?? 'vehicular') === 'peatonal' ? 'PEATONAL' : 'VEHICULAR',
            'hostName' => $hostName,
            'hostUnit' => $hostUnit,
            'hostZone' => $hostZone,
            'validTo' => $validTo,
            'notes' => $visit['asunto_vp'] ?? 'Visita autorizada',
            'reason' => 'Pase de Visitante Válido. Acceso Autorizado.'
        ];
    }

    /**
     * Registra un evento de cruce en apphistorialaccesos
     */
    public function recordAccess(array $data, int $id_se, int $guardId): array {
        $this->requireConnection();
        $type = ($data['type'] === 'VISITANTE') ? 'visita' : 'residente';
        $result = ($data['result'] === 'PERMITTED') ? 'permitido' : 'denegado';
        $movement = (strtolower($data['direction'] ?? 'entrada') === 'salida') ? 'salida' : 'entrada';
        $reason = trim((string)($data['reason'] ?? 'Acceso verificado en caseta'));
        $residentId = (int)($data['residentId'] ?? 0);
        $visitId = (int)($data['visitId'] ?? 0);

        $sql = "
            INSERT INTO apphistorialaccesos (
                tipo_ha, id_se, id_ur, id_uguardia_ha, id_vp,
                resultado_ha, motivo_ha, movimiento_ha, fecha_ha, activo_ha
            ) VALUES (
                :tipo, :id_se, :id_ur, :id_ug, :id_vp,
                :resultado, :motivo, :movimiento, NOW(), 'y'
            )
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':tipo' => $type,
            ':id_se' => $id_se,
            ':id_ur' => $residentId,
            ':id_ug' => $guardId,
            ':id_vp' => $visitId,
            ':resultado' => $result,
            ':motivo' => $reason,
            ':movimiento' => $movement
        ]);
        $id_ha = (int)$this->pdo->lastInsertId();

        // Si fue una visita de uso único ('unica') y fue permitida, marcar como usada; las de 'periodo' siguen activas (RN-08)
        if ($visitId > 0 && $result === 'permitido') {
            $stmtUpd = $this->pdo->prepare("UPDATE appvisitasprogramadas SET estado_vp = 'usado' WHERE id_vp = ? AND tipovisita_vp = 'unica'");
            $stmtUpd->execute([$visitId]);
        }

        // Notificar automáticamente al residente anfitrión cuando su visitante o paquetería ingresa/sale por Caseta
        if ($type === 'visita' && $result === 'permitido') {
            $notifyResidentId = $residentId;
            $visitorLabel = trim((string)($data['visitorName'] ?? ''));
            if ($visitId > 0 && ($notifyResidentId <= 0 || $visitorLabel === '')) {
                $stmtV = $this->pdo->prepare("SELECT id_u, nombre_vp FROM appvisitasprogramadas WHERE id_vp = ? LIMIT 1");
                $stmtV->execute([$visitId]);
                $vRow = $stmtV->fetch();
                if ($vRow) {
                    if ($notifyResidentId <= 0) {
                        $notifyResidentId = (int)($vRow['id_u'] ?? 0);
                    }
                    if ($visitorLabel === '') {
                        $visitorLabel = trim((string)($vRow['nombre_vp'] ?? ''));
                    }
                }
            }
            if ($notifyResidentId > 0) {
                NotificationService::notifyVisitorArrival(
                    $this->pdo,
                    $id_se,
                    $notifyResidentId,
                    $visitorLabel !== '' ? $visitorLabel : 'Visitante / Paquetería',
                    $movement,
                    $reason
                );
            }
        }

        return [
            'ok' => true,
            'accessId' => $id_ha,
            'type' => $type,
            'result' => $result,
            'movement' => $movement,
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }

    /**
     * Registro rápido de proveedores, servicios o paquetería (Amazon, Uber, etc.)
     */
    public function registerDelivery(array $data, int $id_se, int $guardId): array {
        $this->requireConnection();
        $company = trim((string)($data['company'] ?? 'Paquetería'));
        $visitorName = trim((string)($data['visitorName'] ?? $company));
        $plate = strtoupper(trim((string)($data['vehiclePlate'] ?? '')));
        $unit = trim((string)($data['unit'] ?? 'General'));
        $notes = trim((string)($data['notes'] ?? "Entrega / Servicio para {$unit}"));

        // Buscar residente por lote estrictamente dentro del mismo fraccionamiento (RN-08)
        $stmtUser = $this->pdo->prepare("
            SELECT u.id_u
            FROM usuarios u
            INNER JOIN serviciosusuarios su ON su.id_u = u.id_u
            WHERE su.id_se = ? AND u.activo_u = 'y' AND (u.calle_u LIKE ? OR u.numero_u LIKE ?)
            LIMIT 1
        ");
        $stmtUser->execute([$id_se, "%{$unit}%", "%{$unit}%"]);
        $residentId = (int)($stmtUser->fetchColumn() ?: 0);

        // 1. Insertar visita exprés
        $token = 'HLX-DELIV-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $stmtVisit = $this->pdo->prepare("
            INSERT INTO appvisitasprogramadas (
                id_u, id_se, origen_vp, nombre_vp, asunto_vp, tipovisita_vp, tipocruce_vp,
                fechainicial_vp, horainicial_vp, fechafinal_vp, horafinal_vp,
                tokenqr_vp, qractivo_vp, observacionguardia_vp, estado_vp, fechaalta_vp
            ) VALUES (
                :id_u, :id_se, 'caseta', :nombre, :motivo, 'unica', 'vehicular',
                CURDATE(), CURTIME(), DATE(DATE_ADD(NOW(), INTERVAL 4 HOUR)), TIME(DATE_ADD(NOW(), INTERVAL 4 HOUR)),
                :token, 'y', :placa, 'usado', NOW()
            )
        ");
        $stmtVisit->execute([
            ':id_u' => $residentId,
            ':id_se' => $id_se,
            ':nombre' => "{$company} - {$visitorName}",
            ':token' => $token,
            ':placa' => $plate,
            ':motivo' => $notes
        ]);
        $visitId = (int)$this->pdo->lastInsertId();

        // 2. Registrar cruce en bitácora
        return $this->recordAccess([
            'type' => 'VISITANTE',
            'residentId' => $residentId,
            'visitId' => $visitId,
            'direction' => 'ENTRADA',
            'result' => 'PERMITTED',
            'reason' => "Proveedor / Paquetería: {$company} a {$unit} (Placas: {$plate})"
        ], $id_se, $guardId);
    }

    /**
     * Consultar visitas activas y esperadas hoy para el buscador del guardia
     */
    public function getTodayVisits(int $id_se, string $search = ''): array {
        $this->requireConnection();
        $sql = "
            SELECT 
                vp.id_vp,
                vp.nombre_vp,
                vp.tokenqr_vp,
                vp.tipocruce_vp,
                vp.observacionguardia_vp,
                CONCAT(vp.fechainicial_vp, ' ', vp.horainicial_vp) AS valid_from,
                CONCAT(vp.fechafinal_vp, ' ', vp.horafinal_vp) AS valid_to,
                vp.estado_vp,
                vp.asunto_vp,
                u.nombre_u,
                u.apaterno_u,
                u.amaterno_u,
                u.calle_u,
                u.numero_u,
                u.id_eu
            FROM appvisitasprogramadas vp
            LEFT JOIN usuarios u ON vp.id_u = u.id_u
            WHERE vp.id_se = :id_se 
              AND (vp.estado_vp = 'activo' OR vp.fechainicial_vp = CURDATE())
        ";

        if ($search !== '') {
            $sql .= " AND (vp.nombre_vp LIKE :s OR vp.observacionguardia_vp LIKE :s OR u.calle_u LIKE :s OR u.numero_u LIKE :s)";
        }

        $sql .= " ORDER BY vp.fechainicial_vp DESC, vp.horainicial_vp DESC LIMIT 50";
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':id_se', $id_se, PDO::PARAM_INT);
        if ($search !== '') {
            $stmt->bindValue(':s', "%{$search}%", PDO::PARAM_STR);
        }
        $stmt->execute();
        $rows = $stmt->fetchAll();

        return array_map(function(array $r) {
            $hostName = trim("{$r['nombre_u']} {$r['apaterno_u']} {$r['amaterno_u']}") ?: 'Residente';
            $hostUnit = trim("{$r['calle_u']} {$r['numero_u']}") ?: 'General';
            return [
                'id' => (int)$r['id_vp'],
                'visitorName' => $r['nombre_vp'] ?: 'Visitante',
                'qrCode' => $r['tokenqr_vp'] ?: '',
                'entryType' => ($r['tipocruce_vp'] ?? 'vehicular') === 'peatonal' ? 'PEATONAL' : 'VEHICULAR',
                'vehiclePlate' => $r['observacionguardia_vp'] ?? '',
                'validFrom' => $r['valid_from'],
                'validTo' => $r['valid_to'],
                'status' => $r['estado_vp'],
                'notes' => $r['asunto_vp'] ?? '',
                'hostName' => $hostName,
                'hostUnit' => $hostUnit
            ];
        }, $rows);
    }
}

