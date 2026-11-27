<?php
// backend/controllers/EnrollmentController.php
declare(strict_types=1);

require_once __DIR__ . '/BaseController.php';
require_once __DIR__ . '/../models/EnrollmentCodeModel.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../models/CommunityModel.php';
require_once __DIR__ . '/../models/LicenseModel.php';
require_once __DIR__ . '/../utils/JWT.php';

class EnrollmentController extends BaseController {
    private EnrollmentCodeModel $enrollmentModel;
    private LicenseModel $licenseModel;

    public function __construct() {
        $this->enrollmentModel = new EnrollmentCodeModel();
        $this->licenseModel = new LicenseModel();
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

    /**
     * Endpoint /enrollment_codes:
     * - GET lista códigos del fraccionamiento + resumen de cupo del Plan.
     * - POST genera nuevo código:
     *     * Admin General: puede crear INV- (residente) o ADM- (administrador) en cualquier fraccionamiento.
     *     * Admin Local: solo puede crear INV- (residente) en su fraccionamiento con licencia activa y dentro del cupo.
     */
    public function codes(): void {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if ($method === 'GET') {
            $rawSe = $_GET['id_se'] ?? $_GET['communityId'] ?? null;
            $id_se = $this->resolveCommunityId($this->parseRequestedSe($rawSe));
            $codes = $this->enrollmentModel->getCodes(50, $id_se);
            $licenseSummary = $this->licenseModel->getCommunityLicenseStatus($id_se);
            Response::success([
                'codes' => $codes,
                'licenseSummary' => $licenseSummary
            ]);
        } elseif ($method === 'POST') {
            $input = $this->getJsonInput();
            $id_se = $this->resolveCommunityId($this->parseRequestedSe($input['communityId'] ?? $input['id_se'] ?? null));
            $id_uc = $this->authUserId();
            $type = strtolower(trim((string)($input['type'] ?? 'residente')));

            if (!in_array($type, ['residente', 'administrador'], true)) {
                Response::error('Tipo de código inválido.', 400);
            }

            if (!$this->isGeneralAdmin() && $type !== 'residente') {
                Response::error('Solo el Administrador General puede generar códigos de invitación para Administradores (ADM-).', 403);
            }

            $maxUses = max(1, min(500, (int)($input['maxUses'] ?? 10)));
            $days = max(1, min(365, (int)($input['days'] ?? 30)));

            try {
                $res = $this->enrollmentModel->createCode($id_se, $id_uc, $type, $maxUses, $days);
            } catch (InvalidArgumentException $e) {
                Response::error($e->getMessage(), 400);
            } catch (RuntimeException $e) {
                $code = $e->getCode() === 409 ? 409 : 400;
                Response::error($e->getMessage(), $code);
            }

            $res['licenseSummary'] = $this->licenseModel->getCommunityLicenseStatus($id_se);
            Response::success($res, 'Código de invitación generado correctamente.');
        } elseif ($method === 'DELETE') {
            $input = $this->getJsonInput();
            $idInv = (int)($this->getQueryInt('id', 0) ?: ($input['id'] ?? 0));
            if ($idInv <= 0) {
                Response::error('ID de código inválido.', 400);
            }
            $ownSe = $this->resolveCommunityId(null);
            try {
                $this->enrollmentModel->revokeCode($idInv, $this->isGeneralAdmin(), $ownSe);
            } catch (RuntimeException $e) {
                $code = in_array($e->getCode(), [403, 404], true) ? $e->getCode() : 400;
                Response::error($e->getMessage(), $code);
            }
            Response::success(['revokedId' => $idInv], 'Código de invitación revocado.');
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
        $communityLicense = $this->licenseModel->getCommunityLicenseStatus($idSe);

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
                'communityLicense' => $communityLicense,
                'membership' => $membership
            ]
        ], '¡Cuenta creada exitosamente! Bienvenido a HEYLEX.');
    }
}
