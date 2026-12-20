<?php
// tests/run_api_tests.php
// Uso local completo:  C:\xampp\php\php.exe tests/run_api_tests.php --url=http://127.0.0.1:8099
// Uso Hostinger smoke: C:\xampp\php\php.exe tests/run_api_tests.php --url=https://darkgreen-echidna-539072.hostingersite.com --smoke
declare(strict_types=1);

$optsCli = getopt('', ['url::', 'smoke']);
$baseHost = rtrim((string)($optsCli['url'] ?? 'http://127.0.0.1:8099'), '/');
$smokeOnly = array_key_exists('smoke', $optsCli);
$apiBase = $baseHost . '/backend/api.php';

$passed = 0;
$failed = 0;
$failures = [];

function apiCall(string $method, string $action, ?array $body = null, ?string $token = null, string $extraQuery = ''): array {
    global $apiBase;
    $url = $apiBase . '?action=' . urlencode($action) . $extraQuery;
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token !== null && $token !== '') {
        $headers[] = "Authorization: Bearer {$token}";
    }
    $ctxOpts = [
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'ignore_errors' => true,
            'timeout' => 15,
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ];
    if ($body !== null) {
        $ctxOpts['http']['content'] = json_encode($body, JSON_UNESCAPED_UNICODE);
    }
    $raw = @file_get_contents($url, false, stream_context_create($ctxOpts));
    $statusLine = $http_response_header[0] ?? 'HTTP/1.1 000';
    preg_match('/\s(\d{3})\s/', $statusLine, $m);
    $code = isset($m[1]) ? (int)$m[1] : 0;
    return [
        'code' => $code,
        'data' => is_string($raw) ? (json_decode($raw, true) ?? []) : [],
        'raw'  => (string)$raw,
    ];
}

function testAssert(bool $cond, string $label, string $detail = ''): void {
    global $passed, $failed, $failures;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}\n";
    } else {
        $failed++;
        $msg = $detail !== '' ? "{$label} ({$detail})" : $label;
        $failures[] = $msg;
        echo "  [FAIL] {$msg}\n";
    }
}

echo "=================================================================\n";
echo " HEYLEX Automated API Test Suite\n";
echo " Target: {$baseHost}\n";
echo " Mode:   " . ($smokeOnly ? "SMOKE (Solo lectura / Produccion)" : "COMPLETO (CRUD + Limpieza)") . "\n";
echo "=================================================================\n\n";

// -----------------------------------------------------------------------------
// 1. SALUD Y DIAGNOSTICO PUBLICO
// -----------------------------------------------------------------------------
echo "1) Salud del servidor y catalogos publicos\n";
$status = apiCall('GET', 'status');
testAssert($status['code'] === 200 && ($status['data']['ok'] ?? false), 'GET status responde 200 OK', "HTTP {$status['code']}");
testAssert(($status['data']['database_connected'] ?? false) === true, 'MySQL conectado (database_connected === true)', (string)($status['data']['db_error'] ?? ''));
testAssert(($status['data']['jwt_secret_configured'] ?? false) === true, 'HEYLEX_JWT_SECRET configurado');
testAssert(($status['data']['tables_ok'] ?? false) === true, 'Tablas principales presentes (tables_ok === true)');

$pubComms = apiCall('GET', 'public_communities');
testAssert($pubComms['code'] === 200 && count($pubComms['data']['communities'] ?? []) > 0, 'GET public_communities lista fraccionamientos activos');

// -----------------------------------------------------------------------------
// 2. AUTENTICACION DE TODOS LOS ROLES + CASOS NEGATIVOS
// -----------------------------------------------------------------------------
echo "\n2) Autenticacion de roles y casos negativos\n";
$genLogin = apiCall('POST', 'login', ['email' => 'admingeneral@heylex.mx', 'password' => 'HeylexAdmin2026!']);
$genToken = (string)($genLogin['data']['token'] ?? '');
testAssert($genLogin['code'] === 200 && $genToken !== '', 'Login ADMINISTRADOR_GENERAL (admingeneral@heylex.mx) -> 200');
testAssert(($genLogin['data']['user']['role'] ?? '') === 'ADMINISTRADOR_GENERAL', 'Rol admingeneral@heylex.mx === ADMINISTRADOR_GENERAL');
$genUser = $genLogin['data']['user'] ?? [];
testAssert(array_key_exists('community', $genUser) && $genUser['community'] === null, 'Admin General no expone inmueble (community === null)');
testAssert(array_key_exists('communityLicense', $genUser) && $genUser['communityLicense'] === null, 'Admin General no requiere licencia (communityLicense === null)');
testAssert(array_key_exists('membership', $genUser) && $genUser['membership'] === null, 'Admin General no expone plan ni estado de licencia (membership === null)');

$admLogin = apiCall('POST', 'login', ['email' => 'admin@heylex.mx', 'password' => 'admin123']);
$admToken = (string)($admLogin['data']['token'] ?? '');
testAssert($admLogin['code'] === 200 && $admToken !== '', 'Login ADMINISTRADOR Cumbres (admin@heylex.mx) -> 200');
$admRole = (string)($admLogin['data']['user']['role'] ?? '');
testAssert($admRole === 'ADMINISTRADOR', 'Rol admin@heylex.mx === ADMINISTRADOR', "actual={$admRole}");

$altLogin = apiCall('POST', 'login', ['email' => 'admin.altavista@heylex.mx', 'password' => 'admin123']);
$altToken = (string)($altLogin['data']['token'] ?? '');
if ($altLogin['code'] === 200 && $altToken !== '') {
    testAssert(($altLogin['data']['user']['role'] ?? '') === 'ADMINISTRADOR', 'Login ADMINISTRADOR Altavista (admin.altavista@heylex.mx) -> ADMINISTRADOR');
    $altComms = apiCall('GET', 'communities', null, $altToken);
    testAssert($altComms['code'] === 200 && count($altComms['data']['communities'] ?? []) === 1 && (int)($altComms['data']['communities'][0]['serviceId'] ?? 0) === 1, 'Admin Altavista solo ve Torre Altavista (id_se=1)');
    testAssert(apiCall('GET', 'residents', null, $altToken, '&id_se=2')['code'] === 403, 'Admin Altavista bloqueado en Cumbres (id_se=2) -> 403');
}

$grdLogin = apiCall('POST', 'login', ['email' => 'guardia@heylex.mx', 'password' => 'guardia123']);
$grdToken = (string)($grdLogin['data']['token'] ?? '');
testAssert($grdLogin['code'] === 200 && ($grdLogin['data']['user']['role'] ?? '') === 'GUARDIA', 'Login GUARDIA (guardia@heylex.mx) -> 200');

$resLogin = apiCall('POST', 'login', ['email' => 'residente@heylex.mx', 'password' => 'password123']);
$resToken = (string)($resLogin['data']['token'] ?? '');
testAssert($resLogin['code'] === 200 && ($resLogin['data']['user']['role'] ?? '') === 'RESIDENTE', 'Login RESIDENTE activo (residente@heylex.mx) -> 200');

$suspLogin = apiCall('POST', 'login', ['email' => 'suspendido@heylex.mx', 'password' => 'password123']);
$suspToken = (string)($suspLogin['data']['token'] ?? '');
testAssert($suspLogin['code'] === 200 && ($suspLogin['data']['user']['membership']['status'] ?? '') === 'SUSPENDED', 'Login RESIDENTE moroso (suspendido@heylex.mx) -> SUSPENDED');

$badPass = apiCall('POST', 'login', ['email' => 'admingeneral@heylex.mx', 'password' => 'ClaveIncorrecta999!']);
testAssert($badPass['code'] === 401, 'Password incorrecto devuelve 401');

// -----------------------------------------------------------------------------
// 3. PERMISOS Y RESTRICCIONES POR ROL (SOLO LECTURA)
// -----------------------------------------------------------------------------
echo "\n3) Restricciones por rol y aislamiento de fraccionamientos\n";
$genComms = apiCall('GET', 'communities', null, $genToken);
testAssert($genComms['code'] === 200 && count($genComms['data']['communities'] ?? []) >= 1, 'Admin General lista todos los fraccionamientos');

if ($admRole === 'ADMINISTRADOR') {
    $admComms = apiCall('GET', 'communities', null, $admToken);
    testAssert($admComms['code'] === 200 && count($admComms['data']['communities'] ?? []) === 1, 'Admin local solo recibe su fraccionamiento asignado (1)');
    $ownSe = (int)($admComms['data']['communities'][0]['serviceId'] ?? 2);
    $otherSe = $ownSe === 2 ? 1 : 2;
    testAssert(apiCall('GET', 'residents', null, $admToken, "&id_se={$ownSe}")['code'] === 200, "Admin local accede a su fraccionamiento (id_se={$ownSe}) -> 200");
    testAssert(apiCall('GET', 'residents', null, $admToken, "&id_se={$otherSe}")['code'] === 403, "Admin local bloqueado en otro fraccionamiento (id_se={$otherSe}) -> 403");
    testAssert(apiCall('GET', 'licenses', null, $admToken)['code'] === 403, 'Admin local bloqueado en Licencias -> 403');
    testAssert(apiCall('GET', 'plans', null, $admToken)['code'] === 403, 'Admin local bloqueado en Catalogo de Planes -> 403');
    testAssert(apiCall('GET', 'enrollment_codes', null, $admToken, "&id_se={$ownSe}")['code'] === 200, "Admin local accede a Codigos de Invitacion de su fraccionamiento -> 200");
    testAssert(apiCall('GET', 'enrollment_codes', null, $admToken, "&id_se={$otherSe}")['code'] === 403, "Admin local bloqueado en Codigos de otro fraccionamiento -> 403");
}

