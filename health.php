<?php
/**
 * health.php — System status, database connectivity, and endpoint health checks for Zoloverse.
 */

declare(strict_types=1);
define('ZOLOVERSE_SKIP_EAGER_DB', true);
require_once __DIR__ . '/includes/init.php';

$status = 'operational';
$services = [];
$schemaReady = false;
$dbErrorCode = null;
$dbHint = null;

try {
    $db = db(true);
    $db->query('SELECT 1');
    $services['database'] = [
        'status' => 'up',
        'label'  => (DB_DRIVER === 'pgsql' ? 'PostgreSQL' : 'MySQL / MariaDB'),
    ];

    try {
        $db->query('SELECT 1 FROM users LIMIT 1');
        $db->query('SELECT 1 FROM services LIMIT 1');
        $db->query('SELECT 1 FROM projects LIMIT 1');
        $db->query('SELECT 1 FROM website_content LIMIT 1');
        $schemaReady = true;
    } catch (Throwable $schemaErr) {
        $status = 'degraded';
        $schemaReady = false;
        $dbHint = 'Database connected, but required tables are missing. Import db/setup.hostinger.sql in phpMyAdmin.';
    }
} catch (Throwable $e) {
    $status = 'degraded';
    $services['database'] = ['status' => 'down', 'label' => 'Database Server'];
    $driverCode = ($e instanceof PDOException && isset($e->errorInfo[1])) ? (int)$e->errorInfo[1] : 0;
    if ($driverCode === 1045) {
        $dbErrorCode = 'auth_denied_1045';
        $dbHint = 'MySQL rejected DB_USER or DB_PASS in .env. Verify exact username and password in Hostinger Databases -> Management.';
    } elseif ($driverCode === 1044) {
        $dbErrorCode = 'access_denied_1044';
        $dbHint = 'DB_USER lacks access to DB_NAME. Verify DB_NAME matches your Hostinger database.';
    } elseif ($driverCode === 1049) {
        $dbErrorCode = 'unknown_database_1049';
        $dbHint = 'DB_NAME does not exist on MySQL. Check full uXXXXXXXXX_... database name in Hostinger.';
    } elseif (in_array($driverCode, [2002, 2003, 2006], true)) {
        $dbErrorCode = 'connection_failed_' . $driverCode;
        $dbHint = 'Cannot reach MySQL server at DB_HOST:DB_PORT. Check MySQL Hostname in Hostinger Databases -> Management.';
    } else {
        $dbErrorCode = 'pdo_sqlstate_' . (string)$e->getCode();
        $dbHint = 'Check DB_HOST, DB_NAME, DB_USER, and DB_PASS in .env.';
    }
}

$endpoints = [
    'api_services.php'      => 'IT Services API',
    'api_courses.php'       => 'Courses API',
    'api_projects.php'      => 'Projects Showcase API',
    'api_team.php'          => 'Technical Team API',
    'api_registrations.php' => 'Registrations API',
    'api_contact.php'       => 'Contact Enquiries API',
    'api_content.php'       => 'Website Content API',
    'api_media.php'         => 'Media Library API',
    'api_dashboard.php'     => 'Dashboard Metrics API',
    'auth.php'              => 'Authentication API',
];

foreach ($endpoints as $file => $label) {
    $exists = file_exists(__DIR__ . '/' . $file);
    if (!$exists) {
        $status = 'degraded';
    }
    $services[pathinfo($file, PATHINFO_FILENAME)] = [
        'status' => $exists ? 'up' : 'down',
        'label'  => $label,
    ];
}

$uploadsDir = __DIR__ . '/uploads';
$uploadsWritable = is_dir($uploadsDir) && is_writable($uploadsDir);
if (!$uploadsWritable) {
    $status = 'degraded';
}

json_response([
    'status'      => $status,
    'timestamp'   => date('c'),
    'platform'    => 'Zoloverse IT Services & Academy',
    'environment' => [
        'app_env'            => APP_ENV,
        'env_file_present'   => is_file(__DIR__ . '/.env'),
        'db_driver'          => DB_DRIVER,
        'db_name_is_default' => (DB_NAME === 'zoloverse'),
        'db_user_is_default' => (DB_USER === 'root'),
        'db_pass_empty'      => (DB_PASS === ''),
        'db_error_code'      => $dbErrorCode,
        'db_hint'            => $dbHint,
        'schema_ready'       => $schemaReady,
        'uploads_writable'   => $uploadsWritable,
        'php_version'        => PHP_VERSION,
        'extensions'         => [
            'pdo_mysql' => extension_loaded('pdo_mysql'),
            'curl'      => extension_loaded('curl'),
            'fileinfo'  => extension_loaded('fileinfo'),
        ],
    ],
    'services'    => $services,
]);
