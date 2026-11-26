<?php
// backend/controllers/EnrollmentController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/EnrollmentCodeModel.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../models/CommunityModel.php';
require_once __DIR__ . '/../utils/JWT.php';

class EnrollmentController extends BaseController {
    private EnrollmentCodeModel $enrollmentModel;

    public function __construct() {
        $this->enrollmentModel = new EnrollmentCodeModel();
    }

    /**
     * Endpoint /enrollment_codes: GET lista códigos, POST genera nuevo código
     */
    public function codes(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            $id_se = $this->resolveCommunityId($this->requestedCommunityId());
            $codes = $this->enrollmentModel->getCodes(50, $id_se);
            Response::success(['codes' => $codes]);
        } elseif ($method === 'POST') {
            $input = $this->getJsonInput();
            $id_se = $this->resolveCommunityId(isset($input['communityId']) ? (int)$input['communityId'] : null);
            // El creador es siempre el administrador autenticado
            $id_uc = $this->authUserId();
            $type = (string)($input['type'] ?? 'residente');
            if (!in_array($type, ['residente', 'administrador'], true)) {
                Response::error('Tipo de código inválido.', 400);
            }
            $maxUses = max(1, min(500, (int)($input['maxUses'] ?? 10)));
            $days = max(1, min(365, (int)($input['days'] ?? 30)));

            $res = $this->enrollmentModel->createCode($id_se, $id_uc, $type, $maxUses, $days);
            Response::success($res, 'Código de enrolamiento generado');
        } else {
            Response::error('Method Not Allowed', 405);
        }
    }

    /**
     * Endpoint /redeem_code (público): canjea código, crea cuenta y devuelve sesión JWT
     */
    public function redeem(): void {
        $this->requireMethod('POST');
        $input = $this->getJsonInput();

        try {
            $result = $this->enrollmentModel->redeemCode($input);
        } catch (InvalidArgumentException $e) {
            Response::error($e->getMessage(), 400);
        } catch (RuntimeException $e) {
            $code = $e->getCode() === 409 ? 409 : 400;
            Response::error($e->getMessage(), $code);
        }

        $user = $result['user'];
        $idSe = (int)$result['id_se'];

        $userModel = new UserModel();
        $communityModel = new CommunityModel();
        $communityData = $communityModel->getCommunity($idSe);
        $membership = $userModel->getMembershipDetails((int)$user['id_u'], $idSe, $user);

        $unitDisplay = trim("{$user['calle_u']} {$user['numero_u']}") ?: 'Sin unidad';
        $roleLabel = ((int)$user['id_ro'] === self::ROLE_ADMIN) ? 'ADMINISTRADOR' : 'RESIDENTE';

        $token = JWT::generate([
            'id_u' => (int)$user['id_u'],
            'email' => $user['email_u'],
            'role' => (int)$user['id_ro'],
            'id_se' => $idSe
        ]);

        Response::success([
            'token' => $token,
            'expiresIn' => JWT::defaultTtl(),
            'user' => [
                'id' => (int)$user['id_u'],
                'name' => trim("{$user['nombre_u']} {$user['apaterno_u']} {$user['amaterno_u']}"),
                'email' => $user['email_u'],
                'role' => $roleLabel,
                'gender' => ($user['sexo_u'] === 'm' ? 'female' : 'male'),
                'unit' => $unitDisplay,
                'qrCode' => $user['tokenqr_u'],
                'phone' => $user['telefonomovil_u'] ?: '+52 993 000 0000',
                'community' => [
                    'id' => $communityData['id'],
                    'name' => $communityData['name'],
                    'address' => $communityData['address'],
                    'zone' => $user['colonia_u'] ?: 'General',
                    'unit' => $unitDisplay
                ],
                'membership' => $membership
            ]
        ], '¡Cuenta creada exitosamente! Bienvenido a HEYLEX.');
    }
}
