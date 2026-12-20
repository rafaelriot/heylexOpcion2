<?php
// backend/controllers/AuthController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../models/CommunityModel.php';
require_once __DIR__ . '/../models/LicenseModel.php';
require_once __DIR__ . '/../models/AuthSecurityModel.php';
require_once __DIR__ . '/../models/AuditModel.php';
require_once __DIR__ . '/../utils/JWT.php';

class AuthController extends BaseController {
    private UserModel $userModel;
    private CommunityModel $communityModel;
    private LicenseModel $licenseModel;

    public function __construct() {
        $this->userModel = new UserModel();
        $this->communityModel = new CommunityModel();
        $this->licenseModel = new LicenseModel();
    }

    /**
     * Endpoint de salud y diagnóstico del servidor
     */
    public function status(): void {
        require_once __DIR__ . '/../config/env.php';
        require_once __DIR__ . '/../utils/PaymentGatewayService.php';
        $dbConnected = $this->userModel->isConnected();
        $envSecret = heylex_env('HEYLEX_JWT_SECRET');
        $tablesOk = false;

        if ($dbConnected) {
            try {
                $pdo = Database::getConnection();
                if ($pdo) {
                    $pdo->query("SELECT 1 FROM usuarios LIMIT 1");
                    $pdo->query("SELECT 1 FROM servicios LIMIT 1");
                    $pdo->query("SELECT 1 FROM applicencias LIMIT 1");
                    $pdo->query("SELECT 1 FROM appcuotas LIMIT 1");
                    $tablesOk = true;
                }
            } catch (Throwable $e) {
                $tablesOk = false;
            }
        }

        Response::success([
            'database_connected' => $dbConnected,
            'env_source' => heylex_env_source(),
            'env_local_exists' => is_file(__DIR__ . '/../config/env.local.php'),
            'env_parent_exists' => is_file(dirname(__DIR__, 3) . '/heylex.env.php'),
            'db_name_configured' => Database::getConfiguredDbName(),
            'db_error' => $dbConnected ? null : Database::getLastError(),
            'jwt_secret_configured' => is_string($envSecret) && strlen($envSecret) >= 32,
            'tables_ok' => $tablesOk,
            'payment_gateway' => PaymentGatewayService::getConfigDiagnostics(),
            'php_version' => PHP_VERSION,
            'api_version_build' => '2026-12-19-v16',
            'server_time' => date('Y-m-d H:i:s'),
            'app' => 'HEYLEX Security Platform API',
            'version' => '2.0.0-OOP',
            'security_standard' => 'SEGURIDAD DE NIVEL BANCARIO'
        ]);
    }

