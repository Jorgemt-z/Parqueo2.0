<?php
// ─── Configuración de la base de datos ───────────────────────────────────────
// Los valores se leen de variables de entorno (útil para Docker o un hosting).
// Si no existen, se usan los valores por defecto de XAMPP.

define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
define('DB_NAME', getenv('DB_NAME') ?: 'parqeo');
define('DB_PORT', (int) (getenv('DB_PORT') ?: 3306));

date_default_timezone_set('America/Bogota');

// Los errores de MySQL lanzan excepciones en lugar de fallar en silencio
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    $conn->set_charset('utf8mb4');
    // MySQL usa la misma zona horaria que PHP para NOW() y CURDATE()
    $conn->query("SET time_zone = '-05:00'");
} catch (mysqli_sql_exception $e) {
    error_log('[Parqeo] Error de conexión: ' . $e->getMessage());
    http_response_code(500);
    exit('No se pudo conectar a la base de datos. Revisa la configuración en conexion.php.');
}
