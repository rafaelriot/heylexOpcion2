<?php
// backend/controllers/UserController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../models/AuditModel.php';

class UserController extends BaseController {
    private UserModel $userModel;

    public function __construct() {
        $this->userModel = new UserModel();
    }

    private function parseRequestedSe(mixed $rawComm): ?int {
        if ($rawComm === 'com_001') {
            return 2;
        }
        if ($rawComm === 'com_002') {
            return 1;
        }
        if (is_numeric($rawComm) && (int)$rawComm > 0) {
            return (int)$rawComm;
        }
        return null;
    }

    private function assertCanManageUser(int $targetUserId): void {
        $services = $this->userModel->getServiceIds($targetUserId);
        if ($services && !array_filter($services, fn(int $id) => $this->canAccessCommunity($id))) {
            Response::error('El usuario no pertenece a una comunidad bajo su administración.', 403);
        }
        if (!$this->isGeneralAdmin()) {
            $target = $this->userModel->findById($targetUserId);
            if ($target && !in_array((int)$target['id_ro'], [self::ROLE_RESIDENT, self::ROLE_ADMIN], true)) {
                Response::error('Solo el Administrador General puede editar o eliminar cuentas de Guardia o Administrador General.', 403);
            }
        }
    }

    /**
     * Endpoint /users: GET lista, POST crea, PUT/PATCH edita, DELETE da de baja lógica
     */
    public function users(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            $idSe = $this->resolveCommunityId($this->requestedCommunityId());
            $roleParam = strtoupper(trim($this->getQueryString('role', 'ALL')));
            $search = $this->getQueryString('search', '');

            $roleMap = [
                'GUARDIA' => self::ROLE_GUARD,
                'ADMINISTRADOR' => self::ROLE_ADMIN,
                'RESIDENTE' => self::ROLE_RESIDENT,
                'ADMINISTRADOR_GENERAL' => self::ROLE_ADMIN_GENERAL,
            ];
            $roleId = $roleMap[$roleParam] ?? null;

            $users = $this->userModel->listByCommunity($idSe, $roleId, $search, $this->isGeneralAdmin());
            Response::success(['users' => $users]);
        } elseif ($method === 'POST') {
            $input = $this->getJsonInput();
            $requestedRole = strtoupper(trim((string)($input['role'] ?? 'RESIDENTE')));
            if (!$this->isGeneralAdmin() && !in_array($requestedRole, ['RESIDENTE', 'ADMINISTRADOR'], true)) {
                Response::error('Solo el Administrador General puede crear cuentas de Guardia o Administrador General. Puedes registrar Residentes o Administradores locales de tu fraccionamiento.', 403);
            }
            $idSe = ($requestedRole === 'ADMINISTRADOR_GENERAL')
                ? 0
                : $this->resolveCommunityId($this->parseRequestedSe($input['communityId'] ?? null));

            try {
                $user = $this->userModel->createUser($input, $idSe, $this->authUserId());
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = $e->getCode() === 409 ? 409 : 400;
                Response::error($e->getMessage(), $code);
            }

            AuditModel::record(
                $idSe,
                $this->authUserId(),
                $this->authRole(),
                'usuarios',
                'create_user',
                (string)($user['id'] ?? ''),
                "Alta de usuario {$user['name']} ({$user['role']})",
                ['email' => $user['email'] ?? '', 'role' => $user['role'] ?? '']
            );
            Response::success(['user' => $user], 'Usuario registrado exitosamente.');
        } elseif ($method === 'PUT' || $method === 'PATCH') {
            $input = $this->getJsonInput();
            $requestedRole = strtoupper(trim((string)($input['role'] ?? 'RESIDENTE')));
            if (!$this->isGeneralAdmin() && !in_array($requestedRole, ['RESIDENTE', 'ADMINISTRADOR'], true)) {
                Response::error('Solo el Administrador General puede asignar rol de Guardia o Administrador General.', 403);
            }
            $userId = (int)($input['id'] ?? $this->getQueryInt('id', 0));
            if ($userId <= 0) {
                Response::error('ID de usuario inválido.', 400);
            }

            $this->assertCanManageUser($userId);
            $idSe = ($requestedRole === 'ADMINISTRADOR_GENERAL')
                ? 0
                : $this->resolveCommunityId($this->parseRequestedSe($input['communityId'] ?? null));

            try {
                $user = $this->userModel->updateUser($userId, $input, $idSe, $this->authUserId());
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = in_array($e->getCode(), [404, 409], true) ? $e->getCode() : 400;
                Response::error($e->getMessage(), $code);
            }

            AuditModel::record(
                $idSe,
                $this->authUserId(),
                $this->authRole(),
                'usuarios',
                'update_user',
                (string)$userId,
                "Actualización de usuario {$user['name']} ({$user['role']})",
                ['email' => $user['email'] ?? '', 'role' => $user['role'] ?? '']
            );
            Response::success(['user' => $user], 'Usuario actualizado exitosamente.');
        } elseif ($method === 'DELETE') {
            $input = $this->getJsonInput();
            $userId = (int)($this->getQueryInt('id', 0) ?: ($input['id'] ?? 0));
            if ($userId <= 0) {
                Response::error('ID de usuario inválido.', 400);
            }

            $this->assertCanManageUser($userId);

            try {
                $this->userModel->deleteUser($userId, $this->authUserId());
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = $e->getCode() === 404 ? 404 : 400;
                Response::error($e->getMessage(), $code);
            }

            AuditModel::record(
                (int)($this->auth['id_se'] ?? 0),
                $this->authUserId(),
                $this->authRole(),
                'usuarios',
                'delete_user',
                (string)$userId,
                "Baja lógica de usuario #{$userId} y revocación de sesión"
            );
            Response::success(['deletedId' => $userId], 'Usuario eliminado exitosamente.');
        } else {
            Response::error('Method Not Allowed', 405);
        }
    }
}
