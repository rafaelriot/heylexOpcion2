<?php
// backend/Router.php
declare(strict_types=1);

require_once __DIR__ . '/utils/Response.php';

// Controllers
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/ResidentController.php';
require_once __DIR__ . '/controllers/AccessLogController.php';
require_once __DIR__ . '/controllers/VisitController.php';
require_once __DIR__ . '/controllers/EnrollmentController.php';
require_once __DIR__ . '/controllers/FinanceController.php';
require_once __DIR__ . '/controllers/CommunityController.php';
require_once __DIR__ . '/controllers/ComunicadoController.php';
require_once __DIR__ . '/controllers/AmenidadController.php';
require_once __DIR__ . '/controllers/GuardController.php';
require_once __DIR__ . '/controllers/UserController.php';
require_once __DIR__ . '/controllers/LicenseController.php';
require_once __DIR__ . '/controllers/PlanController.php';
require_once __DIR__ . '/controllers/LeadController.php';
require_once __DIR__ . '/controllers/PaymentController.php';
require_once __DIR__ . '/controllers/AuditController.php';
require_once __DIR__ . '/controllers/ReservationController.php';
require_once __DIR__ . '/controllers/VehicleController.php';
require_once __DIR__ . '/controllers/IncidentController.php';
require_once __DIR__ . '/controllers/NotificationController.php';

class Router {
    /** Marca de ruta pública (no requiere JWT) */
    private const PUBLIC = null;
    /** Cualquier usuario autenticado */
    private const ANY = [];

    /**
     * action => [Controller, método, roles permitidos | PUBLIC | ANY]
     * @var array<string, array{0: string, 1: string, 2: ?array}>
     */
    private array $routes = [];

    public function __construct() {
        $this->registerRoutes();
    }

    private function registerRoutes(): void {
        $admin    = [BaseController::ROLE_ADMIN, BaseController::ROLE_ADMIN_GENERAL];
        $guard    = BaseController::ROLE_GUARD;
        $resident = BaseController::ROLE_RESIDENT;

        $this->routes = [
            'status'                 => [AuthController::class, 'status', self::PUBLIC],
            'login'                  => [AuthController::class, 'login', self::PUBLIC],
            'request_password_reset' => [AuthController::class, 'requestPasswordReset', self::PUBLIC],
            'reset_password'         => [AuthController::class, 'resetPassword', self::PUBLIC],
            'public_communities'     => [CommunityController::class, 'publicList', self::PUBLIC],
            'redeem_code'            => [EnrollmentController::class, 'redeem', self::PUBLIC],

            'residents'              => [ResidentController::class, 'list', $admin],
            'update_resident_status' => [ResidentController::class, 'updateStatus', $admin],
            'users'                  => [UserController::class, 'users', $admin],

            'access_logs'            => [AccessLogController::class, 'list', [...$admin, $guard]],

            // GET: residente (propias) / guardia / admin; POST: residente / admin (validado en el controlador)
            'invitations'            => [VisitController::class, 'invitations', [...$admin, $guard, $resident]],
            'all_visits'             => [VisitController::class, 'allVisits', [...$admin, $guard]],

            'enrollment_codes'       => [EnrollmentController::class, 'codes', $admin],

            // GET: residente (propias) / admin; POST: solo admin (validado en el controlador)
            'cuotas'                 => [FinanceController::class, 'cuotas', [...$admin, $resident]],
            'pagos'                  => [FinanceController::class, 'pagos', [...$admin, $resident]],
            'register_payment'       => [FinanceController::class, 'registerPayment', $admin],
            'upload_payment_proof'   => [FinanceController::class, 'uploadPaymentProof', [...$admin, $resident]],
            'review_payment_proof'   => [FinanceController::class, 'reviewPaymentProof', $admin],
            'payment_proof_file'     => [FinanceController::class, 'paymentProofFile', [...$admin, $resident]],
            'finance_metrics'        => [FinanceController::class, 'metrics', $admin],
            'finance_history'        => [FinanceController::class, 'history', $admin],
            'generate_monthly_cuotas'=> [FinanceController::class, 'generateMonthlyCuotas', $admin],
            'audit_logs'             => [AuditController::class, 'list', $admin],
            'notifications'          => [NotificationController::class, 'notifications', self::ANY],
            'test_smtp'              => [NotificationController::class, 'testSmtp', $admin],

            'community_info'         => [CommunityController::class, 'info', self::ANY],
            'community_bank_info'    => [CommunityController::class, 'bankInfo', self::ANY],
            'communities'            => [CommunityController::class, 'communities', $admin],
            'plans'                  => [PlanController::class, 'plans', [BaseController::ROLE_ADMIN_GENERAL]],
            'public_plans'           => [PaymentController::class, 'publicPlans', $admin],
            'create_payment_intent'  => [PaymentController::class, 'createPaymentIntent', self::ANY],
            'create_checkout'        => [PaymentController::class, 'createCheckout', self::ANY],
            'checkout_status'        => [PaymentController::class, 'checkoutStatus', self::ANY],
            'sandbox_confirm_checkout' => [PaymentController::class, 'sandboxConfirm', self::ANY],
            'payment_webhook'        => [PaymentController::class, 'webhook', self::PUBLIC],
            'licenses'               => [LicenseController::class, 'licenses', [BaseController::ROLE_ADMIN_GENERAL]],
            'activate_license'       => [LicenseController::class, 'activate', $admin],
            'generate_resident_pass' => [AuthController::class, 'generateResidentPass', self::ANY],
            'change_password'        => [AuthController::class, 'changePassword', self::ANY],
            'my_profile'             => [AuthController::class, 'myProfile', self::ANY],
            'leads'                  => [LeadController::class, 'leads', self::PUBLIC],

            'comunicados'            => [ComunicadoController::class, 'list', self::ANY],
            'amenidades'             => [AmenidadController::class, 'list', self::ANY],
            'reservations'           => [ReservationController::class, 'reservations', [...$admin, $resident]],
            'vehicles'               => [VehicleController::class, 'vehicles', [...$admin, $guard, $resident]],
            'incidents'              => [IncidentController::class, 'incidents', [...$admin, $guard, $resident]],

            // Caseta y control de acceso operativo (Guardia y Admin)
            'verify_qr_link'         => [GuardController::class, 'verifyQrLink', self::PUBLIC],
            'verify_pass'            => [GuardController::class, 'verifyPass', [...$admin, $guard]],
            'record_access'          => [GuardController::class, 'recordAccess', [...$admin, $guard]],
            'register_delivery'      => [GuardController::class, 'registerDelivery', [...$admin, $guard]],
            'guard_visits'           => [GuardController::class, 'todayVisits', [...$admin, $guard]]
        ];
    }

