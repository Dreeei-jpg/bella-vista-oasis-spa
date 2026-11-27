<?php
require __DIR__.'/../../app/bootstrap.php';
require __DIR__.'/../../app/modules/password-recovery.php';
$user=require_role('admin'); header('Referrer-Policy: no-referrer');
$errors=[]; $issued=null; $notice=$_SESSION['recovery_admin_notice']??''; unset($_SESSION['recovery_admin_notice']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    try {
        $password=is_string($_POST['current_password']??null)?$_POST['current_password']:'';
        $result=manage_password_recovery((int)$user['id'],(int)$user['session_version'],$password,post_string('action'),post_string('request_id'),post_string('confirm_identity')==='1');
        if (isset($result['token'])) { $issued=$result; $_SESSION['csrf']=bin2hex(random_bytes(32)); http_response_code(201); }
        else { $_SESSION['recovery_admin_notice']=$result['message']; redirect('/admin/recovery.php'); }
    } catch (AdminSecurityException $e) {
        $errors[]=$e->getMessage(); http_response_code($e->getCode());
        if ($e->getCode()===429) header('Retry-After: 900');
    } catch (Throwable $e) { error_log('Recovery request could not be managed.'); $errors[]='We could not save the recovery action. Please try again shortly.'; http_response_code(503); }
    unset($password,$result,$_POST['current_password']);
} elseif ($_SERVER['REQUEST_METHOD']!=='GET') { http_response_code(405); header('Allow: GET, POST'); exit; }
$requests=open_password_recoveries(); $pageTitle='Password Recovery'; $pageScripts=['/assets/js/admin-security.js'];
$deliveryLabels=['sending'=>'Email submission started','accepted'=>'Accepted by mail provider','failed'=>'Mail provider rejected the request','uncertain'=>'Email submission could not be confirmed','manual'=>'Administrator issued a link'];
require __DIR__.'/../../app/components/header.php'; require __DIR__.'/../../app/components/admin-nav.php';
?>
<section class="container booking-heading"><p class="eyebrow">Bella Vista / Account security</p><h1 class="admin-title">Password Recovery</h1><p>Confirm the account owner's identity before sharing a private reset link.</p></section>
<div class="container admin-content">
    <?php form_errors($errors); if ($notice): ?><p class="notice" role="status"><?= e($notice) ?></p><?php endif; ?>
    <?php if ($issued): ?>
        <section class="notice security-invitation"><h2>Reset link ready</h2><p>For <?= e($issued['name']) ?> · <?= e($issued['email']) ?>. Share privately with the verified owner. This link is shown once, expires in <?= (int)$issued['minutes'] ?> minutes, and replaces earlier unused links.</p>
            <div class="field"><label for="reset-link">One-time password reset link</label><input id="reset-link" data-admin-invitation readonly spellcheck="false" value="<?= e(url('/auth/reset-password.php').'#token='.$issued['token']) ?>"></div>
            <button class="button" type="button" data-copy-admin-invitation data-link-label="Reset link" hidden>Copy reset link</button><p data-invitation-status role="status"></p>
        </section>
    <?php endif; ?>
    <?php if (!$requests): ?><p class="notice">There are no open password recovery requests.</p><?php endif; ?>
    <?php foreach ($requests as $request): ?>
        <section class="booking-sheet security-action"><h2><?= e($request['full_name']) ?></h2><p><?= e($request['email']) ?> · <?= e(ucfirst($request['status'])) ?><br>Requested <?= e(local_time($request['created_at'])->format('M j, Y · g:i A')) ?> Philippine time.</p>
            <?php if (isset($deliveryLabels[$request['delivery_status']])): ?><p><?= e($deliveryLabels[$request['delivery_status']]) ?></p><?php endif; ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="request_id" value="<?= (int)$request['id'] ?>">
                <label class="check-label"><input type="checkbox" name="confirm_identity" value="1"><span>I have verified this account owner's identity and will share the link privately with them.</span></label>
                <div class="field"><label for="recovery-password-<?= (int)$request['id'] ?>">Your current administrator password</label><input id="recovery-password-<?= (int)$request['id'] ?>" name="current_password" type="password" autocomplete="current-password" maxlength="128" required></div>
                <div class="inline-actions"><button class="button" type="submit" name="action" value="issue"><?= $request['status']==='issued'?'Replace reset link':'Create reset link' ?> ↗</button><button class="text-link" type="submit" name="action" value="revoke">Close request and revoke links</button></div>
            </form>
        </section>
    <?php endforeach; ?>
    <p class="small-note">Showing up to 100 open requests. Replacing or revoking a link takes effect immediately. Existing passwords change only when the owner uses a valid link.</p>
    <a class="text-link" href="<?= e(url('/admin/security.php')) ?>">Back to Account &amp; Security ↗</a>
</div>
<?php require __DIR__.'/../../app/components/footer.php'; ?>
