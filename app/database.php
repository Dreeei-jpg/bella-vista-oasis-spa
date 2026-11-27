<?php
declare(strict_types=1);

final class DatabaseConfigurationException extends RuntimeException {}

function validate_database_configuration(array $settings): void
{
    foreach (['db_host', 'db_port', 'db_name', 'db_user', 'db_password'] as $key) {
        if (!isset($settings[$key]) || !is_scalar($settings[$key]) || str_contains((string)$settings[$key], 'REPLACE_WITH_')) {
            throw new DatabaseConfigurationException('Database configuration is incomplete.');
        }
    }
    foreach (['db_host', 'db_name', 'db_user'] as $key) {
        $value = (string)$settings[$key];
        if ($value === '' || $value !== trim($value) || preg_match('/[;\x00-\x1f]/', $value)) {
            throw new DatabaseConfigurationException('Database configuration contains an invalid value.');
        }
    }
    $port = filter_var($settings['db_port'], FILTER_VALIDATE_INT);
    if ($port === false || $port < 1 || $port > 65535) throw new DatabaseConfigurationException('Database port is invalid.');
    if (($settings['hosting_profile'] ?? '') === 'infinityfree') {
        if (in_array(strtolower((string)$settings['db_host']), ['localhost','127.0.0.1','::1','0.0.0.0'], true)
            || $settings['db_user'] === 'root' || $settings['db_password'] === '' || $port !== 3306) {
            throw new DatabaseConfigurationException('Use the InfinityFree MySQL connection settings.');
        }
    }
}

function database_error_reference(Throwable $exception): string
{
    if ($exception instanceof DatabaseConfigurationException) return 'BV-DB-CONFIG';
    $number = $exception instanceof PDOException ? (int)($exception->errorInfo[1] ?? 0) : 0;
    return $number > 0 ? 'BV-DB-'.$number : 'BV-SERVICE';
}

function database_error_advice(string $reference): string
{
    return match ($reference) {
        'BV-DB-CONFIG' => 'Complete config/local.php with the exact MySQL details from your hosting account.',
        'BV-DB-1044', 'BV-DB-1045' => 'Check the full database name, database username and hosting account password.',
        'BV-DB-1049' => 'Check the full database name in the hosting control panel.',
        'BV-DB-2002', 'BV-DB-2003', 'BV-DB-2005', 'BV-DB-2006', 'BV-DB-2013' => 'Check the MySQL hostname and port. If they match the hosting panel, check hosting service availability.',
        'BV-DB-1054', 'BV-DB-1146' => 'The database schema is incomplete. Check the missing tables and columns below before importing an upgrade.',
        default => 'Run the private installation check and share the reference code, without credentials.',
    };
}

function report_database_failure(Throwable $exception, string $operation): string
{
    $reference = database_error_reference($exception);
    // Never log SQL exception text: it may contain submitted customer details.
    error_log('Bella Vista '.$operation.' failed ['.$reference.']');
    return $reference;
}

function db(): PDO
{
    static $connection = null;
    if ($connection === null) {
        global $config;
        validate_database_configuration($config);
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $config['db_host'], $config['db_port'], $config['db_name']);
        $candidate = new PDO($dsn, $config['db_user'], $config['db_password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => max(2, min(15, (int)($config['db_connect_timeout'] ?? 5))),
        ]);
        $candidate->exec("SET time_zone = '+00:00'");
        $connection = $candidate;
    }
    return $connection;
}