    /**
     * Despacha la solicitud actual al controlador y método correspondiente
     */
    public function dispatch(): void {
        // Manejo de preflight CORS OPTIONS
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
            Response::json(['status' => 'ok']);
        }

        $action = trim((string)($_GET['action'] ?? ''));

        if ($action === '' || !isset($this->routes[$action])) {
            Response::error('Acción no reconocida en la API.', 404);
        }

        [$controllerClass, $method, $roles] = $this->routes[$action];

        try {
            $controller = new $controllerClass();
            if ($roles !== self::PUBLIC) {
                $controller->authenticate($roles);

                // Bloqueo en servidor para Admin Local / Guardia con licencia inactiva en toda acción de escritura u operación
                $httpMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
                $licenseExemptActions = [
                    'activate_license',
                    'change_password',
                    'my_profile',
                    'notifications',
                    'create_payment_intent',
                    'create_checkout',
                    'checkout_status',
                    'sandbox_confirm_checkout',
                    'public_plans'
                ];
                if (in_array($httpMethod, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !in_array($action, $licenseExemptActions, true)) {
                    $controller->assertCommunityLicenseActive();
                }
            }
            $controller->$method();
        } catch (Throwable $e) {
            // El detalle se registra en el log del servidor, nunca se expone al cliente
            error_log(sprintf('[HEYLEX API] action=%s %s: %s in %s:%d', $action, get_class($e), $e->getMessage(), $e->getFile(), $e->getLine()));
            if ($e->getMessage() === 'Base de datos no disponible.') {
                $dbErr = class_exists('Database') ? Database::getLastError() : null;
                $envSource = function_exists('heylex_env_source') ? heylex_env_source() : 'unknown';
                $dbName = class_exists('Database') ? Database::getConfiguredDbName() : '';
                Response::error(
                    'Base de datos MySQL no conectada. Revisa backend/config/env.local.php o ../heylex.env.php en el servidor.',
                    503,
                    [
                        'env_source' => $envSource,
                        'db_name' => $dbName,
                        'detail' => $dbErr ?: $e->getMessage()
                    ]
                );
            }
            if (str_contains($e->getMessage(), 'HEYLEX_JWT_SECRET')) {
                Response::error('Configuración del servidor incompleta: falta HEYLEX_JWT_SECRET en backend/config/env.local.php o ../heylex.env.php.', 500);
            }
            Response::error('Error interno del servidor.', 500, [
                'type' => get_class($e),
                'location' => basename($e->getFile()) . ':' . $e->getLine(),
                'detail' => $e->getMessage()
            ]);
        }
    }
}
