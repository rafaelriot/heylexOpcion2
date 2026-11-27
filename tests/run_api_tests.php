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

$admLogin = apiCall('POST', 'login', ['email' => 'admin@heylex.mx', 'password' => 'admin123']);
$admToken = (string)($admLogin['data']['token'] ?? '');
testAssert($admLogin['code'] === 200 && $admToken !== '', 'Login ADMINISTRADOR (admin@heylex.mx) -> 200');
$admRole = (string)($admLogin['data']['user']['role'] ?? '');
testAssert($admRole === 'ADMINISTRADOR', 'Rol admin@heylex.mx === ADMINISTRADOR', "actual={$admRole}");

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
    testAssert(apiCall('GET', 'licenses', null, $admToken)['code'] === 403, 'Admin local bloqueado en Planes y Licencias -> 403');
    testAssert(apiCall('GET', 'enrollment_codes', null, $admToken)['code'] === 403, 'Admin local bloqueado en Codigos de Enrolamiento -> 403');
}

testAssert(apiCall('GET', 'licenses', null, $genToken)['code'] === 200, 'Admin General accede a Planes y Licencias -> 200');
testAssert(apiCall('GET', 'enrollment_codes', null, $genToken, '&id_se=2')['code'] === 200, 'Admin General accede a Codigos de Enrolamiento -> 200');
testAssert(apiCall('GET', 'guard_visits', null, $grdToken)['code'] === 200, 'Guardia consulta visitas del dia -> 200');
testAssert(apiCall('GET', 'licenses', null, $grdToken)['code'] === 403, 'Guardia bloqueado en Licencias -> 403');

// -----------------------------------------------------------------------------
// 4. FINANZAS, QR Y VALIDACION PUBLICA / CASETA
// -----------------------------------------------------------------------------
echo "\n4) Finanzas, generacion de QR y validacion por link ?qr=\n";
testAssert(apiCall('GET', 'finance_metrics', null, $genToken, '&id_se=2')['code'] === 200, 'Metricas financieras -> 200');
testAssert(apiCall('GET', 'cuotas', null, $resToken)['code'] === 200, 'Residente consulta sus cuotas -> 200');

$resQr = apiCall('POST', 'generate_resident_pass', [], $resToken);
testAssert($resQr['code'] === 200 && !empty($resQr['data']['qrPayload']), 'Residente activo genera QR propio -> 200');

$suspQr = apiCall('POST', 'generate_resident_pass', [], $suspToken);
testAssert($suspQr['code'] === 403, 'Residente vencido bloqueado en QR propio -> 403');

$suspInv = apiCall('POST', 'invitations', ['visitorName' => 'Visita Bloqueada QA'], $suspToken);
testAssert($suspInv['code'] === 403, 'Residente vencido bloqueado en QR de visitante -> 403');

if (!empty($resQr['data']['qrPayload'])) {
    $qrLink = $baseHost . '/caseta.html?qr=' . urlencode((string)$resQr['data']['qrPayload']);
    $pubVerify = apiCall('GET', 'verify_qr_link', null, null, '&qr=' . urlencode($qrLink));
    testAssert(
        $pubVerify['code'] === 200 && ($pubVerify['data']['valid'] ?? false) === true && !isset($pubVerify['data']['debtAmount']) && !isset($pubVerify['data']['phone']),
        'verify_qr_link publico valida URL completa sin exponer telefono ni adeudo'
    );
    $grdVerify = apiCall('POST', 'verify_pass', ['qrPayload' => $qrLink], $grdToken);
    testAssert($grdVerify['code'] === 200 && ($grdVerify['data']['permitted'] ?? false) === true, 'Guardia verify_pass extrae ?qr= de URL y autoriza acceso');
}

