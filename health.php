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
    }
} catch (Throwable $e) {
    $status = 'degraded';
    $services['database'] = ['status' => 'down', 'label' => 'Database Server'];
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
        'app_env'          => APP_ENV,
        'env_file_present' => is_file(__DIR__ . '/.env'),
        'db_driver'        => DB_DRIVER,
        'schema_ready'     => $schemaReady,
        'uploads_writable' => $uploadsWritable,
        'php_version'      => PHP_VERSION,
        'extensions'       => [
            'pdo_mysql' => extension_loaded('pdo_mysql'),
            'curl'      => extension_loaded('curl'),
            'fileinfo'  => extension_loaded('fileinfo'),
        ],
    ],
    'services'    => $services,
]);
