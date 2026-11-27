<?php
declare(strict_types=1);
// Independent of bootstrap so incomplete uploads can be inspected privately.
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('X-Robots-Tag: noindex, nofollow');
$root = dirname(__DIR__);
try { $config = require $root.'/config/config.php'; }
catch (Throwable $exception) { http_response_code(503); exit('Hosting configuration is missing or invalid. Upload the complete config folder.'); }
$expected = $config['installation_key'] ?? '';
if (!is_string($expected) || strlen($expected) < 32) { http_response_code(404); exit('Page not found.'); }
if (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] === 'off') {
    if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) { http_response_code(403); exit('Use HTTPS for the private installation check.'); }
}
function install_escape(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Bella Vista installation check</title><h1>Bella Vista installation check</h1>';
$provided = $_POST['installation_key'] ?? '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($provided) || !hash_equals($expected, $provided)) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { http_response_code(403); echo '<p>The installation key is incorrect.</p>'; }
    echo '<p>This private check reads configuration, uploaded files and database structure. It does not change records.</p><form method="post"><label>Installation key <input type="password" name="installation_key" required autocomplete="off" maxlength="128"></label> <button>Check installation</button></form></html>';
    exit;
}
$ready = true;
echo '<h2>PHP requirements</h2><ul>';
foreach (['PHP 8.1 or newer'=>PHP_VERSION_ID >= 80100, 'PDO MySQL'=>extension_loaded('pdo_mysql'), 'mbstring'=>extension_loaded('mbstring'), 'Sessions'=>extension_loaded('session')] as $label=>$ok) {
    echo '<li>'.install_escape($label).': '.($ok?'OK':'MISSING').'</li>'; $ready = $ready && $ok;
}
echo '</ul><h2>Uploaded files</h2>';
$manifestPath = $root.'/config/deployment-manifest.json';
$missing = $changed = [];
try {
    $manifest = json_decode((string)file_get_contents($manifestPath), true, 512, JSON_THROW_ON_ERROR);
    if (empty($manifest['files']) || !is_array($manifest['files'])) throw new RuntimeException('No file inventory.');
    foreach ($manifest['files'] as $relative=>$hash) {
        if (!is_string($relative) || !preg_match('~^(?:(?:app|config|public)/[a-zA-Z0-9_./-]+|index[.]php|[.]htaccess)$~D', $relative) || str_contains($relative, '..')) throw new RuntimeException('Invalid file inventory.');
        if (!is_file($root.'/'.$relative)) $missing[]=$relative;
        elseif (!hash_equals($hash, hash_file('sha256', $root.'/'.$relative))) $changed[]=$relative;
    }
    echo '<p>Build: '.install_escape($manifest['build'] ?? 'unknown').'. Checked '.count($manifest['files']).' files.</p>';
    foreach (['Missing'=>$missing, 'Changed since packaging'=>$changed] as $label=>$paths) {
        if ($paths) { $ready=false; echo '<p>'.install_escape($label).':</p><ul>'; foreach ($paths as $path) echo '<li>'.install_escape($path).'</li>'; echo '</ul>'; }
    }
    if (!$missing && !$changed) echo '<p>All packaged files are present and match.</p>';
} catch (Throwable $exception) { $ready=false; echo '<p>File inventory unavailable. Upload config/deployment-manifest.json from the same bundle.</p>'; }
if (!is_file($root.'/config/local.php')) { $ready=false; echo '<p>config/local.php is missing. Upload your hosted configuration.</p>'; }
echo '<h2>Database connection and schema</h2>';
try {
    require_once $root.'/app/database.php';
    require_once $root.'/app/installation.php';
    $started=microtime(true); $pdo=db();
    echo '<p>Connected in '.number_format(microtime(true)-$started, 3).' seconds.</p>';
    $schemaMissing=installation_missing_columns($pdo, (string)$config['db_name']);
    if ($schemaMissing) {
        $ready=false; echo '<p>Missing database tables or columns:</p><ul>';
        foreach ($schemaMissing as $column) echo '<li>'.install_escape($column).'</li>';
        echo '</ul><p>Back up the existing database. Use only matching upgrade files; do not import import-fresh.sql over existing tables.</p>';
    } else echo '<p>All required database tables and columns are present.</p>';
    if (!in_array('schema_migrations.version', $schemaMissing, true)) {
        $versions=$pdo->query('SELECT version FROM schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_COLUMN);
        echo '<p>Recorded migrations: '.install_escape(implode(', ', $versions)).'.</p>';
    }
} catch (Throwable $exception) {
    $ready=false;
    $reference=function_exists('database_error_reference') ? database_error_reference($exception) : 'BV-INSTALL';
    echo '<p>Check failed. Reference: '.install_escape($reference).'.</p>';
    if (function_exists('database_error_advice')) echo '<p>'.install_escape(database_error_advice($reference)).'</p>';
}
echo '<h2>Password recovery email</h2>';
if (is_file($root.'/app/modules/recovery-mail.php')) {
    require_once $root.'/app/modules/recovery-mail.php';
    if (recovery_mail_settings($config) !== null) {
        echo '<p>Mail configuration is present. Verify acceptance and inbox delivery with a controlled account.</p>';
    } elseif (($config['recovery_mail_enabled'] ?? false) === true) {
        $ready=false;
        echo '<p>Mail is enabled but its configuration or PHP cURL is missing. Administrator-assisted recovery is available.</p>';
    } else {
        echo '<p>Administrator-assisted recovery is configured. Automated email is disabled.</p>';
    }
}
echo '<h2>'.($ready?'Installation checks passed':'Installation needs attention').'</h2>';
echo '<p>Passing confirms files and database structure. Test registration, login and booking next.</p><p>After testing, set installation_key to an empty string in config/local.php to disable this page.</p></html>';
