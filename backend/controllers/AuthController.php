<?php
// backend/controllers/AuthController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../models/CommunityModel.php';
require_once __DIR__ . '/../models/LicenseModel.php';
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
            'php_version' => PHP_VERSION,
            'api_version_build' => '2026-11-27-v15',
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

        $user = $this->userModel->findByEmail($email);
        if (!$user) {
            Response::error('Usuario o contraseña incorrectos.', 401);
        }

        if (!$this->userModel->verifyAndRehashPassword($user, $password)) {
            Response::error('Usuario o contraseña incorrectos.', 401);
        }

        // Obtener asignación de servicio y comunidad
        $su = $this->userModel->getAssignment((int)$user['id_u']);
        $id_se = (int)($su['id_se'] ?? 2);
        $communityData = $this->communityModel->getCommunity($id_se);

        $unitDisplay = trim("{$user['calle_u']} {$user['numero_u']}" . (!empty($user['numerointerior_u']) ? "-{$user['numerointerior_u']}" : ''));
        if (empty($unitDisplay)) $unitDisplay = 'Casa 42-B';
        $zoneDisplay = !empty($user['colonia_u']) ? $user['colonia_u'] : 'Privada Los Robles';

        // Detalles dinámicos de membresía
        $membership = $this->userModel->getMembershipDetails((int)$user['id_u'], $id_se, $user);

        $token = JWT::generate([
            'id_u' => (int)$user['id_u'],
            'email' => $user['email_u'],
            'role' => (int)$user['id_ro'],
            'id_se' => $id_se
        ]);

        $isGeneralAdmin = ((int)$user['id_ro'] === BaseController::ROLE_ADMIN_GENERAL);
        $communityLicense = $isGeneralAdmin ? null : $this->licenseModel->getCommunityLicenseStatus($id_se);

        $userData = [
            'id' => (int)$user['id_u'],
            'name' => trim("{$user['nombre_u']} {$user['apaterno_u']} {$user['amaterno_u']}"),
            'email' => $user['email_u'],
            'role' => ($user['id_ro'] == 6 ? 'ADMINISTRADOR_GENERAL' : ($user['id_ro'] == 4 ? 'ADMINISTRADOR' : ($user['id_ro'] == 3 ? 'GUARDIA' : 'RESIDENTE'))),
            'gender' => ($user['sexo_u'] === 'm' ? 'female' : 'male'),
            'unit' => $isGeneralAdmin ? 'Corporativo' : $unitDisplay,
            'qrCode' => $user['tokenqr_u'],
            'phone' => $user['telefonomovil_u'] ?: ($user['telefonocasa_u'] ?: '+52 993 123 4567'),
            'community' => $isGeneralAdmin ? null : [
                'id' => $communityData['id'],
                'name' => $communityData['name'],
                'address' => $communityData['address'],
                'zone' => $zoneDisplay,
                'unit' => $unitDisplay
            ],
            'communityLicense' => $communityLicense,
            'membership' => [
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
}