testAssert(apiCall('GET', 'plans', null, $genToken)['code'] === 200 && count(apiCall('GET', 'plans', null, $genToken)['data']['plans'] ?? []) >= 1, 'Admin General accede al Catalogo de Planes -> 200');
testAssert(apiCall('GET', 'licenses', null, $genToken)['code'] === 200, 'Admin General accede a Planes y Licencias -> 200');
testAssert(apiCall('GET', 'enrollment_codes', null, $genToken, '&id_se=2')['code'] === 200, 'Admin General accede a Codigos de Invitacion -> 200');
$genAdminsList = apiCall('GET', 'users', null, $genToken, '&id_se=2&role=ADMINISTRADOR_GENERAL');
testAssert($genAdminsList['code'] === 200 && count($genAdminsList['data']['users'] ?? []) >= 1, 'Admin General visualiza cuentas ADMINISTRADOR_GENERAL globales en Directorio de Usuarios');
if ($admRole === 'ADMINISTRADOR') {
    $admSeesGen = apiCall('GET', 'users', null, $admToken, '&id_se=2&role=ADMINISTRADOR_GENERAL');
    testAssert($admSeesGen['code'] === 200 && count($admSeesGen['data']['users'] ?? []) === 0, 'Admin local NO visualiza cuentas ADMINISTRADOR_GENERAL');
}
testAssert(apiCall('GET', 'guard_visits', null, $grdToken)['code'] === 200, 'Guardia consulta visitas del dia -> 200');
testAssert(apiCall('GET', 'plans', null, $grdToken)['code'] === 403, 'Guardia bloqueado en Catalogo de Planes -> 403');
testAssert(apiCall('GET', 'licenses', null, $grdToken)['code'] === 403, 'Guardia bloqueado en Licencias -> 403');

// -----------------------------------------------------------------------------
// 4. FINANZAS, QR Y VALIDACION PUBLICA / CASETA
// -----------------------------------------------------------------------------
echo "\n4) Finanzas, generacion de QR y validacion por link ?qr=\n";
testAssert(apiCall('GET', 'finance_metrics', null, $genToken, '&id_se=2')['code'] === 200, 'Metricas financieras -> 200');
testAssert(apiCall('GET', 'cuotas', null, $resToken)['code'] === 200, 'Residente consulta sus cuotas -> 200');

$resQr = apiCall('POST', 'generate_resident_pass', [], $resToken);
testAssert($resQr['code'] === 200 && !empty($resQr['data']['qrPayload']) && (int)($resQr['data']['expiresInSeconds'] ?? 0) === 180, 'Residente activo genera QR propio con vigencia 180s -> 200');

$suspQr = apiCall('POST', 'generate_resident_pass', [], $suspToken);
testAssert($suspQr['code'] === 403, 'Residente vencido bloqueado en QR propio -> 403');

$suspInv = apiCall('POST', 'invitations', ['visitorName' => 'Visita Bloqueada QA'], $suspToken);
testAssert($suspInv['code'] === 403, 'Residente vencido bloqueado en QR de visitante -> 403');

if (!empty($resQr['data']['qrPayload'])) {
    $qrLink = $baseHost . '/validar-qr?token=' . urlencode((string)$resQr['data']['qrPayload']);
    $pubVerify = apiCall('GET', 'verify_qr_link', null, null, '&token=' . urlencode($qrLink));
    testAssert(
        $pubVerify['code'] === 200 && ($pubVerify['data']['valid'] ?? false) === true && !empty($pubVerify['data']['holderName']) && !isset($pubVerify['data']['debtAmount']) && !isset($pubVerify['data']['phone']),
        'verify_qr_link publico valida URL /validar-qr?token= completa, devuelve holderName y oculta telefono/adeudo'
    );
    $grdVerify = apiCall('POST', 'verify_pass', ['qrPayload' => $qrLink], $grdToken);
    testAssert($grdVerify['code'] === 200 && ($grdVerify['data']['permitted'] ?? false) === true, 'Guardia verify_pass extrae ?token= de URL y autoriza acceso');

    // QR dinamico expirado (> 180s + 15s tolerancia) debe ser rechazado en caseta (RN-08)
    $expQr = 'HLX-RES|1665|HLX-RES-MENDOZA-42B|' . (time() - 600);
    $expVerify = apiCall('POST', 'verify_pass', ['qrPayload' => $expQr], $grdToken);
    testAssert($expVerify['code'] === 200 && ($expVerify['data']['permitted'] ?? true) === false, 'RN-08: Caseta rechaza QR dinamico de residente expirado');

    // Aislamiento de caseta por fraccionamiento: residente de Cumbres (id_se=2) escaneado en Altavista (id_se=1) -> denegado
    $crossGate = apiCall('POST', 'verify_pass', ['qrPayload' => (string)$resQr['data']['qrPayload']], $genToken, '&id_se=1');
    testAssert($crossGate['code'] === 200 && ($crossGate['data']['permitted'] ?? true) === false, 'RN-08: Caseta rechaza QR de residente perteneciente a otro fraccionamiento');
}

