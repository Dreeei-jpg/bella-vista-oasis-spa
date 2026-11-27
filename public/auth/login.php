<?php
require __DIR__ . '/../../app/bootstrap.php';
if ($user=current_user()) redirect($user['role']==='admin'?'/admin/index.php':'/customer/dashboard.php');
$errors=[]; $fieldErrors=[]; $email='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $email=normalize_account_email(post_string('email'));
    $password=is_string($_POST['password']??null)?$_POST['password']:'';
    if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>254) $fieldErrors['email']='Enter a valid email address.';
    if ($password==='' || strlen($password)>512 || str_contains($password,"\0")) $fieldErrors['password']='Enter a valid password.';
    if (!$fieldErrors) {
        $timings=[];
        try {
            $pdo=auth_timed($timings,'connect','db');
            $emailHash=hash('sha256',$email); $ipHash=hash('sha256',$_SERVER['REMOTE_ADDR']??'unknown');
            $attempts=auth_timed($timings,'throttle_lookup',function () use ($pdo,$emailHash,$ipHash): int {
                $query=$pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE attempted_at > UTC_TIMESTAMP() - INTERVAL 15 MINUTE AND (email_hash = ? OR ip_hash = ?)');
                $query->execute([$emailHash,$ipHash]);
                return (int)$query->fetchColumn();
            });
            if ($attempts >= 10) { $errors[]='Too many sign-in attempts. Please wait 15 minutes before trying again.'; http_response_code(429); header('Retry-After: 900'); }
            else {
                auth_timed($timings,'attempt_insert',fn()=>$pdo->prepare('INSERT INTO login_attempts (email_hash,ip_hash,attempted_at) VALUES (?,?,UTC_TIMESTAMP())')->execute([$emailHash,$ipHash]));
                $user=auth_timed($timings,'account_lookup',function () use ($pdo,$email): array|false {
                    $query=$pdo->prepare('SELECT id,password_hash,role,account_status,session_version FROM users WHERE email = ?');
                    $query->execute([$email]);
                    return $query->fetch();
                });
                $valid=auth_timed($timings,'password_verify',fn()=>verify_account_password($password,$user['password_hash']??'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.'));
                if (!$user || !$valid || $user['account_status']!=='active') $errors[]='The email address or password is incorrect.';
                else {
                    $hash=$user['password_hash'];
                    if (password_get_info($hash)['algoName']==='bcrypt' && password_needs_rehash($hash,PASSWORD_DEFAULT)) {
                        $hash=auth_timed($timings,'password_rehash',fn()=>password_hash($password,PASSWORD_DEFAULT));
                    }
                    // A simultaneous credential change must win over an older sign-in or rehash.
                    auth_timed($timings,'account_update',fn()=>$pdo->prepare("UPDATE users SET password_hash=?,last_login_at=UTC_TIMESTAMP() WHERE id=? AND session_version=? AND account_status='active' AND password_hash=?")->execute([$hash,$user['id'],$user['session_version'],$user['password_hash']]));
                    auth_timed($timings,'attempt_clear',fn()=>$pdo->prepare('DELETE FROM login_attempts WHERE email_hash = ? AND ip_hash = ?')->execute([$emailHash,$ipHash]));
                    record_auth_timing('login',$timings);
                    sign_in((int)$user['id'],$user['role'],(int)$user['session_version']); redirect(authentication_destination($user['role']));
                }
            }
        } catch(PDOException|DatabaseConfigurationException $exception) { $reference=report_database_failure($exception,'login'); $errors[]='Sign-in is temporarily unavailable. Please try again shortly. Reference: '.$reference.'.'; http_response_code(503); }
        record_auth_timing('login',$timings);
    }
}
$pageTitle='Welcome back'; require __DIR__ . '/../../app/components/header.php';
?>
<section class="auth-layout container">
<div class="auth-story">
<p class="eyebrow">Return to your quiet</p>
<h1>Welcome<br>
<em>back.</em>
</h1>
<img src="<?= e(url('/assets/images/couples.jpg')) ?>" alt="A tranquil spa setting — illustrative photography" width="700" height="850">
<p>A familiar place. A fresh moment of calm.</p>
</div>
<div class="auth-panel">
<p class="eyebrow">Your Bella Vista account</p>
<h2>Make yourself at home.</h2>
<p>Sign in to view your reservations and manage an upcoming visit.</p>
<?php form_errors($errors,$fieldErrors); ?>
<form method="post" data-validate>
<?= csrf_field() ?>
<div class="field">
<label for="email">Email address</label>
<input type="email" id="email" name="email" autocomplete="email" required maxlength="254" value="<?= e($email) ?>"<?= field_error_attributes('email',$fieldErrors) ?>>
<?php field_error('email',$fieldErrors); ?>
</div>
<div class="field">
<label for="password">Password</label>
<div class="password-field">
<input type="password" id="password" name="password" autocomplete="current-password" required maxlength="128"<?= field_error_attributes('password',$fieldErrors) ?>>
<button type="button" data-toggle-password="password" aria-label="Show password">Show</button>
</div>
<?php field_error('password',$fieldErrors); ?>
</div>
<button class="button full-width" type="submit">Sign in <span>↗</span>
</button>
<p class="form-note"><a href="<?= e(url('/auth/forgot-password.php')) ?>">Forgot your password?</a></p>
<p class="form-note">New to Bella Vista? <a href="<?= e(url('/auth/register.php')) ?>">Create an account</a>
</p>
</form>
<p class="account-note">For your privacy, we sign you out after 30 minutes of inactivity.</p>
</div>
</section>
<?php require __DIR__ . '/../../app/components/footer.php'; ?>
