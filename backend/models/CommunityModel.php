<?php
// backend/models/CommunityModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';
require_once __DIR__ . '/PlanModel.php';
require_once __DIR__ . '/LicenseModel.php';

class CommunityModel extends BaseModel {
    /**
     * Asegura que existan las tablas y columnas necesarias para comunidades y datos bancarios
     */
    public function ensureSchema(): void {
        try {
            PlanModel::ensureSchema($this->pdo);
            // Asegurar columnas bancarias en appcomunidades si no existen
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS appcomunidades (
                    id_com INT AUTO_INCREMENT PRIMARY KEY,
                    id_li INT DEFAULT 0,
                    codigo_li VARCHAR(255) DEFAULT '',
                    nombre_com VARCHAR(100) NOT NULL,
                    descripcion_com VARCHAR(255) DEFAULT '',
                    ubicacion_com VARCHAR(150) DEFAULT '',
                    tipo_com VARCHAR(50) DEFAULT 'fraccionamiento',
                    banco_com VARCHAR(100) DEFAULT 'BBVA México',
                    beneficiario_com VARCHAR(150) DEFAULT 'Fraccionamiento Residencial A.C.',
                    clabe_com VARCHAR(30) DEFAULT '012 790 00123456789 4',
                    whatsapp_com VARCHAR(25) DEFAULT '529933784115',
                    activo_com ENUM('y','n') DEFAULT 'y',
                    fechaalta_com DATETIME DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");

            // Si la tabla existía pero le faltaban columnas, agregarlas
            $cols = $this->pdo->query("DESCRIBE appcomunidades")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('banco_com', $cols)) {
                $this->pdo->exec("ALTER TABLE appcomunidades ADD COLUMN banco_com VARCHAR(100) DEFAULT 'BBVA México'");
            }
            if (!in_array('beneficiario_com', $cols)) {
                $this->pdo->exec("ALTER TABLE appcomunidades ADD COLUMN beneficiario_com VARCHAR(150) DEFAULT 'Fraccionamiento Residencial A.C.'");
            }
            if (!in_array('clabe_com', $cols)) {
                $this->pdo->exec("ALTER TABLE appcomunidades ADD COLUMN clabe_com VARCHAR(30) DEFAULT '012 790 00123456789 4'");
            }
            if (!in_array('whatsapp_com', $cols)) {
                $this->pdo->exec("ALTER TABLE appcomunidades ADD COLUMN whatsapp_com VARCHAR(25) DEFAULT '529933784115'");
            }

            // Insertar registro por defecto si está vacía
            $count = (int)$this->pdo->query("SELECT COUNT(*) FROM appcomunidades")->fetchColumn();
            if ($count === 0) {
                $this->pdo->exec("
                    INSERT INTO appcomunidades (id_com, nombre_com, descripcion_com, ubicacion_com, tipo_com, banco_com, beneficiario_com, clabe_com, whatsapp_com)
                    VALUES (2, 'Residencial Cumbres Del Ángel', 'Fraccionamiento Residencial Privado', 'Av. Universidad 402, Villahermosa, Tabasco', 'fraccionamiento', 'BBVA México', 'Fraccionamiento Cumbres A.C.', '012 790 00123456789 4', '529933784115')
                ");
            }
        } catch (Exception $e) {
            // Silencioso para fallback gracioso
        }
    }

    /**
     * Obtiene los datos completos de una comunidad por su ID de servicio
     */
    public function getCommunity(int $id_se = 2): array {
        $this->ensureSchema();

        $stmt = $this->pdo->prepare("SELECT * FROM appcomunidades WHERE id_com = ? OR id_li = ? LIMIT 1");
        $stmt->execute([$id_se, $id_se]);
        $row = $stmt->fetch();

        $uiId = ($id_se === 2) ? 'com_001' : (($id_se === 1) ? 'com_002' : (string)$id_se);

        if ($row) {
            return [
                'id' => $uiId,
                'communityId' => (int)$row['id_com'],
                'name' => $row['nombre_com'],
                'description' => $row['descripcion_com'],
                'address' => $row['ubicacion_com'],
                'type' => $row['tipo_com'],
                'bank' => $row['banco_com'] ?: 'BBVA México',
                'beneficiary' => $row['beneficiario_com'] ?: 'Fraccionamiento Cumbres A.C.',
                'clabe' => $row['clabe_com'] ?: '012 790 00123456789 4',
                'whatsapp' => $row['whatsapp_com'] ?: '529933784115'
            ];
        }

        // Fallback a tabla servicios si existe
        $stmtS = $this->pdo->prepare("SELECT * FROM servicios WHERE id_se = ? LIMIT 1");
        $stmtS->execute([$id_se]);
        $serv = $stmtS->fetch();

        $name = $serv['nombre_se'] ?? 'Residencial Cumbres Del Ángel';
        $phone = !empty($serv['telefono_se']) ? $serv['telefono_se'] : '529933784115';

        return [
            'id' => $uiId,
            'communityId' => $id_se,
            'name' => $name,
            'description' => 'Fraccionamiento Residencial Privado',
            'address' => 'Av. Universidad 402, Villahermosa, Tabasco',
            'type' => 'fraccionamiento',
            'bank' => 'BBVA México',
            'beneficiary' => 'Fraccionamiento Cumbres A.C.',
            'clabe' => '012 790 00123456789 4',
            'whatsapp' => $phone
        ];
    }

    /**
     * Obtiene únicamente los datos bancarios SPEI para el portal de residentes
     */
    public function getBankInfo(int $id_se = 2): array {
        $comm = $this->getCommunity($id_se);
        return [
            'communityId' => $comm['communityId'],
            'communityName' => $comm['name'],
            'bank' => $comm['bank'],
            'beneficiary' => $comm['beneficiary'],
            'clabe' => $comm['clabe'],
            'whatsapp' => $comm['whatsapp'],
            'conceptExample' => 'Cuota Mantenimiento'
        ];
    }

    /**
     * Lista los fraccionamientos: todos para Administrador General, o solo los asignados para Administrador
     */
    public function listCommunities(int $adminUserId, bool $isGeneralAdmin = false, ?int $assignedSeId = null): array {
        $this->requireConnection();
        $this->ensureSchema();

        $selectCols = "
            SELECT
                s.id_se,
                s.nombre_se,
                s.direccion_se,
                s.telefono_se,
                c.descripcion_com,
                c.ubicacion_com,
                c.tipo_com,
                c.banco_com,
                c.beneficiario_com,
                c.clabe_com,
                c.whatsapp_com,
                l.id_lic,
                l.id_plan,
                p.codigo_plan,
                COALESCE(p.nombre_plan, l.tipo_lic) AS tipo_lic,
                l.clave_lic,
                l.fechaactivacion_lic,
                l.fechavencimiento_lic,
                l.estado_lic,
                l.maximasactivaciones_lic,
                (SELECT COUNT(DISTINCT su2.id_u)
                 FROM serviciosusuarios su2
                 INNER JOIN usuarios u2 ON su2.id_u = u2.id_u
                 WHERE su2.id_se = s.id_se AND u2.activo_u = 'y' AND u2.id_ro = 5) AS current_activations
        ";
        $licJoin = "LEFT JOIN applicencias l ON l.id_lic = s.id_li AND l.activo_lic = 'y' LEFT JOIN appplanes p ON p.id_plan = l.id_plan";

        if ($isGeneralAdmin) {
            $stmt = $this->pdo->query("
                {$selectCols}
                FROM servicios s
                LEFT JOIN appcomunidades c ON s.id_se = c.id_com
                {$licJoin}
                WHERE s.activo_se = 'y'
                ORDER BY s.orden_se ASC, s.id_se ASC
            ");
        } else {
            if ($assignedSeId !== null && $assignedSeId > 0) {
                $stmt = $this->pdo->prepare("
                    {$selectCols}
                    FROM servicios s
                    LEFT JOIN appcomunidades c ON s.id_se = c.id_com
                    {$licJoin}
                    WHERE s.id_se = ? AND s.activo_se = 'y'
                    LIMIT 1
                ");
                $stmt->execute([$assignedSeId]);
            } else {
                $stmt = $this->pdo->prepare("
                    {$selectCols}
                    FROM serviciosusuarios su
                    INNER JOIN servicios s ON s.id_se = su.id_se
                    LEFT JOIN appcomunidades c ON s.id_se = c.id_com
                    {$licJoin}
                    WHERE su.id_u = ? AND s.activo_se = 'y'
                    LIMIT 1
                ");
                $stmt->execute([$adminUserId]);
            }
        }
        $rows = $stmt->fetchAll();

        return array_map(function (array $r) {
            $idSe = (int)$r['id_se'];
            $uiId = ($idSe === 2) ? 'com_001' : (($idSe === 1) ? 'com_002' : (string)$idSe);
            $validUntil = (!empty($r['fechavencimiento_lic']) && $r['fechavencimiento_lic'] !== '0000-00-00')
                ? $r['fechavencimiento_lic']
                : '2026-12-31';

            $maxAct = (int)($r['maximasactivaciones_lic'] ?? 0);
            $curAct = (int)($r['current_activations'] ?? 0);
            $hasLic = !empty($r['id_lic']);
            $licExpired = ($hasLic && !empty($r['fechavencimiento_lic']) && $r['fechavencimiento_lic'] !== '0000-00-00' && strtotime($r['fechavencimiento_lic'] . ' 23:59:59') < time());
            $licStatus = !$hasLic ? 'inactivo' : ($licExpired ? 'expirado' : strtolower((string)($r['estado_lic'] ?: 'inactivo')));

            return [
                'id' => $uiId,
                'serviceId' => $idSe,
                'communityId' => $idSe,
                'name' => $r['nombre_se'],
                'description' => $r['descripcion_com'] ?: 'Fraccionamiento Residencial',
                'address' => $r['ubicacion_com'] ?: ($r['direccion_se'] ?: ''),
                'type' => $r['tipo_com'] ?: 'fraccionamiento',
                'phone' => $r['telefono_se'] ?: '',
                'bank' => $r['banco_com'] ?: 'BBVA México',
                'beneficiary' => $r['beneficiario_com'] ?: 'Administración A.C.',
                'clabe' => $r['clabe_com'] ?: '',
                'whatsapp' => $r['whatsapp_com'] ?: ($r['telefono_se'] ?: ''),
                'licenseId' => (int)($r['id_lic'] ?? 0),
                'planId' => (int)($r['id_plan'] ?? 0),
                'planCode' => $r['codigo_plan'] ?? '',
                'licensePlan' => $hasLic ? ($r['tipo_lic'] ?: 'Plan Estándar') : 'Sin licencia',
                'licenseKey' => $hasLic ? ($r['clave_lic'] ?: 'Sin asignar') : 'Sin asignar',
                'licenseValidFrom' => (!empty($r['fechaactivacion_lic']) && $r['fechaactivacion_lic'] !== '0000-00-00') ? $r['fechaactivacion_lic'] : '',
                'licenseValidUntil' => $hasLic ? $validUntil : '',
                'licenseStatus' => $licStatus,
                'licenseIsActive' => ($hasLic && $licStatus === 'activo'),
                'maxActivations' => $maxAct,
                'currentActivations' => $curAct,
                'availableActivations' => max(0, $maxAct - $curAct)
            ];
        }, $rows);
    }

    private function generateLicenseKey(): string {
        $raw = strtoupper(bin2hex(random_bytes(10)));
        return implode('-', str_split($raw, 4));
    }

    /**
     * Resuelve y valida una licencia del catálogo por su id_lic
     */
    private function resolveCatalogLicense(int $licenseId): ?array {
        if ($licenseId <= 0) {
            return null;
        }
        $stmt = $this->pdo->prepare("SELECT * FROM applicencias WHERE id_lic = ? AND activo_lic = 'y' LIMIT 1");
        $stmt->execute([$licenseId]);
        $lic = $stmt->fetch();
        if (!$lic) {
            throw new InvalidArgumentException('La licencia seleccionada no existe o está inactiva.');
        }
        return $lic;
    }

    /**
     * Crea un nuevo fraccionamiento/comunidad asignándole una licencia del catálogo
     */
    public function createCommunity(array $data, int $creatorId): array {
        $this->requireConnection();
        $this->ensureSchema();

        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('El nombre del fraccionamiento es obligatorio.');
        }

        $allowedTypes = ['fraccionamiento', 'condominio', 'estacionamiento', 'fabrica', 'residencial', 'edificio'];
        $type = strtolower(trim((string)($data['type'] ?? 'fraccionamiento')));
        if (!in_array($type, $allowedTypes, true)) {
            $type = 'fraccionamiento';
        }

        $address = trim((string)($data['address'] ?? ''));
        $description = trim((string)($data['description'] ?? ''));
        $phone = trim((string)($data['phone'] ?? ''));
        $whatsapp = trim((string)($data['whatsapp'] ?? $phone));
        $bank = trim((string)($data['bank'] ?? 'BBVA México'));
        $beneficiary = trim((string)($data['beneficiary'] ?? "{$name} A.C."));
        $clabe = trim((string)($data['clabe'] ?? ''));

        $licenseId = (int)($data['licenseId'] ?? 0);
        $lic = $this->resolveCatalogLicense($licenseId);
        if ($licenseId > 0) {
            LicenseModel::assertLicenseExclusiveToCommunity($this->pdo, $licenseId, 0);
        }
        $licenseKey = $lic['clave_lic'] ?? '';

        $stmtDup = $this->pdo->prepare("SELECT id_se FROM servicios WHERE nombre_se = ? LIMIT 1");
        $stmtDup->execute([$name]);
        if ($stmtDup->fetch()) {
            throw new RuntimeException('Ya existe un fraccionamiento registrado con ese nombre.', 409);
        }

        $this->pdo->beginTransaction();
        try {
            $stmtServ = $this->pdo->prepare("
                INSERT INTO servicios (id_cl, id_li, id_zo, nombre_se, direccion_se, telefono_se, compania_se, activo_se, idalta_se, fechaalta_se)
                VALUES (0, ?, 1, ?, ?, ?, 'HEYLEX', 'y', ?, NOW())
            ");
            $stmtServ->execute([$licenseId, $name, $address, $phone, $creatorId]);
            $newSeId = (int)$this->pdo->lastInsertId();

            $stmtCom = $this->pdo->prepare("
                INSERT INTO appcomunidades (
                    id_com, id_li, codigo_li, nombre_com, descripcion_com, ubicacion_com,
                    tipo_com, banco_com, beneficiario_com, clabe_com, whatsapp_com, activo_com, idalta_com, fechaalta_com
                ) VALUES (
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, 'y', ?, NOW()
                )
            ");
            $stmtCom->execute([
                $newSeId,
                $licenseId,
                $licenseKey,
                $name,
                $description ?: 'Fraccionamiento Residencial',
                $address,
                $type,
                $bank,
                $beneficiary,
                $clabe,
                $whatsapp,
                $creatorId
            ]);

            if ($licenseId > 0) {
                $this->pdo->prepare("UPDATE applicencias SET id_se = ? WHERE id_lic = ?")->execute([$newSeId, $licenseId]);
                LicenseModel::syncCurrentActivations($this->pdo, $licenseId);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        $uiId = ($newSeId === 2) ? 'com_001' : (($newSeId === 1) ? 'com_002' : (string)$newSeId);
        return [
            'id' => $uiId,
            'communityId' => $newSeId,
            'name' => $name,
            'description' => $description ?: 'Fraccionamiento Residencial',
            'address' => $address,
            'type' => $type,
            'phone' => $phone,
            'bank' => $bank,
            'beneficiary' => $beneficiary,
            'clabe' => $clabe,
            'whatsapp' => $whatsapp,
            'licenseId' => $licenseId,
            'licensePlan' => $lic['tipo_lic'] ?? 'Sin licencia',
            'licenseKey' => $licenseKey ?: 'Sin asignar',
            'licenseValidUntil' => (!empty($lic['fechavencimiento_lic']) && $lic['fechavencimiento_lic'] !== '0000-00-00') ? $lic['fechavencimiento_lic'] : '',
            'licenseStatus' => $lic['estado_lic'] ?? 'inactivo',
            'maxActivations' => (int)($lic['maximasactivaciones_lic'] ?? 0),
            'currentActivations' => (int)($lic['activacionesactuales_lic'] ?? 0)
        ];
    }

    /**
     * Actualiza un fraccionamiento existente y su licencia asignada del catálogo
     */
    public function updateCommunity(int $idSe, array $data, int $modifierId): array {
        $this->requireConnection();
        $this->ensureSchema();

        $stmtCheck = $this->pdo->prepare("SELECT id_se, id_li, nombre_se, direccion_se, telefono_se FROM servicios WHERE id_se = ? AND activo_se = 'y' LIMIT 1");
        $stmtCheck->execute([$idSe]);
        $existingServ = $stmtCheck->fetch();
        if (!$existingServ) {
            throw new RuntimeException('Fraccionamiento no encontrado.', 404);
        }

        $stmtExistingCom = $this->pdo->prepare("SELECT * FROM appcomunidades WHERE id_com = ? LIMIT 1");
        $stmtExistingCom->execute([$idSe]);
        $existingCom = $stmtExistingCom->fetch() ?: [];

        $name = array_key_exists('name', $data) ? trim((string)$data['name']) : (string)$existingServ['nombre_se'];
        if ($name === '') {
            throw new InvalidArgumentException('El nombre del fraccionamiento es obligatorio.');
        }

        $stmtDup = $this->pdo->prepare("SELECT id_se FROM servicios WHERE nombre_se = ? AND id_se <> ? LIMIT 1");
        $stmtDup->execute([$name, $idSe]);
        if ($stmtDup->fetch()) {
            throw new RuntimeException('Ya existe otro fraccionamiento con ese nombre.', 409);
        }

        $allowedTypes = ['fraccionamiento', 'condominio', 'estacionamiento', 'fabrica', 'residencial', 'edificio'];
        $type = strtolower(trim((string)($data['type'] ?? ($existingCom['tipo_com'] ?? 'fraccionamiento'))));
        if (!in_array($type, $allowedTypes, true)) {
            $type = 'fraccionamiento';
        }

        $address = array_key_exists('address', $data) ? trim((string)$data['address']) : (string)($existingCom['ubicacion_com'] ?? $existingServ['direccion_se'] ?? '');
        $description = array_key_exists('description', $data) ? trim((string)$data['description']) : (string)($existingCom['descripcion_com'] ?? '');
        $phone = array_key_exists('phone', $data) ? trim((string)$data['phone']) : (string)($existingServ['telefono_se'] ?? '');
        $whatsapp = array_key_exists('whatsapp', $data) ? trim((string)$data['whatsapp']) : (string)($existingCom['whatsapp_com'] ?? $phone);
        $bank = array_key_exists('bank', $data) ? trim((string)$data['bank']) : (string)($existingCom['banco_com'] ?? 'BBVA México');
        $beneficiary = array_key_exists('beneficiary', $data) ? trim((string)$data['beneficiary']) : (string)($existingCom['beneficiario_com'] ?? "{$name} A.C.");
        $clabe = array_key_exists('clabe', $data) ? trim((string)$data['clabe']) : (string)($existingCom['clabe_com'] ?? '');

        $oldLicenseId = (int)$existingServ['id_li'];
        $licenseId = array_key_exists('licenseId', $data) ? (int)$data['licenseId'] : $oldLicenseId;
        $lic = $this->resolveCatalogLicense($licenseId);
        if ($licenseId > 0) {
            LicenseModel::assertLicenseExclusiveToCommunity($this->pdo, $licenseId, $idSe);
            $maxCap = (int)$lic['maximasactivaciones_lic'];
            $curResidents = LicenseModel::countCommunityResidents($this->pdo, $idSe);
            if ($maxCap > 0 && $curResidents > $maxCap) {
                throw new InvalidArgumentException(
                    "Este fraccionamiento tiene {$curResidents} residentes activos y el plan \"{$lic['tipo_lic']}\" permite máximo {$maxCap}. Elige una licencia de un plan superior."
                );
            }
        }
        $licenseKey = $lic['clave_lic'] ?? '';

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("
                UPDATE servicios SET id_li = ?, nombre_se = ?, direccion_se = ?, telefono_se = ?, idmodif_se = ?, fechamodif_se = NOW()
                WHERE id_se = ?
            ")->execute([$licenseId, $name, $address, $phone, $modifierId, $idSe]);

            $stmtComCheck = $this->pdo->prepare("SELECT id_com FROM appcomunidades WHERE id_com = ? LIMIT 1");
            $stmtComCheck->execute([$idSe]);
            if ($stmtComCheck->fetch()) {
                $this->pdo->prepare("
                    UPDATE appcomunidades SET
                        id_li = ?, codigo_li = ?, nombre_com = ?, descripcion_com = ?, ubicacion_com = ?, tipo_com = ?,
                        banco_com = ?, beneficiario_com = ?, clabe_com = ?, whatsapp_com = ?,
                        idmodif_com = ?, fechamodif_com = NOW()
                    WHERE id_com = ?
                ")->execute([
                    $licenseId, $licenseKey, $name, $description ?: 'Fraccionamiento Residencial', $address, $type,
                    $bank, $beneficiary, $clabe, $whatsapp, $modifierId, $idSe
                ]);
            } else {
                $this->pdo->prepare("
                    INSERT INTO appcomunidades (
                        id_com, id_li, codigo_li, nombre_com, descripcion_com, ubicacion_com,
                        tipo_com, banco_com, beneficiario_com, clabe_com, whatsapp_com, activo_com, idalta_com, fechaalta_com
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'y', ?, NOW())
                ")->execute([
                    $idSe, $licenseId, $licenseKey, $name, $description ?: 'Fraccionamiento Residencial',
                    $address, $type, $bank, $beneficiary, $clabe, $whatsapp, $modifierId
                ]);
            }

            if ($oldLicenseId > 0 && $oldLicenseId !== $licenseId) {
                $this->pdo->prepare("UPDATE applicencias SET id_se = 0 WHERE id_lic = ?")->execute([$oldLicenseId]);
                LicenseModel::syncCurrentActivations($this->pdo, $oldLicenseId);
            }
            if ($licenseId > 0) {
                $this->pdo->prepare("UPDATE applicencias SET id_se = ? WHERE id_lic = ?")->execute([$idSe, $licenseId]);
                LicenseModel::syncCurrentActivations($this->pdo, $licenseId);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        $usedNow = $licenseId > 0 ? LicenseModel::countUsedActivations($this->pdo, $licenseId) : LicenseModel::countCommunityResidents($this->pdo, $idSe);
        $uiId = ($idSe === 2) ? 'com_001' : (($idSe === 1) ? 'com_002' : (string)$idSe);
        return [
            'id' => $uiId,
            'serviceId' => $idSe,
            'communityId' => $idSe,
            'name' => $name,
            'description' => $description ?: 'Fraccionamiento Residencial',
            'address' => $address,
            'type' => $type,
            'phone' => $phone,
            'bank' => $bank,
            'beneficiary' => $beneficiary,
            'clabe' => $clabe,
            'whatsapp' => $whatsapp,
            'licenseId' => $licenseId,
            'licensePlan' => $lic['tipo_lic'] ?? 'Sin licencia',
            'licenseKey' => $licenseKey ?: 'Sin asignar',
            'licenseValidUntil' => (!empty($lic['fechavencimiento_lic']) && $lic['fechavencimiento_lic'] !== '0000-00-00') ? $lic['fechavencimiento_lic'] : '',
            'licenseStatus' => $lic['estado_lic'] ?? 'inactivo',
            'maxActivations' => (int)($lic['maximasactivaciones_lic'] ?? 0),
            'currentActivations' => $usedNow
        ];
    }

    /**
     * Baja lógica de un fraccionamiento y su licencia
     */
    public function deleteCommunity(int $idSe): void {
        $this->requireConnection();

        $activeCount = (int)$this->pdo->query("SELECT COUNT(*) FROM servicios WHERE activo_se = 'y'")->fetchColumn();
        if ($activeCount <= 1) {
            throw new InvalidArgumentException('Debe permanecer al menos un fraccionamiento activo en el sistema.');
        }

        $stmtCheck = $this->pdo->prepare("SELECT id_se, id_li FROM servicios WHERE id_se = ? AND activo_se = 'y' LIMIT 1");
        $stmtCheck->execute([$idSe]);
        $servRow = $stmtCheck->fetch();
        if (!$servRow) {
            throw new RuntimeException('Fraccionamiento no encontrado.', 404);
        }
        $oldLicId = (int)($servRow['id_li'] ?? 0);

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("UPDATE servicios SET activo_se = 'n', id_li = 0, fechamodif_se = NOW() WHERE id_se = ?")->execute([$idSe]);
            $this->pdo->prepare("UPDATE appcomunidades SET activo_com = 'n', id_li = 0, codigo_li = '', fechamodif_com = NOW() WHERE id_com = ?")->execute([$idSe]);
            if ($oldLicId > 0) {
                $this->pdo->prepare("UPDATE applicencias SET id_se = 0 WHERE id_lic = ?")->execute([$oldLicId]);
                LicenseModel::syncCurrentActivations($this->pdo, $oldLicId);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }
}
