<?php
declare(strict_types=1);
require_once __DIR__.'/admin-security.php';
require_once __DIR__.'/recovery-mail.php';

const PASSWORD_RESET_MINUTES = 30;
const RECOVERY_REQUEST_NOTICE = 'Your request has been recorded. If the address belongs to an eligible account, check your inbox when email recovery is available. If you do not receive a link, contact the spa for help.';

function recovery_event(PDO $pdo,int $request,int $user,?int $actor,string $type): void
{
    $pdo->prepare('INSERT INTO password_recovery_events (request_id,user_id,actor_user_id,event_type) VALUES (?,?,?,?)')->execute([$request,$user,$actor,$type]);
}

/** Called under the account lock, outside the credential transaction so failures count. */
function recovery_throttle(PDO $pdo,string $action,string $email,string $ip): void
{
    $emailHash=hash('sha256',$email); $ipHash=hash('sha256',$ip);
    $q=$pdo->prepare('SELECT COUNT(*) FROM password_recovery_attempts WHERE action=? AND ip_hash=? AND attempted_at>UTC_TIMESTAMP()-INTERVAL 15 MINUTE');
    $q->execute([$action,$ipHash]);
    $blocked=(int)$q->fetchColumn()>=20;
    if ($action==='request') {
        $q=$pdo->prepare("SELECT COUNT(*) FROM password_recovery_attempts WHERE action='request' AND email_hash=? AND attempted_at>UTC_TIMESTAMP()-INTERVAL 15 MINUTE");
        $q->execute([$emailHash]);
        $blocked=$blocked || (int)$q->fetchColumn()>=5;
    }
    if ($blocked) throw new AdminSecurityException('Too many recovery attempts. Please wait 15 minutes and try again.',429);
    $pdo->prepare('INSERT INTO password_recovery_attempts (action,email_hash,ip_hash) VALUES (?,?,?)')->execute([$action,$emailHash,$ipHash]);
}

