<?php
// backend/config/env.php
declare(strict_types=1);

/**
 * Carga variables de entorno desde:
 *  1) backend/config/env.local.php (desarrollo local o archivo en el proyecto, no versionado)
 *  2) <directorio_padre>/heylex.env.php (un nivel arriba de public_html en Hostinger, sobrevive a Git Deploy)
 * Las variables ya definidas en el entorno del servidor tienen prioridad.
 */
if (!function_exists('heylex_env_source')) {
    function heylex_env_source(): string {
        return (string)($GLOBALS['__HEYLEX_ENV_SOURCE'] ?? 'none');
    }
}

if (!function_exists('heylex_env')) {
    function heylex_env(string $key, ?string $default = null): ?string {
        $val = getenv($key);
        if ($val !== false) {
            return (string)$val;
        }
        if (array_key_exists($key, $_ENV) && $_ENV[$key] !== null) {
            return (string)$_ENV[$key];
        }
        if (array_key_exists($key, $_SERVER) && is_scalar($_SERVER[$key])) {
            return (string)$_SERVER[$key];
        }
        $loaded = $GLOBALS['__HEYLEX_ENV'] ?? [];
        if (is_array($loaded) && array_key_exists($key, $loaded) && $loaded[$key] !== null) {
            return (string)$loaded[$key];
        }
        return $default;
    }
}

(static function (): void {
    static $loaded = false;
    if ($loaded) {
        return;
    }
    $loaded = true;
    $GLOBALS['__HEYLEX_ENV'] = [];
    $GLOBALS['__HEYLEX_ENV_SOURCE'] = 'none';

    $candidates = [
        'local'        => __DIR__ . '/env.local.php',
        'local_heylex' => __DIR__ . '/heylex.env.php',
        'parent'       => dirname(__DIR__, 3) . '/heylex.env.php',
    ];

    $file = null;
    foreach ($candidates as $source => $path) {
        if (is_file($path) && is_readable($path)) {
            $file = $path;
            $GLOBALS['__HEYLEX_ENV_SOURCE'] = $source;
            break;
        }
    }

    if ($file === null) {
        return;
    }

    $vars = require $file;
    if (!is_array($vars)) {
        return;
    }

    foreach ($vars as $key => $value) {
        if (!is_string($key)) {
            continue;
        }
        $strVal = (string)$value;
        $GLOBALS['__HEYLEX_ENV'][$key] = $strVal;
        if (getenv($key) === false) {
            @putenv($key . '=' . $strVal);
        }
        if (!array_key_exists($key, $_ENV)) {
            $_ENV[$key] = $strVal;
        }
        if (!array_key_exists($key, $_SERVER)) {
            $_SERVER[$key] = $strVal;
        }
    }
})();

