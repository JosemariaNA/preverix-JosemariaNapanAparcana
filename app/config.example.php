<?php
declare(strict_types=1);

/**
 * PREVERIX PMV — Plantilla de configuración (sin credenciales reales).
 * Copie este archivo a `app/config.php` y complete sus valores locales.
 * `app/config.php` y `.env` están excluidos del control de versiones en `.gitignore`.
 */

/**
 * Carga variables desde `.env` en la raíz del proyecto si existe, sin librerías externas.
 */
function cargarVariablesEntorno(string $rutaEnv): void
{
    if (!is_readable($rutaEnv)) {
        return;
    }

    $lineas = file($rutaEnv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lineas === false) {
        return;
    }

    foreach ($lineas as $linea) {
        $limpia = trim($linea);
        if ($limpia === '' || str_starts_with($limpia, '#') || !str_contains($limpia, '=')) {
            continue;
        }

        [$clave, $valor] = explode('=', $limpia, 2);
        $clave = trim($clave);
        $valor = trim($valor, " \t\n\r\0\x0B\"'");

        if ($clave !== '' && getenv($clave) === false) {
            putenv("{$clave}={$valor}");
            $_ENV[$clave] = $valor;
        }
    }
}

cargarVariablesEntorno(dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env');

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'preverix');
define('DB_USER', getenv('DB_USER') ?: 'TU_USUARIO_MYSQL_AQUI');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : 'TU_PASSWORD_MYSQL_AQUI');
define('DB_CHARSET', 'utf8mb4');

define('GEMINI_API_KEY', getenv('GEMINI_API_KEY') ?: 'TU_GEMINI_API_KEY_AQUI');
define('N8N_WEBHOOK_URL', getenv('N8N_WEBHOOK_URL') ?: 'http://localhost:5678/webhook/estratega-r01');

/**
 * Devuelve una instancia única de PDO configurada con ERRMODE_EXCEPTION
 * y sentencias preparadas nativas (ATTR_EMULATE_PREPARES = false).
 */
function obtenerConexionPDO(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST,
        DB_PORT,
        DB_NAME,
        DB_CHARSET
    );

    $opciones = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $opciones);
    return $pdo;
}