// -----------------------------------------------------------------------------
// 5. PRUEBAS CRUD COMPLETAS (SOLO EN MODO LOCAL, CON LIMPIEZA EN FINALLY)
// -----------------------------------------------------------------------------
if (!$smokeOnly && $admRole === 'ADMINISTRADOR') {
    echo "\n5) Pruebas CRUD completas (Licencias, Usuarios, Enrolamiento) con limpieza automatica\n";
    $origLicId = 0;
    foreach ($genComms['data']['communities'] ?? [] as $c) {
        if ((int)($c['serviceId'] ?? 0) === 2) {
            $origLicId = (int)($c['licenseId'] ?? 0);
            break;
        }
    }

    $newLicId = 0;
    $createdIds = [];
    try {
        // 5a. Licencias: nace inactivo -> activate_license 400 -> Admin General marca activo -> activate_license 200
        $licKey = 'HLX-QA-' . strtoupper(bin2hex(random_bytes(3)));
        $licRes = apiCall('POST', 'licenses', ['plan' => 'Plan QA Auto', 'key' => $licKey, 'maxActivations' => 50], $genToken);
        $newLicId = (int)($licRes['data']['license']['id'] ?? 0);
        testAssert($licRes['code'] === 200 && ($licRes['data']['license']['status'] ?? '') === 'inactivo', 'Nueva licencia creada por Admin General nace inactivo');
        testAssert(apiCall('POST', 'activate_license', ['code' => $licKey, 'communityId' => 2], $admToken)['code'] === 400, 'activate_license rechaza licencia inactiva (400)');

        $licAct = apiCall('PUT', 'licenses', ['id' => $newLicId, 'plan' => 'Plan QA Auto', 'key' => $licKey, 'status' => 'activo', 'maxActivations' => 50], $genToken);
        testAssert($licAct['code'] === 200, 'Admin General activa licencia tras pago (activo)');
        $actOk = apiCall('POST', 'activate_license', ['code' => $licKey, 'communityId' => 2], $admToken);
        testAssert($actOk['code'] === 200 && ($actOk['data']['communityLicense']['isActive'] ?? false) === true, 'Admin local activa licencia pagada con codigo -> 200');

        // 5b. Usuarios: Admin local CRUD de Residente y Guardia, bloqueado en Administrador
        $ts = time();
        $cRes = apiCall('POST', 'users', [
            'role' => 'RESIDENTE', 'communityId' => 2, 'firstName' => 'QA', 'lastName' => 'Residente',
            'email' => "qa_res_{$ts}@heylex.mx", 'password' => 'Pass1234!'
        ], $admToken);
        testAssert($cRes['code'] === 200, 'Admin local crea RESIDENTE -> 200');
        if (!empty($cRes['data']['user']['id'])) $createdIds[] = (int)$cRes['data']['user']['id'];

        $cGrd = apiCall('POST', 'users', [
            'role' => 'GUARDIA', 'communityId' => 2, 'firstName' => 'QA', 'lastName' => 'Guardia',
            'email' => "qa_grd_{$ts}@heylex.mx", 'password' => 'Pass1234!'
        ], $admToken);
        testAssert($cGrd['code'] === 200, 'Admin local crea GUARDIA -> 200');
        $grdId = (int)($cGrd['data']['user']['id'] ?? 0);
        if ($grdId > 0) $createdIds[] = $grdId;

        $eGrd = apiCall('PUT', 'users', [
            'id' => $grdId, 'role' => 'GUARDIA', 'communityId' => 2, 'firstName' => 'QAEdit', 'lastName' => 'Guardia',
            'email' => "qa_grd_{$ts}@heylex.mx"
        ], $admToken);
        testAssert($eGrd['code'] === 200, 'Admin local edita GUARDIA -> 200');

        testAssert(apiCall('POST', 'users', [
            'role' => 'ADMINISTRADOR', 'communityId' => 2, 'firstName' => 'No', 'lastName' => 'Permitido',
            'email' => "qa_no_{$ts}@heylex.mx", 'password' => 'Pass1234!'
        ], $admToken)['code'] === 403, 'Admin local bloqueado al crear ADMINISTRADOR -> 403');
        testAssert(apiCall('DELETE', 'users', ['id' => 1652], $admToken, '&id=1652')['code'] === 403, 'Admin local bloqueado al eliminar ADMINISTRADOR -> 403');

        // 5c. Codigo de enrolamiento con validacion de fraccionamiento
        $enr = apiCall('POST', 'enrollment_codes', ['communityId' => 2, 'type' => 'residente', 'maxUses' => 1, 'days' => 7], $genToken);
        $enrCode = (string)($enr['data']['code'] ?? '');
        testAssert($enr['code'] === 200 && $enrCode !== '', 'Admin General genera codigo de enrolamiento -> 200');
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
    } finally {
        if ($origLicId > 0) {
            apiCall('PUT', 'communities', ['id' => 2, 'licenseId' => $origLicId], $genToken);
        }
        foreach ($createdIds as $uid) {
            apiCall('DELETE', 'users', ['id' => $uid], $genToken, '&id=' . $uid);
        }
        if ($newLicId > 0) {
            apiCall('DELETE', 'licenses', ['id' => $newLicId], $genToken, '&id=' . $newLicId);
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