// -----------------------------------------------------------------------------
// 5. PRUEBAS CRUD COMPLETAS (PLANES, LICENCIAS 1:1, CUPO RESIDENTES, INV/ADM)
// -----------------------------------------------------------------------------
if (!$smokeOnly && $admRole === 'ADMINISTRADOR') {
    echo "\n5) Pruebas CRUD completas (Planes, Licencias 1:1, Cupo Fijo Residentes, INV-/ADM-)\n";
    $origLicId = 0;
    $baseResidentsInComm2 = 0;
    foreach ($genComms['data']['communities'] ?? [] as $c) {
        if ((int)($c['serviceId'] ?? $c['communityId'] ?? 0) === 2) {
            $origLicId = (int)($c['licenseId'] ?? 0);
            $baseResidentsInComm2 = (int)($c['currentActivations'] ?? 0);
            break;
        }
    }

    $newPlanId = 0;
    $newLicId = 0;
    $newCommId = 0;
    $leadId = 0;
    $createdIds = [];
    try {
        // 5a. Catalogo de Planes + Licencia con cupo FIJO heredado del Plan (+1 residente libre)
        $planCap = $baseResidentsInComm2 + 1;
        $planCode = 'QA_CAP_' . strtoupper(bin2hex(random_bytes(2)));
        $planRes = apiCall('POST', 'plans', [
            'name' => 'Plan QA Cupo Exacto',
            'code' => $planCode,
            'maxActivations' => $planCap,
            'durationMonths' => 6,
            'price' => 999.00
        ], $genToken);
        $newPlanId = (int)($planRes['data']['plan']['id'] ?? 0);
        testAssert($planRes['code'] === 200 && $newPlanId > 0 && (int)($planRes['data']['plan']['maxActivations'] ?? 0) === $planCap, "Admin General crea Plan QA con cupo fijo ({$planCap} residentes) -> 200");

        // Crear licencia sin planId falla -> 400
        testAssert(apiCall('POST', 'licenses', ['key' => 'HLX-NOPLAN-01'], $genToken)['code'] === 400, 'Crear licencia sin Plan obligatorio devuelve 400');

        // Crear licencia ligada al Plan (intento de override manual maxActivations=999 debe ignorarse)
        $licKey = 'HLX-QA-' . strtoupper(bin2hex(random_bytes(3)));
        $licRes = apiCall('POST', 'licenses', ['planId' => $newPlanId, 'key' => $licKey, 'maxActivations' => 999], $genToken);
        $newLicId = (int)($licRes['data']['license']['id'] ?? 0);
        testAssert($licRes['code'] === 200 && ($licRes['data']['license']['status'] ?? '') === 'inactivo', 'Nueva licencia ligada al Plan nace inactivo');
        testAssert((int)($licRes['data']['license']['maxActivations'] ?? 0) === $planCap, "Licencia hereda cupo FIJO del Plan ({$planCap}) ignorando override manual");
        testAssert(apiCall('POST', 'activate_license', ['code' => $licKey, 'communityId' => 2], $admToken)['code'] === 400, 'activate_license rechaza licencia inactiva (400)');

        // Activar tras pago -> activar en comunidad 2 -> 200; intentar activar la misma clave en comunidad 1 -> 409
        $licAct = apiCall('PUT', 'licenses', ['id' => $newLicId, 'planId' => $newPlanId, 'key' => $licKey, 'status' => 'activo'], $genToken);
        testAssert($licAct['code'] === 200, 'Admin General activa licencia tras pago (activo)');
        $actOk = apiCall('POST', 'activate_license', ['code' => $licKey, 'communityId' => 2], $admToken);
        testAssert($actOk['code'] === 200 && ($actOk['data']['communityLicense']['isActive'] ?? false) === true, 'Admin local activa licencia pagada con codigo -> 200');

        $actDup = apiCall('POST', 'activate_license', ['code' => $licKey, 'communityId' => 1], $genToken);
        testAssert($actDup['code'] === 409, 'Exclusividad 1:1 bloquea activar misma clave en otro fraccionamiento -> 409');

        // 5b. RBAC estricta + Cupo de Residentes:
        // Admin Local solo puede crear RESIDENTE y ADMINISTRADOR local (bloqueado para GUARDIA y ADMINISTRADOR_GENERAL)
        $ts = time();
        testAssert(apiCall('POST', 'users', [
            'role' => 'GUARDIA', 'communityId' => 2, 'firstName' => 'No', 'lastName' => 'GuardiaLocal',
            'email' => "qa_no_grd_{$ts}@heylex.mx", 'password' => 'Pass1234!'
        ], $admToken)['code'] === 403, 'RBAC: Admin local bloqueado al crear GUARDIA -> 403');
        testAssert(apiCall('POST', 'users', [
            'role' => 'ADMINISTRADOR_GENERAL', 'communityId' => 2, 'firstName' => 'No', 'lastName' => 'GenLocal',
            'email' => "qa_no_gen_{$ts}@heylex.mx", 'password' => 'Pass1234!'
        ], $admToken)['code'] === 403, 'RBAC: Admin local bloqueado al crear ADMINISTRADOR_GENERAL -> 403');

        // Admin General crea y edita GUARDIA (no consume cupo de residentes)
        $cGrd = apiCall('POST', 'users', [
            'role' => 'GUARDIA', 'communityId' => 2, 'firstName' => 'QA', 'lastName' => 'Guardia',
            'email' => "qa_grd_{$ts}@heylex.mx", 'password' => 'Pass1234!'
        ], $genToken);
        testAssert($cGrd['code'] === 200, 'Admin General crea GUARDIA (no consume cupo de residentes) -> 200');
        $grdId = (int)($cGrd['data']['user']['id'] ?? 0);
        if ($grdId > 0) $createdIds[] = $grdId;

        $eGrd = apiCall('PUT', 'users', [
            'id' => $grdId, 'role' => 'GUARDIA', 'communityId' => 2, 'firstName' => 'QAEdit', 'lastName' => 'Guardia',
            'email' => "qa_grd_{$ts}@heylex.mx"
        ], $genToken);
        testAssert($eGrd['code'] === 200, 'Admin General edita GUARDIA -> 200');
        testAssert(apiCall('DELETE', 'users', ['id' => $grdId], $admToken, "&id={$grdId}")['code'] === 403, 'RBAC: Admin local bloqueado al eliminar GUARDIA -> 403');

        // Admin local SI puede crear un co-administrador local en su propio fraccionamiento (sin consumir cupo de residentes)
        $cCoAdm = apiCall('POST', 'users', [
            'role' => 'ADMINISTRADOR', 'communityId' => 2, 'firstName' => 'QA', 'lastName' => 'CoAdmin',
            'email' => "qa_coadm_{$ts}@heylex.mx", 'password' => 'Pass1234!'
        ], $admToken);
        testAssert($cCoAdm['code'] === 200 && ($cCoAdm['data']['user']['role'] ?? '') === 'ADMINISTRADOR', 'Admin local puede crear otro ADMINISTRADOR local en su fraccionamiento -> 200');
        if (!empty($cCoAdm['data']['user']['id'])) $createdIds[] = (int)$cCoAdm['data']['user']['id'];

        // Crear el 1 residente que llena el cupo exacto (planCap / planCap)
        $cRes1 = apiCall('POST', 'users', [
            'role' => 'RESIDENTE', 'communityId' => 2, 'firstName' => 'QA', 'lastName' => 'ResidenteUno',
            'email' => "qa_res1_{$ts}@heylex.mx", 'password' => 'Pass1234!'
        ], $admToken);
        testAssert($cRes1['code'] === 200, 'Admin local crea RESIDENTE ocupando ultimo cupo del Plan -> 200');
        $res1Id = (int)($cRes1['data']['user']['id'] ?? 0);
        if ($res1Id > 0) $createdIds[] = $res1Id;

        // Intentar crear 2do residente con cupo lleno -> 400
        $cResFull = apiCall('POST', 'users', [
            'role' => 'RESIDENTE', 'communityId' => 2, 'firstName' => 'QA', 'lastName' => 'Excedente',
            'email' => "qa_res2_{$ts}@heylex.mx", 'password' => 'Pass1234!'
        ], $admToken);
        testAssert($cResFull['code'] === 400, 'Plan al 100% bloquea alta de nuevo RESIDENTE -> 400');

        // Guardia adicional creado por Admin General con cupo de residentes al 100% SI pasa (solo residentes consumen cupo)
        $cGrd2 = apiCall('POST', 'users', [
            'role' => 'GUARDIA', 'communityId' => 2, 'firstName' => 'QA', 'lastName' => 'GuardiaDos',
            'email' => "qa_grd2_{$ts}@heylex.mx", 'password' => 'Pass1234!'
        ], $genToken);
        testAssert($cGrd2['code'] === 200, 'GUARDIA adicional permitido aun con cupo de residentes lleno -> 200');
        if (!empty($cGrd2['data']['user']['id'])) $createdIds[] = (int)$cGrd2['data']['user']['id'];

        // Admin local no puede crear fraccionamientos ni acceder a planes/licencias
        testAssert(apiCall('POST', 'communities', ['name' => "NoPermitido {$ts}", 'type' => 'fraccionamiento'], $admToken)['code'] === 403, 'RBAC: Admin local bloqueado al crear fraccionamiento -> 403');

        // Con cupo lleno (0 disponibles), generar codigo INV- debe fallar -> 400
        testAssert(apiCall('POST', 'enrollment_codes', ['communityId' => 2, 'type' => 'residente', 'maxUses' => 1, 'days' => 7], $admToken)['code'] === 400, 'Generar codigo INV- con 0 cupos libres devuelve 400');

        // Eliminar res1Id libera 1 cupo inmediatamente
        $delRes1 = apiCall('DELETE', 'users', ['id' => $res1Id], $admToken, "&id={$res1Id}");
        testAssert($delRes1['code'] === 200, 'Eliminar RESIDENTE libera 1 cupo en la licencia -> 200');

        // 5c. Codigos de Invitacion (Admin Local crea INV- dentro de cupo, bloqueado en ADM- y exceso)
        testAssert(apiCall('POST', 'enrollment_codes', ['communityId' => 2, 'type' => 'administrador', 'maxUses' => 1, 'days' => 7], $admToken)['code'] === 403, 'Admin local bloqueado al generar codigo ADM- -> 403');
        testAssert(apiCall('POST', 'enrollment_codes', ['communityId' => 2, 'type' => 'residente', 'maxUses' => 5, 'days' => 7], $admToken)['code'] === 400, 'Codigo INV- que excede cupo libre (5 > 1) devuelve 400');

        $enr = apiCall('POST', 'enrollment_codes', ['communityId' => 2, 'type' => 'residente', 'maxUses' => 1, 'days' => 7], $admToken);
        $enrCode = (string)($enr['data']['code'] ?? '');
        testAssert($enr['code'] === 200 && str_starts_with($enrCode, 'INV-'), 'Admin local genera codigo INV- dentro del cupo libre -> 200');
        if ($enrCode !== '') {
            $badRedeem = apiCall('POST', 'redeem_code', [
                'communityId' => 1, 'code' => $enrCode, 'firstName' => 'QA', 'lastName' => 'WrongComm',
                'email' => "qa_enr_{$ts}@heylex.mx", 'password' => 'Pass1234!'
            ]);
            testAssert($badRedeem['code'] === 400, 'redeem_code rechaza fraccionamiento equivocado -> 400');

            $okRedeem = apiCall('POST', 'redeem_code', [
                'communityId' => 2, 'code' => $enrCode, 'firstName' => 'QA', 'lastName' => 'Canje',
                'email' => "qa_enr_{$ts}@heylex.mx", 'password' => 'Pass1234!'
            ]);
            testAssert($okRedeem['code'] === 200 && !empty($okRedeem['data']['token']), 'redeem_code exitoso con fraccionamiento correcto -> 200');
            if (!empty($okRedeem['data']['user']['id'])) $createdIds[] = (int)$okRedeem['data']['user']['id'];
        }

        // 5d. Multiples Administradores Generales (1..N) + Multi-Admin local + Bloqueo en servidor por licencia inactiva
        $cGen2 = apiCall('POST', 'users', [
            'role' => 'ADMINISTRADOR_GENERAL', 'firstName' => 'QA', 'lastName' => 'AdminGeneralDos',
            'email' => "qa_adg2_{$ts}@heylex.mx", 'password' => 'Pass1234!'
        ], $genToken);
        $cGen2User = $cGen2['data']['user'] ?? [];
        testAssert(
            $cGen2['code'] === 200 && array_key_exists('communityId', $cGen2User) && $cGen2User['communityId'] === null,
            'RN-01: Permite multiples ADMINISTRADOR_GENERAL (1..N) globales sin inmueble -> 200'
        );
        if (!empty($cGen2User['id'])) $createdIds[] = (int)$cGen2User['id'];

        // Fraccionamiento nuevo (sin Admin y sin licencia aun) -> Admin General emite ADM- y se canjea -> 200
        $cComm = apiCall('POST', 'communities', ['name' => "Residencial QA {$ts}", 'type' => 'fraccionamiento'], $genToken);
        $newCommId = (int)($cComm['data']['community']['communityId'] ?? 0);
        testAssert($cComm['code'] === 200 && $newCommId > 0, 'Admin General crea fraccionamiento nuevo sin Admin ni licencia -> 200');
        if ($newCommId > 0) {
            $admEnr = apiCall('POST', 'enrollment_codes', ['communityId' => $newCommId, 'type' => 'administrador', 'maxUses' => 5, 'days' => 7], $genToken);
            $admCode = (string)($admEnr['data']['code'] ?? '');
            testAssert($admEnr['code'] === 200 && str_starts_with($admCode, 'ADM-'), 'Admin General emite codigo ADM- en fraccionamiento sin Admin -> 200');
            if ($admCode !== '') {
                $admRedeem = apiCall('POST', 'redeem_code', [
                    'communityId' => $newCommId, 'code' => $admCode, 'firstName' => 'QA', 'lastName' => 'AdminNuevo',
                    'email' => "qa_adm_{$ts}@heylex.mx", 'password' => 'Pass1234!'
                ]);
                $newAdmToken = (string)($admRedeem['data']['token'] ?? '');
                testAssert(
                    $admRedeem['code'] === 200 && ($admRedeem['data']['user']['role'] ?? '') === 'ADMINISTRADOR' && (($admRedeem['data']['user']['communityLicense']['isActive'] ?? true) === false),
                    'Canje de ADM- crea 1er ADMINISTRADOR aun con licencia pendiente y devuelve communityLicense.isActive=false -> 200'
                );
                if (!empty($admRedeem['data']['user']['id'])) $createdIds[] = (int)$admRedeem['data']['user']['id'];

                // Proteccion en servidor por licencia inactiva: TODA accion de escritura del Admin Local debe responder 403
                if ($newAdmToken !== '') {
                    $blockedCom = apiCall('POST', 'comunicados', ['communityId' => $newCommId, 'title' => 'Bloqueado', 'body' => 'Sin licencia'], $newAdmToken);
                    testAssert($blockedCom['code'] === 403 && ($blockedCom['data']['details']['code'] ?? '') === 'LICENSE_INACTIVE', 'Licencia inactiva: servidor bloquea POST /comunicados -> 403 LICENSE_INACTIVE');
                    $blockedUsr = apiCall('POST', 'users', [
                        'role' => 'RESIDENTE', 'communityId' => $newCommId, 'firstName' => 'Bloq', 'lastName' => 'Res',
                        'email' => "qa_bloq_{$ts}@heylex.mx", 'password' => 'Pass1234!'
                    ], $newAdmToken);
                    testAssert($blockedUsr['code'] === 403, 'Licencia inactiva: servidor bloquea POST /users -> 403');
                    $blockedCuo = apiCall('POST', 'cuotas', ['communityId' => $newCommId, 'applyToAllResidents' => true, 'concept' => 'Bloq', 'amount' => 100, 'dueDate' => date('Y-m-d')], $newAdmToken);
                    testAssert($blockedCuo['code'] === 403, 'Licencia inactiva: servidor bloquea POST /cuotas -> 403');
                    testAssert(apiCall('POST', 'activate_license', ['code' => 'NO-EXISTE-9999', 'communityId' => $newCommId], $newAdmToken)['code'] === 404, 'Licencia inactiva: activate_license con codigo inexistente -> 404');
                    testAssert(apiCall('GET', 'residents', null, $newAdmToken)['code'] === 200, 'Licencia inactiva: consulta basica GET /residents permitida -> 200');
                }

                // Multi-admin local: se permite crear un 2do ADMINISTRADOR en el mismo fraccionamiento
                $cAdm2 = apiCall('POST', 'users', [
                    'role' => 'ADMINISTRADOR', 'communityId' => $newCommId, 'firstName' => 'QA', 'lastName' => 'AdminExtra',
                    'email' => "qa_adm_ex_{$ts}@heylex.mx", 'password' => 'Pass1234!'
                ], $genToken);
                testAssert($cAdm2['code'] === 200, 'Multi-Admin Local: permite crear 2do ADMINISTRADOR en el mismo fraccionamiento -> 200');
                if (!empty($cAdm2['data']['user']['id'])) $createdIds[] = (int)$cAdm2['data']['user']['id'];
            }
        }

        // 5e. RN-08: Visitas 'periodo' (24h) vs 'unica' (1 uso) y cancelacion en BD
        $invPer = apiCall('POST', 'invitations', [
            'visitorName' => 'Paqueteria Periodo QA',
            'vehiclePlate' => 'QA-PER-24',
            'entryType' => 'VEHICULAR',
            'accessType' => 'TEMPORARY_DAY',
            'notes' => 'Entrega QA 24h'
        ], $resToken);
        $perQr = (string)($invPer['data']['qrCode'] ?? '');
        $perId = (int)($invPer['data']['id'] ?? 0);
        testAssert(
            $invPer['code'] === 200 && str_starts_with($perQr, 'HLX-VISIT-') && ($invPer['data']['invitation']['visitType'] ?? '') === 'periodo',
            'RN-08: Residente crea invitacion periodo (24h) con objeto completo -> 200'
        );
        if ($perId > 0 && $perQr !== '') {
            $v1 = apiCall('POST', 'verify_pass', ['qrPayload' => $perQr], $grdToken);
            testAssert($v1['code'] === 200 && ($v1['data']['permitted'] ?? false) === true, 'RN-08: Guardia verifica pase periodo (1er cruce) -> permitido');
            apiCall('POST', 'record_access', ['type' => 'VISITANTE', 'result' => 'PERMITTED', 'direction' => 'entrada', 'visitId' => $perId, 'reason' => 'QA 1er cruce periodo'], $grdToken);
            $v2 = apiCall('POST', 'verify_pass', ['qrPayload' => $perQr], $grdToken);
            testAssert($v2['code'] === 200 && ($v2['data']['permitted'] ?? false) === true, 'RN-08: Pase periodo sigue valido tras primer ingreso');
            $delPer = apiCall('DELETE', 'invitations', ['id' => $perId], $resToken, "&id={$perId}");
            testAssert($delPer['code'] === 200, 'RN-08: Residente cancela pase de visita en BD -> 200');
            $v3 = apiCall('POST', 'verify_pass', ['qrPayload' => $perQr], $grdToken);
            testAssert($v3['code'] === 200 && ($v3['data']['permitted'] ?? true) === false, 'RN-08: Pase cancelado es rechazado en caseta');
        }

        $invOne = apiCall('POST', 'invitations', [
            'visitorName' => 'Invitado Unico QA',
            'entryType' => 'PEATONAL',
            'accessType' => 'SINGLE_USE',
            'notes' => 'Visita unica QA'
        ], $resToken);
        $oneQr = (string)($invOne['data']['qrCode'] ?? '');
        $oneId = (int)($invOne['data']['id'] ?? 0);
        if ($oneId > 0 && $oneQr !== '') {
            apiCall('POST', 'record_access', ['type' => 'VISITANTE', 'result' => 'PERMITTED', 'direction' => 'entrada', 'visitId' => $oneId, 'reason' => 'QA ingreso unico'], $grdToken);
            $vOne2 = apiCall('POST', 'verify_pass', ['qrPayload' => $oneQr], $grdToken);
            testAssert($vOne2['code'] === 200 && ($vOne2['data']['permitted'] ?? true) === false, 'RN-08: Pase de un solo uso queda invalidado tras primer ingreso');
        }

        // 5f. RN-07: Transicion automatica de cuota pendiente -> vencida, suspension y reactivacion al pagar
        $qaFinResId = !empty($okRedeem['data']['user']['id']) ? (int)$okRedeem['data']['user']['id'] : 0;
        if ($qaFinResId > 0) {
            $pastDue = date('Y-m-d', strtotime('-5 days'));
            $cCuo = apiCall('POST', 'cuotas', [
                'communityId' => 2,
                'residentId' => $qaFinResId,
                'concept' => 'Cuota QA Vencida Automatica',
                'type' => 'ordinaria',
                'amount' => 500.00,
                'dueDate' => $pastDue
            ], $admToken);
            $qaCuoId = (int)($cCuo['data']['id'] ?? 0);
            testAssert($cCuo['code'] === 200 && $qaCuoId > 0, 'RN-07: Admin genera cuota con fecha pasada -> 200');
            if ($qaCuoId > 0) {
                $qList = apiCall('GET', 'cuotas', null, $admToken, "&id_se=2&id_u={$qaFinResId}");
                $foundVencida = false;
                foreach ($qList['data']['cuotas'] ?? [] as $cq) {
                    if ((int)($cq['id'] ?? 0) === $qaCuoId && ($cq['status'] ?? '') === 'vencida') {
                        $foundVencida = true;
                    }
                }
                testAssert($foundVencida, 'RN-07: Cuota pendiente con fecha pasada pasa automaticamente a vencida');

                $payRes = apiCall('POST', 'register_payment', [
                    'cuotaId' => $qaCuoId,
                    'amount' => 500.00,
                    'method' => 'transferencia',
                    'reference' => 'QA-SPEI-' . $ts
                ], $admToken);
                testAssert($payRes['code'] === 200 && ($payRes['data']['accessReactivated'] ?? false) === true, 'RN-07: Pagar cuota vencida reactiva acceso automaticamente -> 200');
                testAssert(apiCall('POST', 'register_payment', ['cuotaId' => $qaCuoId, 'amount' => 500.00], $admToken)['code'] === 409, 'RN-07: Doble pago sobre cuota ya pagada devuelve 409');
                testAssert(apiCall('DELETE', 'cuotas', ['id' => $qaCuoId], $admToken, "&id={$qaCuoId}")['code'] === 409, 'RN-07: Cancelar cuota ya pagada devuelve 409');
            }

            // Editar y cancelar cuota pendiente + reactivacion al cancelar cuota vencida
            $cCuoEdit = apiCall('POST', 'cuotas', [
                'communityId' => 2,
                'residentId' => $qaFinResId,
                'concept' => 'Cuota QA Editable',
                'type' => 'ordinaria',
                'amount' => 300.00,
                'dueDate' => date('Y-m-d', strtotime('+10 days'))
            ], $admToken);
            $editCuoId = (int)($cCuoEdit['data']['id'] ?? 0);
            if ($editCuoId > 0) {
                $uCuo = apiCall('PUT', 'cuotas', [
                    'id' => $editCuoId,
                    'concept' => 'Cuota QA Editada',
                    'type' => 'extraordinaria',
                    'amount' => 450.00,
                    'dueDate' => date('Y-m-d', strtotime('-2 days'))
                ], $admToken);
                testAssert($uCuo['code'] === 200 && ($uCuo['data']['cuota']['status'] ?? '') === 'vencida', 'RN-07: Editar cuota actualiza monto y recalcula mora -> 200');
                $delCuo = apiCall('DELETE', 'cuotas', ['id' => $editCuoId], $admToken, "&id={$editCuoId}");
                testAssert($delCuo['code'] === 200 && ($delCuo['data']['accessReactivated'] ?? false) === true, 'RN-07: Cancelar cuota vencida reactiva acceso automaticamente -> 200');
            }

            // Cambio de contraseña, revocacion inmediata de JWT previo y perfil propio
            $oldToken = (string)$okRedeem['data']['token'];
            testAssert(apiCall('POST', 'change_password', ['currentPassword' => 'ClaveMala', 'newPassword' => 'Nueva123!'], $oldToken)['code'] === 401, 'change_password rechaza clave actual incorrecta -> 401');
            $chgPassRes = apiCall('POST', 'change_password', ['currentPassword' => 'Pass1234!', 'newPassword' => 'NuevaPass123!'], $oldToken);
            testAssert($chgPassRes['code'] === 200 && !empty($chgPassRes['data']['token']), 'change_password actualiza contrasena en Bcrypt y emite nuevo JWT -> 200');
            testAssert(apiCall('GET', 'my_profile', null, $oldToken)['code'] === 401, 'Paquete A (#1): JWT anterior queda revocado inmediatamente tras change_password -> 401');
            $reLogin = apiCall('POST', 'login', ['email' => "qa_enr_{$ts}@heylex.mx", 'password' => 'NuevaPass123!']);
            testAssert($reLogin['code'] === 200 && !empty($reLogin['data']['token']), 'Login exitoso con nueva contrasena tras change_password -> 200');
            testAssert(apiCall('PUT', 'my_profile', ['firstName' => 'QAEdit', 'lastName' => 'Canje', 'phone' => '+52 993 999 0000'], (string)$reLogin['data']['token'])['code'] === 200, 'my_profile actualiza contacto propio con nuevo JWT -> 200');

            // Paquete A (#1): Recuperacion de contrasena por codigo temporal (15 min) + bloqueo anti fuerza bruta en login
            $reqReset = apiCall('POST', 'request_password_reset', ['email' => "qa_enr_{$ts}@heylex.mx"]);
            $devResetCode = (string)($reqReset['data']['devResetCode'] ?? '');
            testAssert($reqReset['code'] === 200 && $devResetCode !== '', 'Paquete A (#1): request_password_reset genera codigo temporal -> 200');
            if ($devResetCode !== '') {
                $applyReset = apiCall('POST', 'reset_password', ['email' => "qa_enr_{$ts}@heylex.mx", 'code' => $devResetCode, 'newPassword' => 'ResetSegura2026!']);
                testAssert($applyReset['code'] === 200, 'Paquete A (#1): reset_password actualiza contrasena con codigo valido -> 200');
                testAssert(apiCall('POST', 'reset_password', ['email' => "qa_enr_{$ts}@heylex.mx", 'code' => $devResetCode, 'newPassword' => 'OtraClave123!'])['code'] === 400, 'Paquete A (#1): codigo de recuperacion no es reutilizable -> 400');
                testAssert(apiCall('POST', 'login', ['email' => "qa_enr_{$ts}@heylex.mx", 'password' => 'ResetSegura2026!'])['code'] === 200, 'Paquete A (#1): login exitoso con clave restablecida -> 200');
            }

            // Anti fuerza bruta en login (5 fallos -> 6to intento bloqueado con 429)
            $bfEmail = "qa_bf_{$ts}@heylex.mx";
            $bfBlocked = false;
            for ($bf = 0; $bf < 6; $bf++) {
                $bfTry = apiCall('POST', 'login', ['email' => $bfEmail, 'password' => 'WrongPass!' . $bf]);
                if ($bfTry['code'] === 429) {
                    $bfBlocked = true;
                    break;
                }
            }
            testAssert($bfBlocked, 'Paquete A (#1): Login bloquea ataque de fuerza bruta tras 5 intentos fallidos -> 429');
        }

        // Revocacion de codigo de invitacion (Admin Local)
        $revCodeRes = apiCall('POST', 'enrollment_codes', ['communityId' => 2, 'type' => 'residente', 'maxUses' => 1, 'days' => 5], $admToken);
        $revCodeId = (int)($revCodeRes['data']['id'] ?? 0);
        if ($revCodeId > 0) {
            testAssert(apiCall('DELETE', 'enrollment_codes', ['id' => $revCodeId], $admToken, "&id={$revCodeId}")['code'] === 200, 'Admin local revoca codigo INV- propio -> 200');
        }

        // Admin local actualiza datos SPEI de su fraccionamiento (200), bloqueado en otro (403)
        testAssert(apiCall('PUT', 'communities', ['communityId' => 2, 'bank' => 'BBVA México'], $admToken)['code'] === 200, 'Admin local actualiza datos SPEI de su fraccionamiento -> 200');
        testAssert(apiCall('PUT', 'communities', ['communityId' => 1, 'bank' => 'Otro'], $admToken)['code'] === 403, 'Admin local bloqueado al editar SPEI de otro fraccionamiento -> 403');

        // Paquete 2: CRUD Comunicados y Amenidades
        $comRes = apiCall('POST', 'comunicados', ['communityId' => 2, 'title' => "Aviso QA {$ts}", 'content' => 'Contenido de prueba QA', 'type' => 'aviso', 'priority' => 'normal'], $admToken);
        $comId = (int)($comRes['data']['comunicado']['id_com'] ?? 0);
        testAssert($comRes['code'] === 200 && $comId > 0, 'Paquete 2: Admin local crea comunicado -> 200');
        if ($comId > 0) {
            testAssert(apiCall('PUT', 'comunicados', ['id' => $comId, 'title' => "Aviso QA Editado {$ts}", 'content' => 'Contenido actualizado'], $admToken)['code'] === 200, 'Paquete 2: Admin local edita comunicado -> 200');
            testAssert(apiCall('DELETE', 'comunicados', ['id' => $comId], $admToken, "&id={$comId}")['code'] === 200, 'Paquete 2: Admin local elimina comunicado -> 200');
        }
        $ameRes = apiCall('POST', 'amenidades', ['communityId' => 2, 'name' => "Terraza QA {$ts}", 'type' => 'Inmueble', 'capacity' => 25, 'cost' => 400], $admToken);
        $ameId = (int)($ameRes['data']['amenidad']['id_rec'] ?? 0);
        testAssert($ameRes['code'] === 200 && $ameId > 0, 'Paquete 2: Admin local crea amenidad -> 200');
        if ($ameId > 0) {
            testAssert(apiCall('PUT', 'amenidades', ['id' => $ameId, 'name' => "Terraza QA Edit {$ts}", 'status' => 'mantenimiento'], $admToken)['code'] === 200, 'Paquete 2: Admin local edita amenidad -> 200');
            testAssert(apiCall('DELETE', 'amenidades', ['id' => $ameId], $admToken, "&id={$ameId}")['code'] === 200, 'Paquete 2: Admin local elimina amenidad -> 200');
        }

        // Paquete 3: Captura B2B Leads (publico POST, Admin General GET/PUT, Admin Local 403)
        $leadPost = apiCall('POST', 'leads', ['name' => "Prospecto QA {$ts}", 'phone' => '9931234567', 'email' => "lead_{$ts}@empresa.mx", 'sector' => 'Residencial / Fraccionamiento', 'city' => 'Villahermosa']);
        $leadId = (int)($leadPost['data']['lead']['id'] ?? 0);
        testAssert($leadPost['code'] === 200 && $leadId > 0 && str_starts_with((string)($leadPost['data']['folio'] ?? ''), 'HLX-'), 'Paquete 3: POST /leads publico guarda cotizacion B2B -> 200');
        testAssert(apiCall('GET', 'leads', null, $admToken)['code'] === 403, 'Paquete 3: Admin local bloqueado en bandeja de Leads -> 403');
        if ($leadId > 0) {
            testAssert(apiCall('PUT', 'leads', ['id' => $leadId, 'status' => 'contactado', 'internalNotes' => 'QA ok'], $genToken)['code'] === 200, 'Paquete 3: Admin General actualiza seguimiento de Lead -> 200');
        }

        // 9) Pasarela de Pagos (Cuota individual + Licencia general + Webhook HMAC + Idempotencia)
        require_once __DIR__ . '/../backend/utils/PaymentGatewayService.php';
        $resActiveId = (int)($resLogin['data']['user']['id'] ?? 0);
        $cuoPayRes = apiCall('POST', 'cuotas', [
            'communityId' => 2,
            'residentId'  => $resActiveId,
            'concept'     => "Cuota Pasarela QA {$ts}",
            'type'        => 'ordinaria',
            'amount'      => 550.00,
            'dueDate'     => date('Y-m-d', strtotime('+5 days'))
        ], $admToken);
        $cuoPayId = (int)($cuoPayRes['data']['id'] ?? $cuoPayRes['data']['cuota']['id'] ?? 0);
        testAssert($cuoPayRes['code'] === 200 && $cuoPayId > 0, 'Pasarela: Admin crea cuota de prueba para pago online -> 200');
        if ($cuoPayId > 0) {
            $chkRes = apiCall('POST', 'create_checkout', ['type' => 'cuota', 'cuotaId' => $cuoPayId], $resToken);
            $sessId = (string)($chkRes['data']['sessionId'] ?? '');
            testAssert($chkRes['code'] === 201 && $sessId !== '' && abs((float)($chkRes['data']['amount'] ?? 0) - 550.0) < 0.01, 'Pasarela: Residente inicia checkout de cuota -> 201');

            // Residente moroso (otro usuario) bloqueado al intentar pagar cuota ajena -> 403
            $suspLogin2 = apiCall('POST', 'login', ['email' => 'suspendido@heylex.mx', 'password' => 'password123']);
            $suspTok2 = (string)($suspLogin2['data']['token'] ?? '');
            testAssert(apiCall('POST', 'create_checkout', ['type' => 'cuota', 'cuotaId' => $cuoPayId], $suspTok2)['code'] === 403, 'Pasarela: Residente bloqueado al iniciar checkout de cuota ajena -> 403');

            // Webhook con firma invalida -> 401
            $whPayload = json_encode([
                'type' => 'checkout.session.completed',
                'data' => ['object' => ['id' => $sessId, 'payment_status' => 'paid', 'payment_intent' => 'pi_test_' . $ts]]
            ]);
            $ctxBad = stream_context_create(['http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nStripe-Signature: t=123,v1=bad",
                'content' => $whPayload,
                'ignore_errors' => true
            ]]);
            @file_get_contents($apiBase . '?action=payment_webhook', false, $ctxBad);
            preg_match('/\s(\d{3})\s/', $http_response_header[0] ?? 'HTTP/1.1 000', $mb);
            testAssert((int)($mb[1] ?? 0) === 401, 'Pasarela: Webhook con firma invalida rechazado -> 401');

            // Webhook firmado valido -> 200 + idempotencia en 2da llamada
            $sigValid = PaymentGatewayService::buildSignatureHeader($whPayload);
            $ctxOk = stream_context_create(['http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nStripe-Signature: {$sigValid}",
                'content' => $whPayload,
                'ignore_errors' => true
            ]]);
            $wh1 = json_decode((string)@file_get_contents($apiBase . '?action=payment_webhook', false, $ctxOk), true);
            $wh2 = json_decode((string)@file_get_contents($apiBase . '?action=payment_webhook', false, $ctxOk), true);
            testAssert(($wh1['received'] ?? false) === true && ($wh1['result']['alreadyProcessed'] ?? true) === false, 'Pasarela: Webhook valido liquida cuota y genera recibo');
            testAssert(($wh2['received'] ?? false) === true && ($wh2['result']['alreadyProcessed'] ?? false) === true, 'Pasarela: Reintento de webhook es idempotente (sin doble recibo)');
        }

        // Checkout de licencia general del fraccionamiento (Admin local)
        $chkLic = apiCall('POST', 'create_checkout', ['type' => 'licencia', 'communityId' => 2], $admToken);
        $licSessId = (string)($chkLic['data']['sessionId'] ?? '');
        testAssert($chkLic['code'] === 201 && $licSessId !== '', 'Pasarela: Admin inicia checkout de licencia del fraccionamiento -> 201');
        testAssert(apiCall('POST', 'create_checkout', ['type' => 'licencia', 'communityId' => 2], $resToken)['code'] === 403, 'Pasarela: Residente bloqueado en checkout de licencia -> 403');

        // 10) Pantalla de Pago Propia (Stripe PaymentIntent + payment_intent.succeeded)
        $cuoPiRes = apiCall('POST', 'cuotas', [
            'communityId' => 2,
            'residentId'  => $resActiveId,
            'concept'     => "Cuota PaymentIntent QA {$ts}",
            'type'        => 'ordinaria',
            'amount'      => 720.00,
            'dueDate'     => date('Y-m-d', strtotime('+5 days'))
        ], $admToken);
        $cuoPiId = (int)($cuoPiRes['data']['id'] ?? 0);
        if ($cuoPiId > 0) {
            $piRes = apiCall('POST', 'create_payment_intent', ['type' => 'cuota', 'cuotaId' => $cuoPiId], $resToken);
            $piId = (string)($piRes['data']['intentId'] ?? '');
            $piSecret = (string)($piRes['data']['clientSecret'] ?? '');
            testAssert($piRes['code'] === 201 && $piId !== '' && $piSecret !== '' && abs((float)($piRes['data']['amount'] ?? 0) - 720.0) < 0.01, 'PaymentIntent: Residente crea intent de cuota con monto del servidor -> 201');

            $piWhPayload = json_encode([
                'type' => 'payment_intent.succeeded',
                'data' => ['object' => ['id' => $piId, 'status' => 'succeeded']]
            ]);
            $piSig = PaymentGatewayService::buildSignatureHeader($piWhPayload);
            $ctxPi = stream_context_create(['http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\nStripe-Signature: {$piSig}",
                'content' => $piWhPayload,
                'ignore_errors' => true
            ]]);
            $piWh1 = json_decode((string)@file_get_contents($apiBase . '?action=payment_webhook', false, $ctxPi), true);
            $piWh2 = json_decode((string)@file_get_contents($apiBase . '?action=payment_webhook', false, $ctxPi), true);
            testAssert(($piWh1['received'] ?? false) === true && ($piWh1['result']['alreadyProcessed'] ?? true) === false, 'PaymentIntent: Webhook payment_intent.succeeded liquida cuota y genera folio');
            testAssert(($piWh2['received'] ?? false) === true && ($piWh2['result']['alreadyProcessed'] ?? false) === true, 'PaymentIntent: Reintento de webhook payment_intent.succeeded es idempotente');

            $stRes = apiCall('GET', 'checkout_status', null, $resToken, '&session_id=' . urlencode($piId));
            testAssert($stRes['code'] === 200 && ($stRes['data']['status'] ?? '') === 'pagado' && !empty($stRes['data']['folio']), 'PaymentIntent: checkout_status devuelve status=pagado y folio REC-...');

            // Verificar que un residente suspendido (id_eu=3, qractivo_u='n') al pagar su cuota vencida por pasarela se reactiva COMPLETAMENTE (status=ACTIVE, canGenerateOwnQr=true, canInviteVisitors=true)
            $pastDuePi = date('Y-m-d', strtotime('-3 days'));
            $cuoSuspRes = apiCall('POST', 'cuotas', [
                'communityId' => 2,
                'residentId'  => $resActiveId,
                'concept'     => "Cuota Mora Reactivacion QA {$ts}",
                'type'        => 'ordinaria',
                'amount'      => 400.00,
                'dueDate'     => $pastDuePi
            ], $admToken);
            $cuoSuspId = (int)($cuoSuspRes['data']['id'] ?? 0);
            if ($cuoSuspId > 0) {
                $profBefore = apiCall('GET', 'my_profile', null, $resToken);
                testAssert(($profBefore['data']['membership']['status'] ?? '') === 'SUSPENDED', 'PaymentIntent: Residente con cuota vencida figura SUSPENDED antes del pago');
                $piSusp = apiCall('POST', 'create_payment_intent', ['type' => 'cuota', 'cuotaId' => $cuoSuspId], $resToken);
                $piSuspId = (string)($piSusp['data']['intentId'] ?? '');
                $piSuspWh = json_encode(['type' => 'payment_intent.succeeded', 'data' => ['object' => ['id' => $piSuspId, 'status' => 'succeeded']]]);
                $ctxSusp = stream_context_create(['http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\nStripe-Signature: " . PaymentGatewayService::buildSignatureHeader($piSuspWh),
                    'content' => $piSuspWh,
                    'ignore_errors' => true
                ]]);
                @file_get_contents($apiBase . '?action=payment_webhook', false, $ctxSusp);
                $profAfter = apiCall('GET', 'my_profile', null, $resToken);
                $memAfter = $profAfter['data']['membership'] ?? [];
                testAssert(($memAfter['status'] ?? '') === 'ACTIVE' && ($memAfter['canGenerateOwnQr'] ?? false) === true && ($memAfter['canInviteVisitors'] ?? false) === true, 'PaymentIntent: Tras pagar deuda vencida, my_profile devuelve ACTIVE + QR e Invitaciones habilitados');
                $qrAfterPay = apiCall('POST', 'generate_resident_pass', [], $resToken);
                testAssert($qrAfterPay['code'] === 200 && !empty($qrAfterPay['data']['qrPayload']), 'PaymentIntent: Tras pagar deuda vencida, residente genera su QR propio -> 200');

                // Seguridad: Reembolso / Contracargo (charge.refunded) revierte pago y vuelve a suspender QR
                $refWh = json_encode(['type' => 'charge.refunded', 'data' => ['object' => ['payment_intent' => $piSuspId]]]);
                $ctxRef = stream_context_create(['http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\nStripe-Signature: " . PaymentGatewayService::buildSignatureHeader($refWh),
                    'content' => $refWh,
                    'ignore_errors' => true
                ]]);
                $refRes = json_decode((string)@file_get_contents($apiBase . '?action=payment_webhook', false, $ctxRef), true);
                testAssert(($refRes['received'] ?? false) === true && ($refRes['reversed']['residentSuspended'] ?? false) === true, 'Seguridad Pagos: Webhook charge.refunded revierte pago y re-suspende QR del residente');
                $profRev = apiCall('GET', 'my_profile', null, $resToken);
                testAssert(($profRev['data']['membership']['status'] ?? '') === 'SUSPENDED', 'Seguridad Pagos: Tras charge.refunded, my_profile vuelve a SUSPENDED');
                // Limpiar cuota de prueba para dejar a residente@heylex.mx al corriente
                apiCall('DELETE', 'cuotas', ['id' => $cuoSuspId], $admToken, '&id=' . $cuoSuspId);
            }

            // Seguridad: Aislamiento multi-tenant (Admin de Comunidad 1 no puede ver checkout_status de Comunidad 2)
            if ($altToken !== '') {
                testAssert(apiCall('GET', 'checkout_status', null, $altToken, '&session_id=' . urlencode($piId))['code'] === 403, 'Seguridad Pagos: Admin de otro fraccionamiento bloqueado en checkout_status -> 403');
            }
        }

        // Seguridad: Validacion estricta de monto/moneda en webhook + Anti Open-Redirect
        $cuoSec = apiCall('POST', 'cuotas', [
            'communityId' => 2,
            'residentId'  => $resActiveId,
            'concept'     => "Cuota Seguridad Monto QA {$ts}",
            'type'        => 'ordinaria',
            'amount'      => 500.00,
            'dueDate'     => date('Y-m-d', strtotime('+10 days'))
        ], $admToken);
        $cuoSecId = (int)($cuoSec['data']['id'] ?? 0);
        if ($cuoSecId > 0) {
            if ($altToken !== '') {
                testAssert(apiCall('POST', 'create_payment_intent', ['type' => 'cuota', 'cuotaId' => $cuoSecId], $altToken)['code'] === 403, 'Seguridad Pagos: Admin de otro fraccionamiento bloqueado en create_payment_intent -> 403');
            }
            $chkOpenRedir = apiCall('POST', 'create_checkout', [
                'type' => 'cuota',
                'cuotaId' => $cuoSecId,
                'returnUrl' => 'https://evil.example/phishing'
            ], $resToken);
            testAssert(
                $chkOpenRedir['code'] === 201 && !str_contains((string)($chkOpenRedir['data']['checkoutUrl'] ?? ''), 'evil.example'),
                'Seguridad Pagos: Anti Open-Redirect rechaza dominio externo en returnUrl'
            );

            $piSec = apiCall('POST', 'create_payment_intent', ['type' => 'cuota', 'cuotaId' => $cuoSecId], $resToken);
            $piSecId = (string)($piSec['data']['intentId'] ?? '');
            if ($piSecId !== '') {
                // Monto parcial (1000 centavos < 50000 centavos) debe ser rechazado con 400
                $badAmtWh = json_encode(['type' => 'payment_intent.succeeded', 'data' => ['object' => ['id' => $piSecId, 'status' => 'succeeded', 'amount_received' => 1000, 'currency' => 'mxn']]]);
                $ctxBadAmt = stream_context_create(['http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\nStripe-Signature: " . PaymentGatewayService::buildSignatureHeader($badAmtWh),
                    'content' => $badAmtWh,
                    'ignore_errors' => true
                ]]);
                @file_get_contents($apiBase . '?action=payment_webhook', false, $ctxBadAmt);
                $badAmtCode = 0;
                if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) $badAmtCode = (int)$m[1];
                testAssert($badAmtCode === 400, 'Seguridad Pagos: Webhook con monto menor al adeudo es rechazado -> 400');

                // Divisa invalida (usd != mxn) debe ser rechazada con 400
                $badCurWh = json_encode(['type' => 'payment_intent.succeeded', 'data' => ['object' => ['id' => $piSecId, 'status' => 'succeeded', 'amount_received' => 50000, 'currency' => 'usd']]]);
                $ctxBadCur = stream_context_create(['http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\nStripe-Signature: " . PaymentGatewayService::buildSignatureHeader($badCurWh),
                    'content' => $badCurWh,
                    'ignore_errors' => true
                ]]);
                @file_get_contents($apiBase . '?action=payment_webhook', false, $ctxBadCur);
                $badCurCode = 0;
                if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) $badCurCode = (int)$m[1];
                testAssert($badCurCode === 400, 'Seguridad Pagos: Webhook con divisa distinta a MXN es rechazado -> 400');
            }
            apiCall('DELETE', 'cuotas', ['id' => $cuoSecId], $admToken, '&id=' . $cuoSecId);
        }

        // Seguridad: Rate Limiting anti card-testing (> 10 intentos en 10 min -> 429) usando residente temporal QA (restaurando licencia original primero para tener cupo libre)
        if ($origLicId > 0) {
            apiCall('PUT', 'communities', ['communityId' => 2, 'licenseId' => $origLicId], $genToken);
        }
        $cRlRes = apiCall('POST', 'users', [
            'role' => 'RESIDENTE', 'communityId' => 2, 'firstName' => 'QA', 'lastName' => 'RateLimit',
            'email' => "qa_rl_{$ts}@heylex.mx", 'password' => 'Pass1234!'
        ], $admToken);
        $rlUid = (int)($cRlRes['data']['user']['id'] ?? 0);
        testAssert($rlUid > 0, 'Seguridad Pagos: Residente temporal QA creado para prueba de Rate Limiting -> 200');
        if ($rlUid > 0) {
            $createdIds[] = $rlUid;
            $rlLogin = apiCall('POST', 'login', ['email' => "qa_rl_{$ts}@heylex.mx", 'password' => 'Pass1234!']);
            $rlToken = (string)($rlLogin['data']['token'] ?? '');
            $cuoRl = apiCall('POST', 'cuotas', [
                'communityId' => 2, 'residentId' => $rlUid, 'concept' => "Cuota RL {$ts}", 'type' => 'ordinaria', 'amount' => 100.00, 'dueDate' => date('Y-m-d', strtotime('+5 days'))
            ], $admToken);
            $cuoRlId = (int)($cuoRl['data']['id'] ?? 0);
            if ($rlToken !== '' && $cuoRlId > 0) {
                $hit429 = false;
                for ($r = 0; $r < 12; $r++) {
                    $rTry = apiCall('POST', 'create_payment_intent', ['type' => 'cuota', 'cuotaId' => $cuoRlId], $rlToken);
                    if ($rTry['code'] === 429) {
                        $hit429 = true;
                        break;
                    }
                }
                testAssert($hit429, 'Seguridad Pagos: Rate Limiting anti card-testing bloquea rafaga con 429 Too Many Requests');
                apiCall('DELETE', 'cuotas', ['id' => $cuoRlId], $admToken, '&id=' . $cuoRlId);
            }
        }

        // Seguridad: status diagnostica 3DS2 configurado (automatic)
        $stDiag = apiCall('GET', 'status');
        testAssert(($stDiag['data']['payment_gateway']['threeDSecureMode'] ?? '') === 'automatic', 'Seguridad Pagos: Diagnóstico reporta 3D Secure 2 en modo automatic');

        $piLic = apiCall('POST', 'create_payment_intent', ['type' => 'licencia', 'communityId' => 2], $admToken);
        testAssert($piLic['code'] === 201 && !empty($piLic['data']['intentId']) && !empty($piLic['data']['clientSecret']), 'PaymentIntent: Admin crea intent de licencia del fraccionamiento -> 201');
        testAssert(apiCall('POST', 'create_payment_intent', ['type' => 'licencia', 'communityId' => 2], $resToken)['code'] === 403, 'PaymentIntent: Residente bloqueado en intent de licencia -> 403');

        // 10) Paquete A (#2 Auditoría Administrativa y #3 Comprobantes SPEI 1-Clic)
        // 1x1 PNG válido (base64)
        $validPngB64 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $fakePhpB64  = 'data:text/plain;base64,' . base64_encode('<?php echo "hacked"; ?>');

        $cuoSpeiRes = apiCall('POST', 'cuotas', [
            'communityId' => 2,
            'residentId'  => $resActiveId,
            'concept'     => "Cuota SPEI Prueba QA {$ts}",
            'type'        => 'ordinaria',
            'amount'      => 620.00,
            'dueDate'     => date('Y-m-d', strtotime('-2 days'))
        ], $admToken);
        $cuoSpeiId = (int)($cuoSpeiRes['data']['id'] ?? 0);
        if ($cuoSpeiId > 0) {
            testAssert(
                apiCall('POST', 'upload_payment_proof', ['cuotaId' => $cuoSpeiId, 'reference' => 'HACK', 'proofBase64' => $fakePhpB64], $resToken)['code'] === 400,
                'Paquete A (#3): upload_payment_proof rechaza archivo PHP/no permitido -> 400'
            );
            testAssert(
                apiCall('POST', 'upload_payment_proof', ['cuotaId' => $cuoSpeiId, 'reference' => 'AJENO', 'proofBase64' => $validPngB64], $suspToken)['code'] === 403,
                'Paquete A (#3): Residente bloqueado al subir comprobante SPEI de otro residente -> 403'
            );
            $upOk = apiCall('POST', 'upload_payment_proof', ['cuotaId' => $cuoSpeiId, 'reference' => "SPEIQA{$ts}", 'proofBase64' => $validPngB64], $resToken);
            $proofPayId = (int)($upOk['data']['paymentId'] ?? 0);
            testAssert($upOk['code'] === 200 && $proofPayId > 0 && ($upOk['data']['status'] ?? '') === 'en_revision', 'Paquete A (#3): Residente sube comprobante SPEI valido -> 200 (en_revision)');
            testAssert(
                apiCall('POST', 'upload_payment_proof', ['cuotaId' => $cuoSpeiId, 'reference' => 'DUP', 'proofBase64' => $validPngB64], $resToken)['code'] === 409,
                'Paquete A (#3): Impide subir comprobante duplicado mientras existe uno en revision -> 409'
            );

            if ($proofPayId > 0) {
                if ($altToken !== '') {
                    testAssert(apiCall('POST', 'review_payment_proof', ['paymentId' => $proofPayId, 'decision' => 'approve'], $altToken)['code'] === 403, 'Paquete A (#3): Admin de otro fraccionamiento bloqueado al validar SPEI -> 403');
                }
                // Primero rechazar y verificar que el residente puede volver a subir
                $rejRes = apiCall('POST', 'review_payment_proof', ['paymentId' => $proofPayId, 'decision' => 'reject', 'notes' => 'Imagen borrosa QA'], $admToken);
                testAssert($rejRes['code'] === 200 && ($rejRes['data']['status'] ?? '') === 'rechazado', 'Paquete A (#3): Admin rechaza comprobante SPEI con motivo -> 200');

                // Residente sube nuevo comprobante y Admin aprueba en 1 clic -> folio REC-... + QR reactivado
                $upOk2 = apiCall('POST', 'upload_payment_proof', ['cuotaId' => $cuoSpeiId, 'reference' => "SPEIOK{$ts}", 'proofBase64' => $validPngB64], $resToken);
                $proofPayId2 = (int)($upOk2['data']['paymentId'] ?? 0);
                testAssert($upOk2['code'] === 200 && $proofPayId2 > 0, 'Paquete A (#3): Tras rechazo, residente reenvia comprobante SPEI -> 200');
                if ($proofPayId2 > 0) {
                    $appRes = apiCall('POST', 'review_payment_proof', ['paymentId' => $proofPayId2, 'decision' => 'approve', 'notes' => 'Verificado en banca'], $admToken);
                    testAssert(
                        $appRes['code'] === 200 && ($appRes['data']['status'] ?? '') === 'verificado' && str_starts_with((string)($appRes['data']['folio'] ?? ''), 'REC-') && ($appRes['data']['residentReactivated'] ?? false) === true,
                        'Paquete A (#3): Admin aprueba SPEI en 1 clic, emite folio REC-... y reactiva QR automaticamente -> 200'
                    );
                }
            }
        }

        // Auditoria forense: Admin consulta appauditoria y ve acciones registradas; Admin de otra comunidad bloqueado en id_se=2
        $audRes = apiCall('GET', 'audit_logs', null, $admToken, '&id_se=2&module=finanzas');
        testAssert($audRes['code'] === 200 && count($audRes['data']['logs'] ?? []) > 0, 'Paquete A (#2): Bitacora forense audit_logs registra acciones administrativas -> 200');
        if ($altToken !== '') {
            testAssert(apiCall('GET', 'audit_logs', null, $altToken, '&id_se=2')['code'] === 403, 'Paquete A (#2): Admin de otro fraccionamiento bloqueado en audit_logs -> 403');
        }

        // 11) Paquete B (#4 Reservaciones, #5 Padrón Vehículos en Caseta, #8 Incidencias y SOS)
        $ameBookRes = apiCall('POST', 'amenidades', [
            'communityId' => 2,
            'name'        => "Palapa Reservas QA {$ts}",
            'type'        => 'Inmueble',
            'capacity'    => 20,
            'cost'        => 350.00,
            'status'      => 'disponible'
        ], $admToken);
        $ameBookId = (int)($ameBookRes['data']['amenidad']['id_rec'] ?? 0);
        if ($ameBookId > 0) {
            $resDate = date('Y-m-d', strtotime('+3 days'));
            testAssert(
                apiCall('POST', 'reservations', ['amenidadId' => $ameBookId, 'date' => $resDate, 'startTime' => '14:00', 'endTime' => '18:00', 'guests' => 5], $suspToken)['code'] === 403,
                'Paquete B (#4): Residente moroso/suspendido bloqueado para reservar amenidades -> 403'
            );
            $bookOk = apiCall('POST', 'reservations', ['amenidadId' => $ameBookId, 'date' => $resDate, 'startTime' => '14:00', 'endTime' => '18:00', 'guests' => 10, 'notes' => 'QA Reserva'], $resToken);
            $bookId = (int)($bookOk['data']['reservation']['id'] ?? 0);
            $bookCuotaId = (int)($bookOk['data']['reservation']['cuotaId'] ?? 0);
            testAssert(
                $bookOk['code'] === 200 && $bookId > 0 && $bookCuotaId > 0 && ($bookOk['data']['reservation']['status'] ?? '') === 'pendiente_pago',
                'Paquete B (#4): Residente reserva amenidad con costo -> pendiente_pago y genera cuota automatica'
            );
            testAssert(
                apiCall('POST', 'reservations', ['amenidadId' => $ameBookId, 'date' => $resDate, 'startTime' => '16:00', 'endTime' => '19:00', 'guests' => 4], $resToken)['code'] === 409,
                'Paquete B (#4): Anti-traslape rechaza reserva empalmada en mismo horario -> 409'
            );
            $slotsRes = apiCall('GET', 'reservations', null, $resToken, "&slots=1&amenidadId={$ameBookId}&date={$resDate}");
            testAssert($slotsRes['code'] === 200 && count($slotsRes['data']['slots'] ?? []) === 1, 'Paquete B (#4): Consulta de disponibilidad devuelve bloque ocupado -> 200');
            if ($bookId > 0) {
                $canBook = apiCall('PUT', 'reservations', ['id' => $bookId, 'status' => 'cancelada'], $resToken, "&id={$bookId}");
                testAssert($canBook['code'] === 200 && ($canBook['data']['reservation']['status'] ?? '') === 'cancelada', 'Paquete B (#4): Residente cancela su reservacion y libera horario -> 200');
            }
            apiCall('DELETE', 'amenidades', ['id' => $ameBookId], $admToken, "&id={$ameBookId}");
        }

        // #5 Padron de Vehiculos + Verificacion por placa en Caseta
        $plateQa = 'QA-' . substr((string)$ts, -4) . '-B';
        $vehOk = apiCall('POST', 'vehicles', ['plate' => $plateQa, 'brand' => 'Toyota', 'model' => 'Corolla', 'color' => 'Blanco', 'year' => '2025'], $resToken);
        $vehId = (int)($vehOk['data']['vehicle']['id'] ?? 0);
        testAssert($vehOk['code'] === 200 && $vehId > 0, 'Paquete B (#5): Residente registra vehiculo con placas en padron -> 200');
        testAssert(
            apiCall('POST', 'vehicles', ['plate' => $plateQa, 'brand' => 'Nissan', 'model' => 'Versa'], $resToken)['code'] === 409,
            'Paquete B (#5): Bloquea placa duplicada activa en el mismo fraccionamiento -> 409'
        );
        if ($vehId > 0) {
            $plateVerify = apiCall('POST', 'verify_pass', ['qrPayload' => $plateQa], $grdToken);
            testAssert(
                $plateVerify['code'] === 200 && ($plateVerify['data']['permitted'] ?? false) === true && !empty($plateVerify['data']['vehicles']),
                'Paquete B (#5): Caseta verifica acceso buscando directamente por placa registrada y lista vehiculos -> 200'
            );
            testAssert(apiCall('DELETE', 'vehicles', ['id' => $vehId], $suspToken, "&id={$vehId}")['code'] === 403, 'Paquete B (#5): Otro residente bloqueado al eliminar vehiculo ajeno -> 403');
            testAssert(apiCall('DELETE', 'vehicles', ['id' => $vehId], $resToken, "&id={$vehId}")['code'] === 200, 'Paquete B (#5): Residente elimina su vehiculo -> 200');
        }

        // #8 Incidencias y Boton de Emergencia SOS a Caseta (nunca bloqueado por mora)
        $sosRes = apiCall('POST', 'incidents', ['type' => 'emergencia', 'title' => "SOS QA {$ts}", 'description' => 'Prueba alerta emergencia a Caseta'], $suspToken);
        $sosId = (int)($sosRes['data']['incident']['id'] ?? 0);
        testAssert(
            $sosRes['code'] === 200 && $sosId > 0 && ($sosRes['data']['incident']['priority'] ?? '') === 'critica',
            'Paquete B (#8): Alerta SOS funciona incluso para residente suspendido (prioridad critica) -> 200'
        );
        if ($sosId > 0) {
            $grdSos = apiCall('GET', 'incidents', null, $grdToken, '&onlyActiveEmergencies=1');
            $foundSos = false;
            foreach (($grdSos['data']['incidents'] ?? []) as $it) {
                if ((int)($it['id'] ?? 0) === $sosId) $foundSos = true;
            }
            testAssert($grdSos['code'] === 200 && $foundSos, 'Paquete B (#8): Caseta recibe alerta SOS activa en tiempo real -> 200');
            testAssert(apiCall('PUT', 'incidents', ['id' => $sosId, 'status' => 'resuelto'], $suspToken)['code'] === 403, 'Paquete B (#8): Residente no puede cerrar su propia incidencia -> 403');
            $resSos = apiCall('PUT', 'incidents', ['id' => $sosId, 'status' => 'resuelto', 'response' => 'Atendido QA en Caseta'], $grdToken);
            testAssert($resSos['code'] === 200 && ($resSos['data']['incident']['status'] ?? '') === 'resuelto', 'Paquete B (#8): Guardia atiende y resuelve alerta SOS -> 200');
        }

        // ==================== PAQUETE C (#6 NOTIFICACIONES SMTP/IN-APP · #7 MENSUALIDADES + GRÁFICAS) ====================
        $histRes = apiCall('GET', 'finance_history', null, $admToken, '&months=6');
        testAssert(
            $histRes['code'] === 200 && count($histRes['data']['series'] ?? []) === 6 && isset($histRes['data']['summary']['avgRate']),
            'Paquete C (#7): GET finance_history devuelve serie de 6 meses y resumen ejecutivo -> 200'
        );
        testAssert(apiCall('GET', 'finance_history', null, $resToken)['code'] === 403, 'Paquete C (#7): Residente bloqueado en finance_history -> 403');
        testAssert(apiCall('POST', 'generate_monthly_cuotas', ['period' => '2028-04'], $resToken)['code'] === 403, 'Paquete C (#7): Residente bloqueado en generate_monthly_cuotas -> 403');

        $cfgGet = apiCall('GET', 'generate_monthly_cuotas', null, $admToken);
        testAssert($cfgGet['code'] === 200 && !empty($cfgGet['data']['defaultPeriod']), 'Paquete C (#7): GET generate_monthly_cuotas devuelve configuracion mensual -> 200');

        $qaPeriod = '2028-04';
        $mc1 = apiCall('POST', 'generate_monthly_cuotas', [
            'period' => $qaPeriod,
            'conceptBase' => 'Mantenimiento QA Mensual',
            'amount' => 1950,
            'dueDay' => 15,
            'saveConfig' => false,
            'notifyEmail' => false
        ], $admToken);
        testAssert(
            $mc1['code'] === 200 && (int)($mc1['data']['createdCount'] ?? 0) >= 1,
            'Paquete C (#7): Emision mensual genera cuotas para residentes activos -> 200'
        );

        $mc2 = apiCall('POST', 'generate_monthly_cuotas', [
            'period' => $qaPeriod,
            'conceptBase' => 'Mantenimiento QA Mensual',
            'amount' => 1950,
            'dueDay' => 15,
            'saveConfig' => false,
            'notifyEmail' => false
        ], $admToken);
        testAssert(
            $mc2['code'] === 200 && (int)($mc2['data']['createdCount'] ?? -1) === 0 && (int)($mc2['data']['skippedCount'] ?? 0) >= 1,
            'Paquete C (#7): Segunda emision del mismo periodo YYYY-MM es 100% idempotente (0 duplicados) -> 200'
        );

        // Limpiar cuotas QA del periodo futuro 2028-04
        $cuotasAll = apiCall('GET', 'cuotas', null, $admToken);
        foreach (($cuotasAll['data']['cuotas'] ?? []) as $cq) {
            if (($cq['dueDate'] ?? '') === '2028-04-15' && str_contains((string)($cq['concept'] ?? ''), 'Mantenimiento QA Mensual')) {
                apiCall('DELETE', 'cuotas', ['id' => (int)$cq['id']], $admToken, '&id=' . (int)$cq['id']);
            }
        }

        // #6 Notificaciones in-app + SMTP: residente recibe alerta de cuota emitida y puede marcarla leida
        $notRes1 = apiCall('GET', 'notifications', null, $resToken);
        $hasCuotaNotif = false;
        foreach (($notRes1['data']['notifications'] ?? []) as $nt) {
            if (($nt['type'] ?? '') === 'cuota' && str_contains((string)($nt['title'] ?? ''), 'Mantenimiento QA Mensual')) {
                $hasCuotaNotif = true;
                break;
            }
        }
        testAssert($notRes1['code'] === 200 && $hasCuotaNotif, 'Paquete C (#6): Residente recibe notificacion automatica al emitirse su mensualidad -> 200');

        $markRead = apiCall('POST', 'notifications', ['markAllRead' => true], $resToken);
        $notRes2 = apiCall('GET', 'notifications', null, $resToken);
        testAssert($markRead['code'] === 200 && (int)($notRes2['data']['unreadCount'] ?? -1) === 0, 'Paquete C (#6): Residente marca notificaciones como leidas (unreadCount = 0) -> 200');

        // #6 Caseta: ingreso de visitante genera notificacion automatica al residente anfitrion
        $resUid = (int)($resLogin['data']['user']['id'] ?? 0);
        if ($resUid > 0) {
            $recVis = apiCall('POST', 'record_access', [
                'type' => 'VISITANTE',
                'residentId' => $resUid,
                'visitorName' => "Paqueteria QA {$ts}",
                'direction' => 'ENTRADA',
                'result' => 'PERMITTED',
                'reason' => 'Entrega QA Paquete C'
            ], $grdToken);
            $notResVis = apiCall('GET', 'notifications', null, $resToken);
            $hasVisNotif = false;
            foreach (($notResVis['data']['notifications'] ?? []) as $nt) {
                if (($nt['type'] ?? '') === 'visita' && str_contains((string)($nt['title'] ?? ''), "Paqueteria QA {$ts}")) {
                    $hasVisNotif = true;
                    break;
                }
            }
            testAssert($recVis['code'] === 200 && $hasVisNotif, 'Paquete C (#6): Cruce de visitante en Caseta notifica automaticamente al residente anfitrion -> 200');
        }

        // #6 Lead B2B genera notificacion automatica para Admin General
        $notGen = apiCall('GET', 'notifications', null, $genToken);
        $hasLeadNotif = false;
        foreach (($notGen['data']['notifications'] ?? []) as $nt) {
            if (($nt['type'] ?? '') === 'lead') {
                $hasLeadNotif = true;
                break;
            }
        }
        testAssert($notGen['code'] === 200 && $hasLeadNotif, 'Paquete C (#6): Admin General recibe notificacion de Lead B2B -> 200');

        // #6 Diagnostico SMTP protegido por RBAC
        testAssert(apiCall('POST', 'test_smtp', ['toEmail' => 'residente@heylex.mx'], $resToken)['code'] === 403, 'Paquete C (#6): Residente bloqueado en test_smtp -> 403');
        $smtpTest = apiCall('POST', 'test_smtp', ['toEmail' => 'admin@heylex.mx'], $admToken);
        testAssert($smtpTest['code'] === 200 && array_key_exists('configured', $smtpTest['data'] ?? []), 'Paquete C (#6): Admin puede consultar/probar diagnostico SMTP -> 200');
    } finally {
        foreach ($createdIds as $uid) {
            apiCall('DELETE', 'users', ['id' => $uid], $genToken, '&id=' . $uid);
        }
        if ($newCommId > 0) {
            apiCall('DELETE', 'communities', ['communityId' => $newCommId], $genToken, '&id_se=' . $newCommId);
        }
        if ($newLicId > 0) {
            apiCall('PUT', 'communities', ['communityId' => 2, 'licenseId' => $origLicId], $genToken);
            apiCall('DELETE', 'licenses', ['id' => $newLicId], $genToken, '&id=' . $newLicId);
        }
        if ($newPlanId > 0) {
            apiCall('DELETE', 'plans', ['id' => $newPlanId], $genToken, '&id=' . $newPlanId);
        }
        if ($leadId > 0) {
            apiCall('DELETE', 'leads', null, $genToken, '&id=' . $leadId);
        }
    }
}

echo "\n=================================================================\n";
echo " RESUMEN: {$passed} PASS | {$failed} FAIL\n";
if ($failed > 0) {
    echo " FALLOS:\n";
    foreach ($failures as $f) {
        echo "  - {$f}\n";
    }
}
echo "=================================================================\n";
exit($failed > 0 ? 1 : 0);
