<?php
declare(strict_types=1);

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) return null;
    $query = db()->prepare('SELECT id, full_name, email, phone, role, created_at, last_login_at, account_status, session_version FROM users WHERE id = ?');
    $query->execute([$_SESSION['user_id']]);
    $user = $query->fetch();
    if (!$user || $user['account_status'] !== 'active' || (int)$user['session_version'] !== (int)($_SESSION['session_version'] ?? 1)) {
        $_SESSION = [];
        session_regenerate_id(true);
        return null;
    }
    $_SESSION['user_role']=$user['role']; // Navigation only; authorization always re-reads the database.
    return $user;
}
function require_role(string $role, ?string $destination = null): array
{
    $user = current_user();
    if (!$user) {
        if ($destination === 'booking') $_SESSION['after_login'] = 'booking';
        redirect('/auth/login.php');
    }
    if ($user['role'] !== $role) {
        http_response_code(403);
        $pageTitle = 'Access restricted';
        require __DIR__ . '/../components/header.php';
        echo '<section class="container page-intro"><p class="eyebrow">403 · Restricted</p><h1>A private space.</h1><p>Your account does not have access to this page.</p></section>';
        require __DIR__ . '/../components/footer.php';
        exit;
    }
    return $user;
}
function sign_in(int $id, string $role='customer', int $version=1): void
{
    $intent = booking_sign_in_intent();
    session_regenerate_id(true);
    $_SESSION = $intent + ['user_id'=>$id, 'user_role'=>$role, 'session_version'=>$version, 'last_activity'=>time(), 'csrf'=>bin2hex(random_bytes(32))];
}

function booking_sign_in_intent(): array
{
    return array_intersect_key($_SESSION, ['after_login'=>true,'booking_service_id'=>true]);
}

function normalize_account_email(string $email): string
{
    return strtolower(trim($email));
}

function verify_account_password(#[SensitiveParameter] string $password, string $hash): bool
{
    if ($password === '' || strlen($password) > 512 || str_contains($password, "\0")) return false;
    if (str_starts_with($hash, '$2') && strlen($password) > 72) return false;
    return password_verify($password, $hash);
}
function authentication_destination(string $role): string
{
    $next = $_SESSION['after_login'] ?? null;
    unset($_SESSION['after_login']);
    if ($role === 'admin') return '/admin/index.php';
    return $next === 'booking' ? '/booking.php' : '/customer/dashboard.php';
}
function validate_customer_password(#[SensitiveParameter] string $password,#[SensitiveParameter] string $confirmation): array
{
    $errors=[];
    if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0") || !mb_check_encoding($password, 'UTF-8')) $errors['password'] = 'Use a password between 12 and 72 bytes (usually 12–72 characters), without null characters.';
    if ($confirmation === '') $errors['password_confirmation'] = 'Confirm your password.';
    elseif ($password !== $confirmation) $errors['password_confirmation'] = 'The passwords do not match.';
    return $errors;
}
function validate_registration(array $data): array
{
    $errors = [];
    if (mb_strlen($data['full_name']) < 2 || mb_strlen($data['full_name']) > 100) $errors['full_name'] = 'Enter your full name using 2–100 characters.';
    if (strlen($data['email']) > 254 || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    if ($data['phone'] !== '' && !preg_match('/^\+?[0-9 ()-]{7,25}$/D', $data['phone'])) $errors['phone'] = 'Enter a valid phone number, or leave it blank.';
    $errors=array_merge($errors,validate_customer_password($data['password'],$data['password_confirmation']));
    if ($data['terms'] !== '1') $errors['terms'] = 'Please accept the terms and conditions.';
    return $errors;
}

function auth_timed(array &$timings, string $phase, callable $work): mixed
{
    $start = hrtime(true);
    try { return $work(); }
    finally { $timings[$phase] = round((hrtime(true)-$start)/1e6, 2); }
}

function record_auth_timing(string $operation, array $timings): void
{
    global $config;
    if (($config['auth_timing_log'] ?? false) === true) {
        error_log('Bella Vista auth timing '.$operation.' (ms) '.json_encode($timings, JSON_THROW_ON_ERROR));
    }
}
