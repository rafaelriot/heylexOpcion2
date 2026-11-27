<?php
// backend/models/UserModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';
require_once __DIR__ . '/LicenseModel.php';
require_once __DIR__ . '/FinanceModel.php';

class UserModel extends BaseModel {
    public function findByEmail(string $email): ?array {
        $this->requireConnection();
        $stmt = $this->pdo->prepare("SELECT * FROM usuarios WHERE email_u = ? AND activo_u = 'y' LIMIT 1");
        $stmt->execute([trim($email)]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public function findById(int $id): ?array {
        $this->requireConnection();
        $stmt = $this->pdo->prepare("SELECT * FROM usuarios WHERE id_u = ? AND activo_u = 'y' LIMIT 1");
        $stmt->execute([$id]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    public function verifyAndRehashPassword(array $user, string $password): bool {
        $storedHash = (string)($user['pasword_u'] ?? '');
        $isBcrypt = password_verify($password, $storedHash);
        $isLegacyMd5 = (md5($password) === $storedHash);

        $isValid = $isBcrypt || $isLegacyMd5;
        if (!$isValid) {
            return false;
        }

        // Migración transparente a Bcrypt (Coste 12)
        if (!$isBcrypt && $isLegacyMd5) {
            try {
                $newHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                $stmt = $this->pdo->prepare("UPDATE usuarios SET pasword_u = ? WHERE id_u = ?");
                $stmt->execute([$newHash, (int)$user['id_u']]);
            } catch (Exception $e) {
                // Silencioso para no detener el login
            }
        }

        return true;
    }

    /**
     * Cambia la contraseña del usuario autenticado validando su contraseña actual
     */
    public function changePassword(int $userId, string $currentPassword, string $newPassword): void {
        $this->requireConnection();
        if (strlen($newPassword) < 6) {
            throw new InvalidArgumentException('La nueva contraseña debe tener al menos 6 caracteres.');
        }
        $user = $this->findById($userId);
        if (!$user) {
            throw new RuntimeException('Usuario no encontrado.', 404);
        }
        $storedHash = (string)($user['pasword_u'] ?? '');
        $valid = password_verify($currentPassword, $storedHash) || (md5($currentPassword) === $storedHash);
        if (!$valid) {
            throw new RuntimeException('La contraseña actual es incorrecta.', 401);
        }
        $newHash = password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]);
        $this->pdo->prepare("UPDATE usuarios SET pasword_u = ? WHERE id_u = ?")
            ->execute([$newHash, $userId]);
    }

    /**
     * Actualiza datos de contacto básicos del propio usuario autenticado (sin cambiar rol ni fraccionamiento)
     */
    public function updateProfile(int $userId, array $data): array {
        $this->requireConnection();
        $user = $this->findById($userId);
        if (!$user) {
            throw new RuntimeException('Usuario no encontrado.', 404);
        }
        $firstName = array_key_exists('firstName', $data) ? trim((string)$data['firstName']) : (string)$user['nombre_u'];
        $lastName = array_key_exists('lastName', $data) ? trim((string)$data['lastName']) : (string)$user['apaterno_u'];
        $secondLastName = array_key_exists('secondLastName', $data) ? trim((string)$data['secondLastName']) : (string)$user['amaterno_u'];
        $phone = array_key_exists('phone', $data) ? trim((string)$data['phone']) : (string)$user['telefonomovil_u'];

        if ($firstName === '' || $lastName === '') {
            throw new InvalidArgumentException('Nombre y apellido paterno son obligatorios.');
        }

        $this->pdo->prepare("
            UPDATE usuarios
            SET nombre_u = ?, apaterno_u = ?, amaterno_u = ?, telefonomovil_u = ?
            WHERE id_u = ?
        ")->execute([$firstName, $lastName, $secondLastName, $phone, $userId]);

        $fullName = trim("{$firstName} {$lastName} {$secondLastName}");
        return [
            'id' => $userId,
            'name' => $fullName,
            'firstName' => $firstName,
            'lastName' => $lastName,
            'secondLastName' => $secondLastName,
            'phone' => $phone ?: '+52 993 000 0000'
        ];
    }

    /**
     * IDs de servicio (comunidades) a los que está asignado un usuario
     * @return int[]
     */
    public function getServiceIds(int $userId): array {
        $this->requireConnection();
        $stmt = $this->pdo->prepare("SELECT DISTINCT id_se FROM serviciosusuarios WHERE id_u = ?");
        $stmt->execute([$userId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function getAssignment(int $userId): array {
        $this->requireConnection();
        $stmt = $this->pdo->prepare("
            SELECT su.id_se, s.nombre_se, s.direccion_se, s.telefono_se
            FROM serviciosusuarios su
            LEFT JOIN servicios s ON su.id_se = s.id_se
            WHERE su.id_u = ?
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        return [
            'id_se' => (int)($row['id_se'] ?? 2),
            'communityName' => $row['nombre_se'] ?? 'Residencial Cumbres Del Ángel',
            'communityAddress' => $row['direccion_se'] ?? 'Av. Universidad 402, Villahermosa, Tabasco',
            'phone' => $row['telefono_se'] ?? '+52 993 378 4115'
        ];
    }

    public function getMembershipDetails(int $userId, int $idSe, array $user): array {
        $this->requireConnection();
        PlanModel::ensureSchema($this->pdo);
        // Buscar licencia vinculada al fraccionamiento (exclusivamente vía servicios.id_li)
        $stmtLic = $this->pdo->prepare("
            SELECT l.*, COALESCE(p.nombre_plan, l.tipo_lic) AS plan_name
            FROM servicios s
            INNER JOIN applicencias l ON l.id_lic = s.id_li
            LEFT JOIN appplanes p ON p.id_plan = l.id_plan
            WHERE s.id_se = ? AND s.activo_se = 'y' AND l.activo_lic = 'y'
            LIMIT 1
        ");
        $stmtLic->execute([$idSe]);
        $lic = $stmtLic->fetch();

        // Transición automática de cuotas vencidas (RN-07) y cálculo de adeudo vencido
        FinanceModel::syncOverdueCuotas($this->pdo, $idSe > 0 ? $idSe : null, $userId);
        $stmtDebt = $this->pdo->prepare("SELECT COALESCE(SUM(monto_cuo), 0) FROM appcuotas WHERE id_u = ? AND estado_cuo = 'vencida'");
        $stmtDebt->execute([$userId]);
        $debt = (float)$stmtDebt->fetchColumn();

        $licStatus = strtolower((string)($lic['estado_lic'] ?? 'inactivo'));
        $licValidUntil = (string)($lic['fechavencimiento_lic'] ?? '');
        $licExpired = ($licValidUntil !== '' && $licValidUntil !== '0000-00-00' && strtotime($licValidUntil . ' 23:59:59') < time());
        $licActive = ($lic && $licStatus === 'activo' && !$licExpired);

        $userSuspended = ($user['id_eu'] == 3 || $user['qractivo_u'] === 'n' || $debt > 0 || $user['activo_u'] !== 'y');
        $isSuspended = $userSuspended || (!$licActive && (int)($user['id_ro'] ?? 0) !== 6);

        $suspensionReason = null;
        if ($userSuspended) {
            $suspensionReason = 'Acceso suspendido por mora administrativa.';
        } elseif (!$licActive && (int)($user['id_ro'] ?? 0) !== 6) {
            $suspensionReason = $licExpired
                ? 'La licencia del fraccionamiento ha vencido.'
                : 'La licencia del fraccionamiento se encuentra inactiva.';
        }

        return [
            'status' => $isSuspended ? 'SUSPENDED' : 'ACTIVE',
            'licensePlan' => $lic['plan_name'] ?? $lic['tipo_lic'] ?? 'Sin plan activo',
            'validUntil' => (!empty($lic['fechavencimiento_lic']) && $lic['fechavencimiento_lic'] !== '0000-00-00') ? $lic['fechavencimiento_lic'] : 'Sin vigencia',
            'canGenerateOwnQr' => ($user['qractivo_u'] === 'y' && !$isSuspended),
            'canInviteVisitors' => ($user['activo_u'] === 'y' && !$isSuspended),
            'suspensionReason' => $suspensionReason,
            'debtAmount' => $debt
        ];
    }

    /**
     * Garantiza máximo 1 ADMINISTRADOR local activo (id_ro = 4) por fraccionamiento (RN-01).
     */
    public static function assertSingleCommunityAdmin(PDO $pdo, int $idSe, int $excludeUserId = 0): void {
        if ($idSe <= 0) {
            return;
        }
        $sql = "
            SELECT u.id_u, u.nombre_u, u.apaterno_u, u.email_u
            FROM usuarios u
            INNER JOIN serviciosusuarios su ON u.id_u = su.id_u
            WHERE su.id_se = ? AND u.id_ro = 4 AND u.activo_u = 'y'
        ";
        $params = [$idSe];
        if ($excludeUserId > 0) {
            $sql .= " AND u.id_u <> ?";
            $params[] = $excludeUserId;
        }
        $sql .= " LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $existingAdmin = $stmt->fetch();
        if ($existingAdmin) {
            $name = trim("{$existingAdmin['nombre_u']} {$existingAdmin['apaterno_u']}");
            throw new RuntimeException(
                "Este fraccionamiento ya cuenta con un Administrador activo ({$name} · {$existingAdmin['email_u']}). Edita su cuenta o dalo de baja antes de asignar uno nuevo.",
                409
            );
        }
    }

    /**
     * Garantiza que siempre permanezca al menos 1 ADMINISTRADOR_GENERAL activo (id_ro = 6) en la plataforma (RN-01).
     */
    public static function assertAtLeastOneGeneralAdminRemains(PDO $pdo, int $removingUserId): void {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE id_ro = 6 AND activo_u = 'y' AND id_u <> ?");
        $stmt->execute([$removingUserId]);
        if ((int)$stmt->fetchColumn() < 1) {
            throw new InvalidArgumentException(
                'No puedes eliminar ni cambiar de rol al último Administrador General activo de la plataforma. Registra otro Administrador General primero.'
            );
        }
    }

    /**
     * Lista usuarios asignados a una comunidad (opcionalmente filtrados por rol y búsqueda).
     * Si $includeGeneralAdmins es true (solo Administrador General), incluye también las cuentas globales
     * ADMINISTRADOR_GENERAL (id_ro = 6) que no están atadas a serviciosusuarios.
     */
    public function listByCommunity(int $idSe, ?int $roleId = null, string $search = '', bool $includeGeneralAdmins = false): array {
        $this->requireConnection();
        $search = trim($search);

        if (!$includeGeneralAdmins && $roleId === 6) {
            return [];
        }

        $sql = "
            SELECT
                u.id_u, u.id_ro, u.id_eu, u.email_u, u.tokenqr_u, u.qractivo_u,
                u.nombre_u, u.apaterno_u, u.amaterno_u, u.sexo_u,
                u.telefonomovil_u, u.telefonocasa_u, u.colonia_u, u.calle_u,
                u.numero_u, u.numerointerior_u, u.fecharegistro_u,
                COALESCE(SUM(CASE WHEN c.estado_cuo = 'vencida' THEN c.monto_cuo ELSE 0 END), 0) AS debt_amount,
                COALESCE(SUM(CASE WHEN c.estado_cuo = 'vencida' THEN 1 ELSE 0 END), 0) AS months_due,
                MAX(p.fechapago_pag) AS last_payment_date
            FROM usuarios u
            LEFT JOIN serviciosusuarios su ON u.id_u = su.id_u
            LEFT JOIN appcuotas c ON u.id_u = c.id_u
            LEFT JOIN apppagos p ON u.id_u = p.id_u
            WHERE u.activo_u = 'y'
        ";
        $params = [];

        if ($roleId === 6) {
            $sql .= " AND u.id_ro = 6";
        } elseif ($roleId !== null) {
            $sql .= " AND su.id_se = :id_se AND u.id_ro = :id_ro";
            $params[':id_se'] = $idSe;
            $params[':id_ro'] = $roleId;
        } elseif ($includeGeneralAdmins) {
            $sql .= " AND ((su.id_se = :id_se AND u.id_ro IN (3, 4, 5)) OR u.id_ro = 6)";
            $params[':id_se'] = $idSe;
        } else {
            $sql .= " AND su.id_se = :id_se AND u.id_ro IN (3, 4, 5)";
            $params[':id_se'] = $idSe;
        }

        if ($search !== '') {
            $sql .= " AND (u.nombre_u LIKE :q1 OR u.apaterno_u LIKE :q2 OR u.email_u LIKE :q3 OR u.calle_u LIKE :q4 OR u.numero_u LIKE :q5)";
            $like = "%{$search}%";
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }

        $sql .= " GROUP BY u.id_u ORDER BY CASE WHEN u.id_ro = 6 THEN 0 ELSE u.id_ro END ASC, u.id_u DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        $roleLabels = [3 => 'GUARDIA', 4 => 'ADMINISTRADOR', 5 => 'RESIDENTE', 6 => 'ADMINISTRADOR_GENERAL'];
        $commId = ($idSe === 2) ? 'com_001' : (($idSe === 1) ? 'com_002' : (string)$idSe);

        return array_map(function (array $r) use ($roleLabels, $commId) {
            $fullName = trim("{$r['nombre_u']} {$r['apaterno_u']} {$r['amaterno_u']}");
            $unit = trim("{$r['calle_u']} {$r['numero_u']}" . (!empty($r['numerointerior_u']) ? "-{$r['numerointerior_u']}" : ''));
            $isAct = ((int)$r['id_eu'] === 1 && $r['qractivo_u'] === 'y');
            $roleIdRow = (int)$r['id_ro'];
            $isGeneral = ($roleIdRow === 6);

            return [
                'id' => (string)$r['id_u'],
                'email' => $r['email_u'],
                'name' => $fullName,
                'firstName' => $r['nombre_u'],
                'lastName' => $r['apaterno_u'],
                'secondLastName' => $r['amaterno_u'],
                'gender' => ($r['sexo_u'] === 'm' ? 'F' : 'M'),
                'phone' => $r['telefonomovil_u'] ?: ($r['telefonocasa_u'] ?: '+52 993 000 0000'),
                'role' => $roleLabels[$roleIdRow] ?? 'RESIDENTE',
                'communityId' => $isGeneral ? null : $commId,
                'zone' => $isGeneral ? 'Acceso Global' : ($r['colonia_u'] ?: 'General'),
                'street' => $r['calle_u'] ?? '',
                'number' => $r['numero_u'] ?? '',
                'interior' => $r['numerointerior_u'] ?? '',
                'unit' => $isGeneral ? 'Todos los Fraccionamientos' : ($unit ?: 'Sin unidad'),
                'qrCode' => $r['tokenqr_u'],
                'licenseStatus' => $isAct ? 'ACTIVE' : 'SUSPENDED',
                'debtAmount' => (float)$r['debt_amount'],
                'monthsDue' => (int)$r['months_due'],
                'lastPaymentDate' => !empty($r['last_payment_date']) ? substr($r['last_payment_date'], 0, 10) : 'Sin registro',
                'suspensionReason' => $isAct ? null : 'Acceso suspendido por mora administrativa.'
            ];
        }, $rows);
    }

    /**
     * Da de alta un nuevo usuario (Administrador, Guardia o Residente) y lo vincula a una comunidad
     */
    public function createUser(array $data, int $idSe, int $creatorId): array {
        $this->requireConnection();

        $roleMap = [
            'GUARDIA' => [3, 'HLX-GRD-'],
            'ADMINISTRADOR' => [4, 'HLX-ADM-'],
            'RESIDENTE' => [5, 'HLX-RES-'],
            'ADMINISTRADOR_GENERAL' => [6, 'HLX-ADG-'],
        ];
        $roleKey = strtoupper(trim((string)($data['role'] ?? '')));
        if (!isset($roleMap[$roleKey])) {
            throw new InvalidArgumentException('Rol inválido. Debe ser ADMINISTRADOR_GENERAL, ADMINISTRADOR, GUARDIA o RESIDENTE.');
        }
        [$roleId, $qrPrefix] = $roleMap[$roleKey];

        $email = strtolower(trim((string)($data['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Ingrese un correo electrónico válido.');
        }

        $password = (string)($data['password'] ?? '');
        if (strlen($password) < 6) {
            throw new InvalidArgumentException('La contraseña debe tener al menos 6 caracteres.');
        }

        $firstName = trim((string)($data['firstName'] ?? ''));
        $lastName = trim((string)($data['lastName'] ?? ''));
        $secondLastName = trim((string)($data['secondLastName'] ?? ''));
        if ($firstName === '' || $lastName === '') {
            throw new InvalidArgumentException('Nombre y apellido paterno son obligatorios.');
        }

        $genderIn = strtolower(trim((string)($data['gender'] ?? 'h')));
        $gender = in_array($genderIn, ['m', 'f', 'female', 'mujer'], true) ? 'm' : 'h';

        $phone = trim((string)($data['phone'] ?? ''));
        $zone = trim((string)($data['zone'] ?? ''));
        $street = trim((string)($data['street'] ?? ''));
        $number = trim((string)($data['number'] ?? ''));
        $interior = trim((string)($data['interior'] ?? ''));

        $stmtDup = $this->pdo->prepare("SELECT id_u FROM usuarios WHERE email_u = ? LIMIT 1");
        $stmtDup->execute([$email]);
        if ($stmtDup->fetch()) {
            throw new RuntimeException('Ya existe un usuario registrado con ese correo electrónico.', 409);
        }

        PlanModel::ensureSchema($this->pdo);
        $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $tokenQr = $qrPrefix . strtoupper(bin2hex(random_bytes(4)));

        $this->pdo->beginTransaction();
        try {
            if ($roleId === 4) {
                self::assertSingleCommunityAdmin($this->pdo, $idSe, 0);
            }
            LicenseModel::assertCommunityHasActivationSlot($this->pdo, $idSe, $roleId);

            $stmtIns = $this->pdo->prepare("
                INSERT INTO usuarios (
                    id_ro, id_eu, email_u, pasword_u, tokenqr_u, qractivo_u,
                    nombre_u, apaterno_u, amaterno_u, sexo_u, telefonomovil_u,
                    colonia_u, calle_u, numero_u, numerointerior_u, activo_u, fecharegistro_u
                ) VALUES (
                    ?, 1, ?, ?, ?, 'y',
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, 'y', NOW()
                )
            ");
            $stmtIns->execute([
                $roleId,
                $email,
                $passwordHash,
                $tokenQr,
                $firstName,
                $lastName,
                $secondLastName,
                $gender,
                $phone,
                $zone,
                $street,
                $number,
                $interior
            ]);
            $newUserId = (int)$this->pdo->lastInsertId();

            // ADMINISTRADOR_GENERAL (id_ro = 6) es global y no se vincula a serviciosusuarios
            if ($roleId !== 6 && $idSe > 0) {
                $stmtLink = $this->pdo->prepare("INSERT INTO serviciosusuarios (id_se, id_u, idalta_us) VALUES (?, ?, ?)");
                $stmtLink->execute([$idSe, $newUserId, $creatorId]);
                LicenseModel::syncCommunityActivations($this->pdo, $idSe);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        $fullName = trim("{$firstName} {$lastName} {$secondLastName}");
        $unit = trim("{$street} {$number}" . ($interior !== '' ? "-{$interior}" : ''));
        $isGeneral = ($roleId === 6);

        return [
            'id' => (string)$newUserId,
            'email' => $email,
            'name' => $fullName,
            'firstName' => $firstName,
            'lastName' => $lastName,
            'secondLastName' => $secondLastName,
            'gender' => ($gender === 'm' ? 'F' : 'M'),
            'phone' => $phone ?: '+52 993 000 0000',
            'role' => $roleKey,
            'communityId' => $isGeneral ? null : (($idSe === 2) ? 'com_001' : (($idSe === 1) ? 'com_002' : (string)$idSe)),
            'zone' => $isGeneral ? 'Acceso Global' : ($zone ?: 'General'),
            'street' => $street,
            'number' => $number,
            'interior' => $interior,
            'unit' => $isGeneral ? 'Todos los Fraccionamientos' : ($unit ?: 'Sin unidad'),
            'qrCode' => $tokenQr,
            'licenseStatus' => 'ACTIVE',
            'debtAmount' => 0.0,
            'monthsDue' => 0,
            'lastPaymentDate' => 'Sin registro',
            'suspensionReason' => null
        ];
    }

    /**
     * Actualiza los datos de un usuario existente y su asignación de comunidad
     */
    public function updateUser(int $userId, array $data, int $idSe, int $modifierId): array {
        $this->requireConnection();

        $existing = $this->findById($userId);
        if (!$existing) {
            throw new RuntimeException('Usuario no encontrado.', 404);
        }

        $roleMap = [
            'GUARDIA' => 3,
            'ADMINISTRADOR' => 4,
            'RESIDENTE' => 5,
            'ADMINISTRADOR_GENERAL' => 6,
        ];
        $roleKey = strtoupper(trim((string)($data['role'] ?? '')));
        if (!isset($roleMap[$roleKey])) {
            throw new InvalidArgumentException('Rol inválido. Debe ser ADMINISTRADOR_GENERAL, ADMINISTRADOR, GUARDIA o RESIDENTE.');
        }
        $roleId = $roleMap[$roleKey];

        $email = strtolower(trim((string)($data['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Ingrese un correo electrónico válido.');
        }

        $password = (string)($data['password'] ?? '');
        if ($password !== '' && strlen($password) < 6) {
            throw new InvalidArgumentException('Si cambia la contraseña, debe tener al menos 6 caracteres.');
        }

        $firstName = trim((string)($data['firstName'] ?? ''));
        $lastName = trim((string)($data['lastName'] ?? ''));
        $secondLastName = trim((string)($data['secondLastName'] ?? ''));
        if ($firstName === '' || $lastName === '') {
            throw new InvalidArgumentException('Nombre y apellido paterno son obligatorios.');
        }

        $genderIn = strtolower(trim((string)($data['gender'] ?? 'h')));
        $gender = in_array($genderIn, ['m', 'f', 'female', 'mujer'], true) ? 'm' : 'h';

        $phone = trim((string)($data['phone'] ?? ''));
        $zone = trim((string)($data['zone'] ?? ''));
        $street = trim((string)($data['street'] ?? ''));
        $number = trim((string)($data['number'] ?? ''));
        $interior = trim((string)($data['interior'] ?? ''));

        $stmtDup = $this->pdo->prepare("SELECT id_u FROM usuarios WHERE email_u = ? AND id_u <> ? LIMIT 1");
        $stmtDup->execute([$email, $userId]);
        if ($stmtDup->fetch()) {
            throw new RuntimeException('Ya existe otro usuario registrado con ese correo electrónico.', 409);
        }

        PlanModel::ensureSchema($this->pdo);
        $oldRoleId = (int)$existing['id_ro'];
        $oldServiceIds = $this->getServiceIds($userId);

        $this->pdo->beginTransaction();
        try {
            if ($oldRoleId === 6 && $roleId !== 6) {
                self::assertAtLeastOneGeneralAdminRemains($this->pdo, $userId);
            }
            if ($roleId === 4) {
                self::assertSingleCommunityAdmin($this->pdo, $idSe, $userId);
            }

            $alreadyResidentInTarget = ($oldRoleId === 5 && in_array($idSe, $oldServiceIds, true));
            if ($roleId === 5 && !$alreadyResidentInTarget) {
                LicenseModel::assertCommunityHasActivationSlot($this->pdo, $idSe, 5);
            } elseif ($roleId === 3 && !in_array($idSe, $oldServiceIds, true)) {
                LicenseModel::assertCommunityHasActivationSlot($this->pdo, $idSe, 3);
            }

            $sql = "
                UPDATE usuarios SET
                    id_ro = ?, email_u = ?, nombre_u = ?, apaterno_u = ?, amaterno_u = ?,
                    sexo_u = ?, telefonomovil_u = ?, colonia_u = ?, calle_u = ?,
                    numero_u = ?, numerointerior_u = ?
            ";
            $params = [
                $roleId, $email, $firstName, $lastName, $secondLastName,
                $gender, $phone, $zone, $street, $number, $interior
            ];

            if ($password !== '') {
                $sql .= ", pasword_u = ?";
                $params[] = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
            }

            $sql .= " WHERE id_u = ?";
            $params[] = $userId;

            $stmtUpd = $this->pdo->prepare($sql);
            $stmtUpd->execute($params);

            // ADMINISTRADOR_GENERAL es global (0 filas en serviciosusuarios); resto pertenece a 1 fraccionamiento
            $this->pdo->prepare("DELETE FROM serviciosusuarios WHERE id_u = ?")->execute([$userId]);
            if ($roleKey !== 'ADMINISTRADOR_GENERAL' && $idSe > 0) {
                $this->pdo->prepare("INSERT INTO serviciosusuarios (id_se, id_u, idalta_us) VALUES (?, ?, ?)")->execute([$idSe, $userId, $modifierId]);
            }

            $affectedServices = array_unique(array_filter(array_merge($oldServiceIds, [$idSe]), fn($v) => (int)$v > 0));
            foreach ($affectedServices as $seId) {
                LicenseModel::syncCommunityActivations($this->pdo, (int)$seId);
            }

            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        $fullName = trim("{$firstName} {$lastName} {$secondLastName}");
        $unit = trim("{$street} {$number}" . ($interior !== '' ? "-{$interior}" : ''));
        $isAct = ((int)$existing['id_eu'] === 1 && $existing['qractivo_u'] === 'y');
        $isGeneral = ($roleId === 6);

        return [
            'id' => (string)$userId,
            'email' => $email,
            'name' => $fullName,
            'firstName' => $firstName,
            'lastName' => $lastName,
            'secondLastName' => $secondLastName,
            'gender' => ($gender === 'm' ? 'F' : 'M'),
            'phone' => $phone ?: '+52 993 000 0000',
            'role' => $roleKey,
            'communityId' => $isGeneral ? null : (($idSe === 2) ? 'com_001' : (($idSe === 1) ? 'com_002' : (string)$idSe)),
            'zone' => $isGeneral ? 'Acceso Global' : ($zone ?: 'General'),
            'street' => $street,
            'number' => $number,
            'interior' => $interior,
            'unit' => $isGeneral ? 'Todos los Fraccionamientos' : ($unit ?: 'Sin unidad'),
            'qrCode' => $existing['tokenqr_u'],
            'licenseStatus' => $isAct ? 'ACTIVE' : 'SUSPENDED'
        ];
    }

    /**
     * Baja lógica de un usuario (conserva historial de pagos y accesos)
     */
    public function deleteUser(int $userId, int $actorId): void {
        $this->requireConnection();

        if ($userId === $actorId) {
            throw new InvalidArgumentException('No puedes eliminar tu propia cuenta mientras tienes la sesión activa.');
        }

        $existing = $this->findById($userId);
        if (!$existing) {
            throw new RuntimeException('Usuario no encontrado.', 404);
        }

        if ((int)$existing['id_ro'] === 6) {
            self::assertAtLeastOneGeneralAdminRemains($this->pdo, $userId);
        }

        $serviceIds = $this->getServiceIds($userId);
        $stmt = $this->pdo->prepare("UPDATE usuarios SET activo_u = 'n', qractivo_u = 'n' WHERE id_u = ?");
        $stmt->execute([$userId]);
        foreach ($serviceIds as $seId) {
            LicenseModel::syncCommunityActivations($this->pdo, (int)$seId);
        }
    }
}