    /**
     * Autenticación con verificación Bancaria (Bcrypt / Argon2 / MD5 legacy transitorio)
     */
    public function login(): void {
        $this->requireMethod('POST');
        $input = $this->getJsonInput();
        $email = trim($input['email'] ?? '');
        $password = trim($input['password'] ?? '');

        if (empty($email) || empty($password)) {
            Response::error('Debe ingresar correo y contraseña.', 400);
        }

        $authSec = new AuthSecurityModel();
        try {
            $authSec->assertLoginNotRateLimited($email);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), $e->getCode() === 429 ? 429 : 400);
        }

        $user = $this->userModel->findByEmail($email);
        if (!$user) {
            $authSec->recordFailedLogin($email);
            Response::error('Usuario o contraseña incorrectos.', 401);
        }

        if (!$this->userModel->verifyAndRehashPassword($user, $password)) {
            $authSec->recordFailedLogin($email);
            Response::error('Usuario o contraseña incorrectos.', 401);
        }

        $authSec->clearFailedLogins($email);

        $isGeneralAdmin = ((int)$user['id_ro'] === BaseController::ROLE_ADMIN_GENERAL);

        // Obtener asignación de servicio y comunidad (Admin General no está ligado a inmueble ni licencia residencial)
        $su = $isGeneralAdmin ? ['id_se' => 0] : $this->userModel->getAssignment((int)$user['id_u']);
        $id_se = $isGeneralAdmin ? 0 : (int)($su['id_se'] ?? 2);
        $communityData = $isGeneralAdmin ? null : $this->communityModel->getCommunity($id_se);

        $unitDisplay = trim("{$user['calle_u']} {$user['numero_u']}" . (!empty($user['numerointerior_u']) ? "-{$user['numerointerior_u']}" : ''));
        if (empty($unitDisplay)) $unitDisplay = 'Casa 42-B';
        $zoneDisplay = !empty($user['colonia_u']) ? $user['colonia_u'] : 'Privada Los Robles';

        // Detalles dinámicos de membresía (null para Admin General)
        $membership = $isGeneralAdmin ? null : $this->userModel->getMembershipDetails((int)$user['id_u'], $id_se, $user);

        $token = JWT::generate([
            'id_u' => (int)$user['id_u'],
            'email' => $user['email_u'],
            'role' => (int)$user['id_ro'],
            'id_se' => $id_se,
            'tv' => (int)($user['token_version_u'] ?? 1)
        ]);

        $communityLicense = $isGeneralAdmin ? null : $this->licenseModel->getCommunityLicenseStatus($id_se);

        $userData = [
            'id' => (int)$user['id_u'],
            'name' => trim("{$user['nombre_u']} {$user['apaterno_u']} {$user['amaterno_u']}"),
            'email' => $user['email_u'],
            'role' => ($user['id_ro'] == 6 ? 'ADMINISTRADOR_GENERAL' : ($user['id_ro'] == 4 ? 'ADMINISTRADOR' : ($user['id_ro'] == 3 ? 'GUARDIA' : 'RESIDENTE'))),
            'gender' => ($user['sexo_u'] === 'm' ? 'female' : 'male'),
            'unit' => $isGeneralAdmin ? null : $unitDisplay,
            'qrCode' => $isGeneralAdmin ? null : $user['tokenqr_u'],
            'phone' => $user['telefonomovil_u'] ?: ($user['telefonocasa_u'] ?: '+52 993 123 4567'),
            'community' => $isGeneralAdmin ? null : [
                'id' => $communityData['id'],
                'name' => $communityData['name'],
                'address' => $communityData['address'],
                'zone' => $zoneDisplay,
                'unit' => $unitDisplay
            ],
            'communityLicense' => $communityLicense,
            'membership' => $isGeneralAdmin ? null : [
                'status' => $membership['status'],
                'licensePlan' => $membership['licensePlan'],
                'validUntil' => $membership['validUntil'],
                'canGenerateOwnQr' => $membership['canGenerateOwnQr'],
                'canInviteVisitors' => $membership['canInviteVisitors'],
                'suspensionReason' => $membership['suspensionReason'],
                'debtAmount' => $membership['debtAmount']
            ]
        ];

        Response::success([
            'token' => $token,
            'expiresIn' => JWT::defaultTtl(),
            'user' => $userData
        ], 'Inicio de sesión exitoso');
    }

    /**
     * Genera un pase QR dinámico para el usuario autenticado, validando en BD que no tenga adeudos vencidos
     * ni licencia inactiva.
     */
    public function generateResidentPass(): void {
        $this->requireMethod('POST');
        $userId = $this->authUserId();
        $user = $this->userModel->findById($userId);
        if (!$user) {
            Response::error('Usuario no encontrado o inactivo.', 404);
        }

        $su = $this->userModel->getAssignment($userId);
        $idSe = (int)($su['id_se'] ?? 2);
        $membership = $this->userModel->getMembershipDetails($userId, $idSe, $user);

        if ($membership['status'] !== 'ACTIVE' || !$membership['canGenerateOwnQr']) {
            $reason = $membership['suspensionReason'] ?? 'Tu cuenta o fraccionamiento no tiene permiso para generar pases QR.';
            Response::error($reason, 403, [
                'debtAmount' => $membership['debtAmount'],
                'status' => $membership['status']
            ]);
        }

        $token = !empty($user['tokenqr_u'])
            ? $user['tokenqr_u']
            : ('HLX-RES-' . str_pad((string)$userId, 5, '0', STR_PAD_LEFT));
        $expiresAt = time() + 180;
        $qrPayload = "HLX-RES|{$userId}|{$token}|{$expiresAt}";

        Response::success([
            'qrPayload' => $qrPayload,
            'token' => $token,
            'validUntil' => date('c', $expiresAt),
            'expiresInSeconds' => 180
        ]);
    }

    /**
     * Endpoint /change_password: POST cambia la contraseña del usuario autenticado
     */
    public function changePassword(): void {
        $this->requireMethod('POST');
        $input = $this->getJsonInput();
        $currentPassword = (string)($input['currentPassword'] ?? '');
        $newPassword = (string)($input['newPassword'] ?? '');

        if ($currentPassword === '' || $newPassword === '') {
            Response::error('Debes ingresar tu contraseña actual y la nueva contraseña.', 400);
        }

        try {
            $newTv = $this->userModel->changePassword($this->authUserId(), $currentPassword, $newPassword);
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (RuntimeException $e) {
            $code = in_array($e->getCode(), [401, 404], true) ? $e->getCode() : 400;
            Response::error($e->getMessage(), $code);
        }

        // Emitir nuevo JWT con token_version actualizada para mantener la sesión actual y revocar las anteriores
        $newToken = JWT::generate([
            'id_u'  => $this->authUserId(),
            'email' => (string)($this->auth['email'] ?? ''),
            'role'  => $this->authRole(),
            'id_se' => (int)($this->auth['id_se'] ?? 0),
            'tv'    => $newTv,
        ]);

        AuditModel::record(
            (int)($this->auth['id_se'] ?? 0),
            $this->authUserId(),
            $this->authRole(),
            'seguridad',
            'change_password',
            (string)$this->authUserId(),
            'Cambio de contraseña y revocación de sesiones previas'
        );

        Response::success(['token' => $newToken], 'Contraseña actualizada exitosamente. Las demás sesiones han sido cerradas.');
    }

    /**
     * Endpoint público POST ?action=request_password_reset: solicita código temporal de recuperación (15 min)
     */
    public function requestPasswordReset(): void {
        $this->requireMethod('POST');
        $input = $this->getJsonInput();
        $email = trim((string)($input['email'] ?? ''));

        try {
            $authSec = new AuthSecurityModel();
            $res = $authSec->createPasswordReset($email);
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (RuntimeException $e) {
            $code = $e->getCode() === 429 ? 429 : 400;
            Response::error($e->getMessage(), $code);
        }

        $payload = [
            'expiresInMinutes' => $res['expiresInMinutes'] ?? 15,
            'mailDispatched'   => (bool)($res['sent'] ?? false),
        ];
        if (!empty($res['devCode'])) {
            $payload['devResetCode'] = $res['devCode'];
        }

        Response::success(
            $payload,
            'Si el correo está registrado en HEYLEX, recibirás un código temporal válido por 15 minutos.'
        );
    }

    /**
     * Endpoint público POST ?action=reset_password: aplica nueva contraseña validando código temporal
     */
    public function resetPassword(): void {
        $this->requireMethod('POST');
        $input = $this->getJsonInput();
        $email = trim((string)($input['email'] ?? ''));
        $code = trim((string)($input['code'] ?? ''));
        $newPassword = (string)($input['newPassword'] ?? '');

        try {
            $authSec = new AuthSecurityModel();
            $userId = $authSec->consumePasswordReset($email, $code, $newPassword);
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (RuntimeException $e) {
            Response::error($e->getMessage(), 400);
        }

        AuditModel::record(
            0,
            $userId,
            0,
            'seguridad',
            'reset_password',
            (string)$userId,
            "Restablecimiento de contraseña completado para {$email}"
        );

        Response::success([], 'Tu contraseña se actualizó correctamente. Ya puedes iniciar sesión con tu nueva clave.');
    }

    /**
     * Endpoint /my_profile: GET/PUT actualiza datos de contacto del usuario autenticado
     */
    public function myProfile(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $userId = $this->authUserId();

        if ($method === 'GET') {
            $u = $this->userModel->findById($userId);
            if (!$u) {
                Response::error('Usuario no encontrado.', 404);
            }
            $isGeneralAdmin = ((int)$u['id_ro'] === BaseController::ROLE_ADMIN_GENERAL);
            if ($isGeneralAdmin) {
                $membership = null;
                $communityLicense = null;
            } else {
                $su = $this->userModel->getAssignment((int)$u['id_u']);
                $id_se = (int)($su['id_se'] ?? 2);
                // Auto-sanear qractivo_u='y' si el residente ya quedó con id_eu=1 y 0 cuotas vencidas
                if ((int)$u['id_ro'] === BaseController::ROLE_RESIDENT && (int)$u['id_eu'] === 1 && ($u['qractivo_u'] ?? 'n') !== 'y') {
                    $membershipPre = $this->userModel->getMembershipDetails((int)$u['id_u'], $id_se, $u);
                    if ((float)($membershipPre['debtAmount'] ?? 0) <= 0) {
                        Database::getConnection()->prepare("UPDATE usuarios SET qractivo_u = 'y' WHERE id_u = ?")->execute([(int)$u['id_u']]);
                        $u['qractivo_u'] = 'y';
                    }
                }
                $membership = $this->userModel->getMembershipDetails((int)$u['id_u'], $id_se, $u);
                $communityLicense = $this->licenseModel->getCommunityLicenseStatus($id_se);
            }

            Response::success([
                'profile' => [
                    'id' => (int)$u['id_u'],
                    'email' => $u['email_u'],
                    'name' => trim("{$u['nombre_u']} {$u['apaterno_u']} {$u['amaterno_u']}"),
                    'firstName' => $u['nombre_u'],
                    'lastName' => $u['apaterno_u'],
                    'secondLastName' => $u['amaterno_u'],
                    'phone' => $u['telefonomovil_u'] ?: ($u['telefonocasa_u'] ?: '')
                ],
                'membership' => $membership,
                'communityLicense' => $communityLicense
            ]);
        } elseif ($method === 'PUT' || $method === 'PATCH' || $method === 'POST') {
            $input = $this->getJsonInput();
            try {
                $profile = $this->userModel->updateProfile($userId, $input);
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = $e->getCode() === 404 ? 404 : 400;
                Response::error($e->getMessage(), $code);
            }
            Response::success(['profile' => $profile], 'Perfil actualizado correctamente.');
        } else {
            Response::error('Method Not Allowed', 405);
        }
    }
}
