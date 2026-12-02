<?php
/**
 * config.php — Zoloverse application settings.
 * Loads values from the local .env file (used on Hostinger and local setups)
 * while still honoring server-level environment variables when present.
 */

declare(strict_types=1);

if (!function_exists('zoloverse_load_env')) {
    /**
     * Parse a .env file into $_ENV, $_SERVER, and putenv() without overwriting
     * variables already provided by the web server or container environment.
     */
    function zoloverse_load_env(string $envPath): void
    {
        if (!is_file($envPath) || !is_readable($envPath)) {
            return;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim(ltrim($line, "\xEF\xBB\xBF"));
            if ($trimmed === '' || $trimmed[0] === '#') {
                continue;
            }

            if (stripos($trimmed, 'export ') === 0) {
                $trimmed = trim(substr($trimmed, 7));
            }

            $eqPos = strpos($trimmed, '=');
            if ($eqPos === false) {
                continue;
            }

            $key = trim(substr($trimmed, 0, $eqPos));
            $val = trim(substr($trimmed, $eqPos + 1));
            if ($key === '') {
                continue;
            }

            $len = strlen($val);
            if ($len >= 2) {
                $first = $val[0];
                $last = $val[$len - 1];
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $val = substr($val, 1, -1);
                }
            }

            if (getenv($key) === false && !array_key_exists($key, $_ENV) && !array_key_exists($key, $_SERVER)) {
                putenv("{$key}={$val}");
                $_ENV[$key] = $val;
                $_SERVER[$key] = $val;
            }
        }
    }
}

if (!function_exists('zoloverse_env')) {
    /** Read an environment variable from $_ENV, $_SERVER, or getenv() with fallback. */
    function zoloverse_env(string $key, string $default = ''): string
    {
        if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
            return (string) $_ENV[$key];
        }
        if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
            return (string) $_SERVER[$key];
        }
        $val = getenv($key);
        return ($val !== false && $val !== '') ? (string) $val : $default;
    }
}

zoloverse_load_env(__DIR__ . '/.env');

/* ---------------- Application Environment ---------------- */
define('APP_ENV', zoloverse_env('APP_ENV', 'production'));
define('APP_URL', rtrim(zoloverse_env('APP_URL', ''), '/'));

if (APP_ENV === 'production') {
    @ini_set('display_errors', '0');
    @ini_set('log_errors', '1');
}

/* ---------------- Database Credentials ---------------- */
define('DB_DRIVER', zoloverse_env('DB_DRIVER', 'mysql'));   // 'mysql' (Hostinger/XAMPP) or 'pgsql' (Render)
define('DB_HOST',   zoloverse_env('DB_HOST',   'localhost'));
define('DB_PORT',   zoloverse_env('DB_PORT',   '3306'));    // defaults: 3306 mysql, 5432 pgsql
define('DB_NAME',   zoloverse_env('DB_NAME',   'zoloverse'));
define('DB_USER',   zoloverse_env('DB_USER',   'root'));
define('DB_PASS',   getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : (string) ($_ENV['DB_PASS'] ?? ''));

/* ---------------- Google OAuth (Social Login) ---------------- */
define('GOOGLE_CLIENT_ID', zoloverse_env('GOOGLE_CLIENT_ID', 'YOUR_GOOGLE_CLIENT_ID_HERE.apps.googleusercontent.com'));

/* ---------------- Session & Security ---------------- */
define('JWT_SECRET',  zoloverse_env('JWT_SECRET', '47b853ea63cd16fca969c3a3734a781b0a82772591e01869e5d7ad833df867f1'));
define('SESSION_TTL', (int) zoloverse_env('SESSION_TTL', '86400'));

/* ---------------- Notifications ---------------- */
define('ORDER_NOTIFY_EMAIL', zoloverse_env('ORDER_NOTIFY_EMAIL', 'zoloverse26@gmail.com'));
define('MAIL_FROM',          zoloverse_env('MAIL_FROM', 'operations@zoloverse.com'));
