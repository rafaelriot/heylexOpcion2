<?php
// backend/models/EnrollmentCodeModel.php
declare(strict_types=1);

require_once __DIR__ . '/BaseModel.php';
require_once __DIR__ . '/LicenseModel.php';
require_once __DIR__ . '/UserModel.php';

class EnrollmentCodeModel extends BaseModel {
    /**
     * Obtiene códigos de enrolamiento generados
     */
    public function getCodes(int $limit, int $id_se): array {
        $stmt = $this->pdo->prepare("SELECT * FROM appinvitaciones WHERE id_se = :id_se ORDER BY id_inv DESC LIMIT :lim");
        $stmt->bindValue(':id_se', $id_se, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Genera un nuevo código de invitación/enrolamiento validando licencia y cupo del Plan.
     * - Para `residente` (INV-): exige licencia activa/vigente y que maxUses no supere los cupos libres del Plan.
     * - Para `administrador` (ADM-): permitido incluso antes de activar la licencia (para que el Admin entre a activarla).
     */
    public function createCode(int $id_se, int $id_uc, string $type = 'residente', int $maxUses = 10, int $days = 30): array {
        $this->requireConnection();
        $type = strtolower(trim($type));

        if ($type === 'residente') {
            $licenseModel = new LicenseModel();
            $licStatus = $licenseModel->getCommunityLicenseStatus($id_se);
            if (!$licStatus['isActive']) {
                throw new InvalidArgumentException(
                    'El fraccionamiento no tiene una licencia activa/vigente. Activa la licencia primero para generar códigos de invitación para residentes.'
                );
            }
            $available = (int)$licStatus['availableActivations'];
            $maxCap = (int)$licStatus['maxActivations'];
            $used = (int)$licStatus['currentActivations'];
            if ($available <= 0) {
                throw new InvalidArgumentException(
                    "El plan \"{$licStatus['plan']}\" alcanzó su límite fijo de {$maxCap} residentes ({$used}/{$maxCap}). Actualiza el plan para emitir nuevos códigos."
                );
            }
            if ($maxUses > $available) {
                throw new InvalidArgumentException(
                    "Los usos solicitados ({$maxUses}) exceden el cupo disponible en el plan \"{$licStatus['plan']}\" ({$available} disponibles de {$maxCap}). Reduce el número de usos a {$available} o menos."
                );
            }
        }

        if ($type === 'administrador') {
            UserModel::assertSingleCommunityAdmin($this->pdo, $id_se, 0);
            $maxUses = 1;
        }

        $prefix = ($type === 'administrador') ? 'ADM-' : 'INV-';
        $codeStr = $prefix . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $expiresAt = date('Y-m-d H:i:s', strtotime("+{$days} days"));

        $stmt = $this->pdo->prepare("
            INSERT INTO appinvitaciones (
                id_se, id_uc, tipo_inv, invitacion_inv,
                usosmaximos_inv, usosactuales_inv, fechacreacion_inv, fechavencimiento_inv, estado_inv
            ) VALUES (
                ?, ?, ?, ?,
                ?, 0, NOW(), ?, 'activo'
            )
        ");
        $stmt->execute([$id_se, $id_uc, $type, $codeStr, $maxUses, $expiresAt]);

        return [
            'id' => (int)$this->pdo->lastInsertId(),
            'code' => $codeStr,
            'expiresAt' => $expiresAt
        ];
    }

    /**
     * Revoca/desactiva un código de invitación (estado_inv = 'inactivo')
     */
    public function revokeCode(int $idInv, bool $isGeneralAdmin, int $adminSeId): void {
        $this->requireConnection();
        $stmt = $this->pdo->prepare("SELECT * FROM appinvitaciones WHERE id_inv = ? AND activo_inv = 'y' LIMIT 1");
        $stmt->execute([$idInv]);
        $inv = $stmt->fetch();
        if (!$inv) {
            throw new RuntimeException('Código de invitación no encontrado.', 404);
        }
        if (!$isGeneralAdmin) {
            if ((int)$inv['id_se'] !== $adminSeId) {
                throw new RuntimeException('No puedes revocar códigos de otro fraccionamiento.', 403);
            }
            if (strtolower((string)$inv['tipo_inv']) !== 'residente') {
                throw new RuntimeException('Solo el Administrador General puede revocar códigos de Administrador (ADM-).', 403);
            }
        }
        $this->pdo->prepare("UPDATE appinvitaciones SET estado_inv = 'inactivo' WHERE id_inv = ?")->execute([$idInv]);
    }

    /**
     * Canjea un código de enrolamiento: valida vigencia/usos, crea la cuenta y descuenta 1 uso
     */
    public function redeemCode(array $data): array {
        $this->requireConnection();

        $code = strtoupper(trim((string)($data['code'] ?? '')));
        if ($code === '') {
            throw new InvalidArgumentException('Ingresa tu código de invitación.');
        }

        $firstName = trim((string)($data['firstName'] ?? ''));
        $lastName = trim((string)($data['lastName'] ?? ''));
        if ($firstName === '' || $lastName === '') {
            throw new InvalidArgumentException('Nombre y apellido paterno son obligatorios.');
        }

        $email = strtolower(trim((string)($data['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Ingresa un correo electrónico válido.');
        }

        $password = (string)($data['password'] ?? '');
        if (strlen($password) < 6) {
            throw new InvalidArgumentException('La contraseña debe tener al menos 6 caracteres.');
        }

        $phone = trim((string)($data['phone'] ?? ''));
        $addressLine = trim((string)($data['address'] ?? ''));

        PlanModel::ensureSchema($this->pdo);
        $this->pdo->beginTransaction();
        try {
            $stmtInv = $this->pdo->prepare("
                SELECT * FROM appinvitaciones
                WHERE invitacion_inv = ? AND activo_inv = 'y'
                LIMIT 1 FOR UPDATE
            ");
            $stmtInv->execute([$code]);
            $inv = $stmtInv->fetch();

            if (!$inv) {
                throw new InvalidArgumentException('El código de invitación no existe o no es válido.');
            }
            if (strtolower((string)$inv['estado_inv']) !== 'activo') {
                throw new InvalidArgumentException('Este código de invitación ya no está activo.');
            }

            $expiresAt = (string)($inv['fechavencimiento_inv'] ?? '');
            if ($expiresAt !== '' && $expiresAt !== '0000-00-00' && $expiresAt !== '0000-00-00 00:00:00') {
                if (strtotime($expiresAt) < time()) {
                    $this->pdo->prepare("UPDATE appinvitaciones SET estado_inv = 'expirado' WHERE id_inv = ?")
                        ->execute([(int)$inv['id_inv']]);
                    throw new InvalidArgumentException('Este código de invitación ya expiró.');
                }
            }

            $maxUses = (int)$inv['usosmaximos_inv'];
            $used = (int)$inv['usosactuales_inv'];
            if ($maxUses > 0 && $used >= $maxUses) {
                $this->pdo->prepare("UPDATE appinvitaciones SET estado_inv = 'inactivo' WHERE id_inv = ?")
                    ->execute([(int)$inv['id_inv']]);
                throw new InvalidArgumentException('Este código de invitación alcanzó su límite de usos.');
            }

            $stmtDup = $this->pdo->prepare("SELECT id_u FROM usuarios WHERE email_u = ? LIMIT 1");
            $stmtDup->execute([$email]);
            if ($stmtDup->fetch()) {
                throw new RuntimeException('Ya existe una cuenta registrada con ese correo electrónico.', 409);
            }

            $invIdSe = (int)$inv['id_se'];
            $requestedIdSe = (int)($data['communityId'] ?? 0);
            if ($requestedIdSe > 0 && $invIdSe > 0 && $invIdSe !== $requestedIdSe) {
                throw new InvalidArgumentException('El código de invitación no pertenece al fraccionamiento seleccionado.');
            }
            $idSe = $invIdSe > 0 ? $invIdSe : $requestedIdSe;
            if ($idSe <= 0) {
                throw new InvalidArgumentException('Selecciona el fraccionamiento al que perteneces.');
            }
            $isAdminCode = strtolower((string)$inv['tipo_inv']) === 'administrador';
            $roleId = $isAdminCode ? 4 : 5;
            if ($roleId === 4) {
                UserModel::assertSingleCommunityAdmin($this->pdo, $idSe, 0);
            }
            LicenseModel::assertCommunityHasActivationSlot($this->pdo, $idSe, $roleId);
            $qrPrefix = $isAdminCode ? 'HLX-ADM-' : 'HLX-RES-';
            $tokenQr = $qrPrefix . strtoupper(bin2hex(random_bytes(4)));
            $passwordHash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

            $stmtUser = $this->pdo->prepare("
                INSERT INTO usuarios (
                    id_ro, id_eu, email_u, pasword_u, tokenqr_u, qractivo_u,
                    nombre_u, apaterno_u, amaterno_u, sexo_u, telefonomovil_u,
                    colonia_u, calle_u, numero_u, numerointerior_u, activo_u, fecharegistro_u
                ) VALUES (
                    ?, 1, ?, ?, ?, 'y',
                    ?, ?, '', 'h', ?,
                    '', ?, '', '', 'y', NOW()
                )
            ");
            $stmtUser->execute([
                $roleId,
                $email,
                $passwordHash,
                $tokenQr,
                $firstName,
                $lastName,
                $phone,
                $addressLine
            ]);
            $newUserId = (int)$this->pdo->lastInsertId();

            $this->pdo->prepare("INSERT INTO serviciosusuarios (id_se, id_u, idalta_us) VALUES (?, ?, ?)")
                ->execute([$idSe, $newUserId, (int)($inv['id_uc'] ?? 0)]);

            $newUsed = $used + 1;
            $newStatus = ($maxUses > 0 && $newUsed >= $maxUses) ? 'inactivo' : 'activo';
            $this->pdo->prepare("UPDATE appinvitaciones SET usosactuales_inv = ?, estado_inv = ? WHERE id_inv = ?")
                ->execute([$newUsed, $newStatus, (int)$inv['id_inv']]);

            LicenseModel::syncCommunityActivations($this->pdo, $idSe);

            $this->pdo->commit();

            $stmtRead = $this->pdo->prepare("SELECT * FROM usuarios WHERE id_u = ? LIMIT 1");
            $stmtRead->execute([$newUserId]);
            $userRow = $stmtRead->fetch();

            return [
                'user' => $userRow,
                'id_se' => $idSe
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}

