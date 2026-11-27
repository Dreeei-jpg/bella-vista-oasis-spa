<?php
require __DIR__.'/../../app/bootstrap.php';
require __DIR__.'/../../app/modules/password-recovery.php';
if ($user=current_user()) redirect($user['role']==='admin'?'/admin/index.php':'/customer/dashboard.php');
header('Referrer-Policy: no-referrer');
$errors=[]; $email='';
$notice=$_SESSION['recovery_notice']??''; unset($_SESSION['recovery_notice']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf(); $email=post_string('email');
    try {
        request_password_recovery($email,$_SERVER['REMOTE_ADDR']??'unknown');
        $_SESSION['recovery_notice']=RECOVERY_REQUEST_NOTICE;
        redirect('/auth/forgot-password.php');
    } catch (AdminSecurityException $e) {
        $errors[]=$e->getMessage(); http_response_code($e->getCode());
        if ($e->getCode()===429) header('Retry-After: 900');
    } catch (PDOException|DatabaseConfigurationException $e) {
        $errors[]='Password recovery is temporarily unavailable. Reference: '.report_database_failure($e,'recovery request').'.';
        http_response_code(503);
    }
} elseif ($_SERVER['REQUEST_METHOD']!=='GET') { http_response_code(405); header('Allow: GET, POST'); exit; }
$pageTitle='Forgot your password'; require __DIR__.'/../../app/components/header.php';
?>
<section class="auth-layout container">
    <div class="auth-story"><p class="eyebrow">Return to your account</p><h1>A fresh<br><em>start.</em></h1><p>Restore access to your reservations and account.</p></div>
    <div class="auth-panel">
        <p class="eyebrow">Bella Vista account</p><h2>Forgot your password?</h2>
        <p><?= recovery_mail_settings($config) ? 'Enter your account email to request a private reset link. If it does not arrive, contact the spa for help.' : 'Enter your account email, then contact the spa. The team can share a private reset link after confirming your identity.' ?></p>
        <?php form_errors($errors); if ($notice): ?><p class="notice" role="status"><?= e($notice) ?></p><?php endif; ?>
        <form method="post">
            <?= csrf_field() ?>
            <div class="field"><label for="recovery-email">Email address</label><input id="recovery-email" name="email" type="email" autocomplete="email" maxlength="254" required value="<?= e($email) ?>"></div>
            <button class="button full-width" type="submit">Request password reset ↗</button>
        </form>
        <p class="form-note"><a href="<?= e(url('/auth/login.php')) ?>">Back to sign in ↗</a></p>
    </div>
</section>
<?php require __DIR__.'/../../app/components/footer.php'; ?>
