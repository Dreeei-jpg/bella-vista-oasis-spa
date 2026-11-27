<?php
require __DIR__.'/../../app/bootstrap.php';
require __DIR__.'/../../app/modules/password-recovery.php';
header('Referrer-Policy: no-referrer');
$signedIn=current_user()!==null;
if ($_SERVER['REQUEST_METHOD']==='POST') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if ($signedIn) throw new AdminSecurityException('Sign out before using a reset link.',403);
        if (!is_string($_POST['csrf']??null) || !hash_equals(csrf_token(),$_POST['csrf'])) throw new AdminSecurityException('Refresh this page and reopen the original reset link.',403);
        $password=is_string($_POST['password']??null)?$_POST['password']:'';
        $confirmation=is_string($_POST['password_confirmation']??null)?$_POST['password_confirmation']:'';
        complete_password_recovery(post_string('token'),$password,$confirmation,$_SERVER['REMOTE_ADDR']??'unknown');
        session_regenerate_id(true);
        $_SESSION=booking_sign_in_intent()+['flash_success'=>'Your password has been reset. Sign in with your new password.'];
        echo json_encode(['redirect'=>url('/auth/login.php')],JSON_THROW_ON_ERROR);
    } catch (AdminSecurityException $e) {
        http_response_code($e->getCode());
        if ($e->getCode()===429) header('Retry-After: 900');
        echo json_encode(['error'=>$e->getMessage()],JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        $reference=report_database_failure($e,'password reset'); http_response_code(503);
        echo json_encode(['error'=>'We could not reset your password. Please try again shortly. Reference: '.$reference.'.'],JSON_THROW_ON_ERROR);
    }
    exit;
}
if ($_SERVER['REQUEST_METHOD']!=='GET') { http_response_code(405); header('Allow: GET, POST'); exit; }
$pageTitle='Reset your password'; $pageScripts=['/assets/js/password-reset.js'];
require __DIR__.'/../../app/components/header.php';
?>
<section class="container booking-heading"><p class="eyebrow">Bella Vista account</p><h1>Choose a new<br><em>password.</em></h1><p>Your reset link can be used once. Changing your password signs out your other sessions.</p></section>
<div class="container admin-content">
    <?php if ($signedIn): ?>
        <p class="notice">Sign out, then reopen your original reset link.</p>
        <form method="post" action="<?= e(url('/auth/logout.php')) ?>"><?= csrf_field() ?><button class="text-link" type="submit">Sign out ↗</button></form>
    <?php else: ?>
        <noscript><p class="notice">Enable JavaScript, then reopen the original reset link to continue.</p></noscript>
        <p class="notice error" data-reset-message role="alert" hidden></p>
        <form class="booking-sheet security-action" method="post" action="<?= e(url('/auth/reset-password.php')) ?>" data-password-reset data-validate hidden>
            <?= csrf_field() ?>
            <div class="field"><label for="reset-password">New password</label><div class="password-field">
                <input id="reset-password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" data-max-bytes="72" aria-describedby="reset-password-help" required>
                <button type="button" data-toggle-password="reset-password" aria-label="Show new password">Show</button>
            </div><small id="reset-password-help">Use 12–72 characters within the 72-byte limit. Choose a different password from your old one.</small></div>
            <div class="field"><label for="reset-confirmation">Confirm new password</label><input id="reset-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></div>
            <button class="button" type="submit">Reset password ↗</button>
        </form>
    <?php endif; ?>
    <p><a class="text-link" href="<?= e(url('/auth/forgot-password.php')) ?>">Request a new reset link ↗</a></p>
</div>
<?php require __DIR__.'/../../app/components/footer.php'; ?>