function request_password_recovery(string $email,string $ip, ?callable $send = null): void
{
    global $config;
    $email=normalize_account_email($email);
    if (strlen($email)>254 || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new AdminSecurityException('Enter a valid email address.',422);
    $settings = recovery_mail_settings($config);
    $delivery = with_admin_security_lock(function(PDO $pdo) use ($email,$ip,$settings): ?array {
        recovery_throttle($pdo,'request',$email,$ip);
        return admin_security_transaction($pdo,function() use ($pdo,$email,$settings): ?array {
            $q=$pdo->prepare("SELECT id,email,role,session_version FROM users WHERE email=? AND account_status='active'");
            $q->execute([$email]); $user=$q->fetch();
            if (!$user || normalize_account_email($user['email']) !== $email) return null;
            $emailHash=hash('sha256',normalize_account_email($user['email']));
            $q=$pdo->prepare("SELECT id FROM password_recovery_requests WHERE user_id=? AND session_version=? AND email_hash=? AND status IN ('pending','issued') LIMIT 1");
            $q->execute([$user['id'],$user['session_version'],$emailHash]);
            $requestId = (int)$q->fetchColumn();
            if (!$requestId) {
                $pdo->prepare('INSERT INTO password_recovery_requests (user_id,session_version,email_hash) VALUES (?,?,?)')->execute([$user['id'],$user['session_version'],$emailHash]);
                $requestId = (int)$pdo->lastInsertId();
                recovery_event($pdo,$requestId,(int)$user['id'],null,'requested');
            }
            if ($settings === null || $user['role'] !== 'customer') return null;
            $q=$pdo->prepare('SELECT id FROM password_reset_tokens WHERE request_id=? AND expires_at>UTC_TIMESTAMP() AND used_at IS NULL AND revoked_at IS NULL LIMIT 1');
            $q->execute([$requestId]);
            if ($q->fetchColumn()) return null; // An unexpired manual or emailed link stays valid.

            $token = bin2hex(random_bytes(32));
            $minutes = PASSWORD_RESET_MINUTES;
            $q=$pdo->prepare("INSERT INTO password_reset_tokens (request_id,user_id,session_version,email_hash,token_hash,expires_at,delivery_status) VALUES (?,?,?,?,?,UTC_TIMESTAMP()+INTERVAL $minutes MINUTE,'sending')");
            $q->execute([$requestId,$user['id'],$user['session_version'],$emailHash,hash('sha256',$token)]);
            $tokenId = (int)$pdo->lastInsertId();
            $pdo->prepare("UPDATE password_recovery_requests SET status='issued', handled_by=NULL WHERE id=?")->execute([$requestId]);
            recovery_event($pdo,$requestId,(int)$user['id'],null,'link_issued');
            return ['id'=>$tokenId, 'request'=>$requestId, 'token'=>$token, 'recipient'=>$user['email']];
        });
    });
    if ($delivery === null) return;

    // The network request runs after commit and outside the account lock.
    $link = $settings['base'].'/auth/reset-password.php#token='.$delivery['token'];
    $payload = recovery_mail_payload($settings['from'], $delivery['recipient'], $link, PASSWORD_RESET_MINUTES);
    try {
        $outcome = ($send ?? 'send_recovery_email')($settings, $payload, 'password-reset-'.hash('sha256',$delivery['token']));
        if (!in_array($outcome,['accepted','failed','uncertain'],true)) $outcome = 'uncertain';
    } catch (Throwable $exception) {
        $outcome = 'uncertain';
    }
    if ($outcome !== 'accepted') error_log('Bella Vista recovery email [BV-MAIL-'.strtoupper($outcome).']');
    try {
        with_admin_security_lock(function(PDO $pdo) use ($delivery,$outcome): void {
            admin_security_transaction($pdo,function() use ($pdo,$delivery,$outcome): void {
                $q=$pdo->prepare("UPDATE password_reset_tokens SET delivery_status=?, revoked_at=CASE WHEN ?='failed' THEN UTC_TIMESTAMP() ELSE revoked_at END WHERE id=? AND delivery_status='sending' AND used_at IS NULL AND revoked_at IS NULL");
                $q->execute([$outcome,$outcome,$delivery['id']]);
                if ($outcome === 'failed' && $q->rowCount() === 1) {
                    $pdo->prepare("UPDATE password_recovery_requests SET status='pending' WHERE id=? AND status='issued'")->execute([$delivery['request']]);
                }
            });
        });
    } catch (Throwable $exception) {
        // Preserve the same public acknowledgment even if recording the transport result fails.
        error_log('Bella Vista recovery email [BV-MAIL-STATUS]');
    }
}

function manage_password_recovery(int $actor,int $version,#[SensitiveParameter] string $password,string $action,string $requestId,bool $identityConfirmed): array
{
    if (!in_array($action,['issue','revoke'],true) || !ctype_digit($requestId) || (int)$requestId<1) throw new AdminSecurityException('Choose a valid recovery request.',422);
    return with_admin_security_lock(function(PDO $pdo) use ($actor,$version,$password,$action,$requestId,$identityConfirmed): array {
        reauthenticate_admin($pdo,$actor,$version,$password);
        return admin_security_transaction($pdo,function() use ($pdo,$actor,$action,$requestId,$identityConfirmed): array {
            $q=$pdo->prepare("SELECT r.*,u.email,u.full_name,u.session_version AS current_version,u.account_status FROM password_recovery_requests r JOIN users u ON u.id=r.user_id WHERE r.id=?");
            $q->execute([$requestId]); $request=$q->fetch();
            if (!$request || !in_array($request['status'],['pending','issued'],true)) throw new AdminSecurityException('This recovery request is no longer open.',422);
            $id=(int)$request['user_id'];
            if ($action==='issue' && ($request['account_status']!=='active' || (int)$request['session_version']!==(int)$request['current_version'] || !hash_equals($request['email_hash'],hash('sha256',normalize_account_email($request['email']))))) throw new AdminSecurityException('This account changed. Ask the owner to submit a new recovery request.',422);
            if ($action==='issue' && !$identityConfirmed) throw new AdminSecurityException('Confirm that you verified the account owner before issuing a private link.',422);
            $pdo->prepare('UPDATE password_reset_tokens SET revoked_at=UTC_TIMESTAMP() WHERE user_id=? AND used_at IS NULL AND revoked_at IS NULL')->execute([$id]);
            if ($action==='revoke') {
                $pdo->prepare("UPDATE password_recovery_requests SET status='closed',handled_by=? WHERE id=?")->execute([$actor,$requestId]);
                recovery_event($pdo,(int)$requestId,$id,$actor,'link_revoked');
                return ['message'=>'The recovery request is closed and its unused links have been revoked.'];
            }
            $token=bin2hex(random_bytes(32));
            $minutes=PASSWORD_RESET_MINUTES;
            $q=$pdo->prepare("INSERT INTO password_reset_tokens (request_id,user_id,session_version,email_hash,token_hash,expires_at,created_by) VALUES (?,?,?,?,?,UTC_TIMESTAMP()+INTERVAL $minutes MINUTE,?)");
            $q->execute([$requestId,$id,$request['current_version'],$request['email_hash'],hash('sha256',$token),$actor]);
            $pdo->prepare("UPDATE password_recovery_requests SET status='issued',handled_by=? WHERE id=?")->execute([$actor,$requestId]);
            recovery_event($pdo,(int)$requestId,$id,$actor,'link_issued');
            return ['token'=>$token,'minutes'=>$minutes,'name'=>$request['full_name'],'email'=>$request['email']];
        });
    });
}

function complete_password_recovery(#[SensitiveParameter] string $token,#[SensitiveParameter] string $password,#[SensitiveParameter] string $confirmation,string $ip): void
{
    with_admin_security_lock(function(PDO $pdo) use ($token,$password,$confirmation,$ip): void {
        recovery_throttle($pdo,'consume','',$ip);
        admin_security_transaction($pdo,function() use ($pdo,$token,$password,$confirmation): void {
            $invalid='This reset link is invalid, expired, or already used. Request a new link.';
            if (!preg_match('/^[a-f0-9]{64}$/D',$token)) throw new AdminSecurityException($invalid,422);
            $q=$pdo->prepare("SELECT t.*,u.password_hash,u.role,u.email,u.session_version AS current_version FROM password_reset_tokens t
                JOIN users u ON u.id=t.user_id JOIN password_recovery_requests r ON r.id=t.request_id
                WHERE t.token_hash=? AND t.used_at IS NULL AND t.revoked_at IS NULL AND t.expires_at>UTC_TIMESTAMP()
                AND u.account_status='active' AND r.status='issued'");
            $q->execute([hash('sha256',$token)]); $row=$q->fetch();
            if (!$row || (int)$row['session_version']!==(int)$row['current_version'] || !hash_equals($row['email_hash'],hash('sha256',normalize_account_email($row['email'])))) throw new AdminSecurityException($invalid,422);
            if ($row['role']==='admin') $hash=new_admin_password_hash($password,$confirmation);
            else {
                $errors=validate_customer_password($password,$confirmation);
                if ($errors) throw new AdminSecurityException(implode(' ',$errors),422);
                $hash=password_hash($password,PASSWORD_DEFAULT);
            }
            if (verify_account_password($password,$row['password_hash'])) throw new AdminSecurityException('Choose a password different from your current one.',422);
            $q=$pdo->prepare('UPDATE password_reset_tokens SET used_at=UTC_TIMESTAMP() WHERE id=? AND used_at IS NULL AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP()');
            $q->execute([$row['id']]);
            if ($q->rowCount()!==1) throw new AdminSecurityException($invalid,422);
            $pdo->prepare('UPDATE users SET password_hash=?,session_version=session_version+1 WHERE id=?')->execute([$hash,$row['user_id']]);
            $pdo->prepare('UPDATE password_reset_tokens SET revoked_at=UTC_TIMESTAMP() WHERE user_id=? AND used_at IS NULL AND revoked_at IS NULL')->execute([$row['user_id']]);
            $pdo->prepare("UPDATE password_recovery_requests SET status=CASE WHEN id=? THEN 'completed' ELSE 'closed' END WHERE user_id=? AND status IN ('pending','issued')")->execute([$row['request_id'],$row['user_id']]);
            recovery_event($pdo,(int)$row['request_id'],(int)$row['user_id'],null,'password_reset');
        });
    });
}

function open_password_recoveries(): array
{
    return db()->query("SELECT r.id,r.status,r.created_at,u.full_name,u.email,
        (SELECT t.delivery_status FROM password_reset_tokens t WHERE t.request_id=r.id ORDER BY t.id DESC LIMIT 1) AS delivery_status
        FROM password_recovery_requests r JOIN users u ON u.id=r.user_id
        WHERE r.status IN ('pending','issued') AND u.account_status='active' AND r.session_version=u.session_version
        AND CAST(r.email_hash AS BINARY)=CAST(SHA2(LOWER(u.email),256) AS BINARY) ORDER BY r.id DESC LIMIT 100")->fetchAll();
}
