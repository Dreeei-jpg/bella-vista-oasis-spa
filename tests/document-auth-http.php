<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(1);
$config=require __DIR__.'/../config/config.php';
$base=rtrim($argv[1]??'http://127.0.0.1:8099','/');
if (!str_ends_with($config['db_name'],'_test') || $base!=='http://127.0.0.1:8099') exit("Use a separate _test database and its isolated server on 8099.\n");
require __DIR__.'/../app/database.php'; require __DIR__.'/../app/modules/auth.php';
$pdo=db(); $checks=0; $ids=[]; $emails=[]; $stateFile=__DIR__.'/../var/document-auth-fixtures.json';
function auth_check(bool $ok,string $label): void { global $checks; if (!$ok) throw new RuntimeException('FAIL: '.$label); ++$checks; echo "PASS: $label\n"; }
function auth_csrf(array $r): string { if (!preg_match('/name="csrf" value="([a-f0-9]{64})"/',$r['body'],$m)) throw new RuntimeException('Missing CSRF.'); return $m[1]; }
function auth_row(int $id): array { $q=db()->prepare('SELECT * FROM users WHERE id=?');$q->execute([$id]);return $q->fetch(); }
function auth_snapshot(): array { $out=[]; foreach(db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $out[$t]=hash('sha256',serialize(db()->query('SELECT * FROM `'.$t.'` ORDER BY 1')->fetchAll())); return $out; }
function auth_cleanup(array $ids,array $emails,int $attemptStart): void {
    foreach ($ids as $id) {
        $q=db()->prepare("SELECT COUNT(*) FROM users WHERE id=? AND full_name LIKE 'Document QA %'");$q->execute([$id]);
        if (!(int)$q->fetchColumn()) throw new RuntimeException('Refusing unrecognized fixture cleanup.');
    }
    foreach ($ids as $id) {
        db()->prepare('DELETE FROM password_recovery_events WHERE user_id=? OR actor_user_id=?')->execute([$id,$id]);
        db()->prepare('DELETE FROM password_reset_tokens WHERE user_id=? OR created_by=?')->execute([$id,$id]);
    }
    foreach ($ids as $id) {
        db()->prepare('DELETE FROM password_recovery_requests WHERE user_id=? OR handled_by=?')->execute([$id,$id]);
        db()->prepare('DELETE FROM admin_security_throttles WHERE user_id=?')->execute([$id]);
        db()->prepare('DELETE FROM users WHERE id=?')->execute([$id]);
    }
    foreach ($emails as $email) db()->prepare('DELETE FROM login_attempts WHERE email_hash=?')->execute([hash('sha256',$email)]);
    db()->prepare('DELETE FROM password_recovery_attempts WHERE id>? AND ip_hash=?')->execute([$attemptStart,hash('sha256','127.0.0.1')]);
}
if (in_array('--cleanup',$argv,true)) {
    $s=json_decode(file_get_contents($stateFile),true,512,JSON_THROW_ON_ERROR);
    if ($s['database']!==$config['db_name']) exit('Fixture target mismatch.');
    auth_cleanup($s['ids'],$s['emails'],$s['attempt_start']);
    auth_check(auth_snapshot()===$s['baseline'],'All isolated pre-test rows restored after browser fixture cleanup');
    unlink($stateFile); exit;
}
if (is_file($stateFile)) exit('Clean up retained document-auth fixtures first.');
if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()) exit('Use an empty isolated test database.');
final class DocumentAuthClient {
    private CurlHandle $c;
    function __construct() { $this->c=curl_init();curl_setopt_array($this->c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_COOKIEFILE=>'',CURLOPT_TIMEOUT=>10]); }
    function call(string $path,?array $data=null): array {
        global $base; curl_setopt($this->c,CURLOPT_URL,$base.$path);
        if ($data===null) curl_setopt($this->c,CURLOPT_HTTPGET,true); else curl_setopt_array($this->c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($data)]);
        $r=curl_exec($this->c); if ($r===false) throw new RuntimeException(curl_error($this->c));
        $size=curl_getinfo($this->c,CURLINFO_HEADER_SIZE);
        return ['status'=>curl_getinfo($this->c,CURLINFO_RESPONSE_CODE),'headers'=>substr($r,0,$size),'body'=>substr($r,$size)];
    }
    function login(string $email,#[SensitiveParameter] string $pw): array { return $this->call('/auth/login.php',['csrf'=>auth_csrf($this->call('/auth/login.php')),'email'=>$email,'password'=>$pw]); }
    function forgot(string $email): array { return $this->call('/auth/forgot-password.php',['csrf'=>auth_csrf($this->call('/auth/forgot-password.php')),'email'=>$email]); }
    function reset(string $token,#[SensitiveParameter] string $pw,?string $confirm=null): array { return $this->call('/auth/reset-password.php',['csrf'=>auth_csrf($this->call('/auth/reset-password.php')),'token'=>$token,'password'=>$pw,'password_confirmation'=>$confirm??$pw]); }
}
$prefix='document-auth-'.bin2hex(random_bytes(5)); $old='Original-'.bin2hex(random_bytes(12)); $new='Changed-'.bin2hex(random_bytes(12)); $adminPassword='Administrator-'.bin2hex(random_bytes(10));
$baseline=auth_snapshot(); $attemptStart=(int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM password_recovery_attempts')->fetchColumn(); $passed=false;
$customer=new DocumentAuthClient(); $guest=new DocumentAuthClient(); $admin=new DocumentAuthClient(); $resetter=new DocumentAuthClient();
$unknown=$prefix.'-unknown@example.test'; $emails[]=$unknown;
try {
    foreach ([[$customer,'Customer',$old],[$admin,'Administrator',$adminPassword]] as [$client,$name,$pw]) {
        $email=$prefix.'-'.strtolower($name).'@example.test'; $emails[]=$email;
        $r=$client->call('/auth/register.php');
        $post=['csrf'=>auth_csrf($r),'full_name'=>'Document QA '.$name,'email'=>$email,'password'=>$pw,'password_confirmation'=>$pw,'terms'=>'1'];
        $response=$client->call('/auth/register.php',$post);
        $q=$pdo->prepare('SELECT id,password_hash FROM users WHERE email=?');$q->execute([$email]);$row=$q->fetch();
        if ($row) $ids[]=(int)$row['id'];
        auth_check($response['status']===303 && (bool)$row,'R1: Complete registration persists an account');
        auth_check($row['password_hash']!==$pw && verify_account_password($pw,$row['password_hash']),'R2: users.password_hash contains a verifiable hash, not plaintext');
        auth_check(str_contains($response['headers'],'/auth/login.php') && $client->call('/customer/dashboard.php')['status']===303,'R1: Registration redirects to sign in without granting a session');
        auth_check(str_contains($client->call('/auth/login.php')['body'],'Your account is ready.'),'R1: Registration success appears on sign in');
        auth_check($client->login($email,$pw)['status']===303,'L1: New account signs in');
        $dashboard=$client->call('/customer/dashboard.php');
        auth_check($dashboard['status']===200 && str_contains($dashboard['body'],'Document QA '.$name),'R1/L1: Account name appears on the dashboard after sign in');
    }
    [$customerId,$adminId]=$ids; $customerEmail=$prefix.'-customer@example.test';$adminEmail=$prefix.'-administrator@example.test';
    $pdo->prepare("UPDATE users SET role='admin' WHERE id=?")->execute([$adminId]);
    $admin->call('/auth/logout.php',['csrf'=>auth_csrf($admin->call('/admin/security.php'))]);
    auth_check($admin->login($adminEmail,$adminPassword)['status']===303,'Administrator fixture signs in to management');
    $count=(int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $duplicate=$guest->call('/auth/register.php',['csrf'=>auth_csrf($guest->call('/auth/register.php')),'full_name'=>'Duplicate QA','email'=>$customerEmail,'password'=>$old,'password_confirmation'=>$old,'terms'=>'1']);
    auth_check(str_contains($duplicate['body'],'email already exists') && (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()===$count,'R3: Duplicate email is rejected without another row');
    $blank=$guest->call('/auth/register.php',['csrf'=>auth_csrf($guest->call('/auth/register.php'))]);
    auth_check(str_contains($blank['body'],'Enter your full name') && (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()===$count,'R4: Server rejects empty registration even without native validation');
    foreach (['juan@','juan.com'] as $invalid) {
        $r=$guest->call('/auth/register.php',['csrf'=>auth_csrf($guest->call('/auth/register.php')),'full_name'=>'Document QA Invalid','email'=>$invalid,'password'=>$old,'password_confirmation'=>$old,'terms'=>'1']);
        auth_check(str_contains($r['body'],'Enter a valid email address.'),'R5: Invalid registration email rejected: '.$invalid);
    }
    auth_check($guest->call('/customer/dashboard.php')['status']===303,'S1: Anonymous direct dashboard access redirects to sign in');
    foreach ([[$customerEmail,'incorrect-password'],[$unknown,$old]] as [$email,$pw]) {
        $r=$guest->login($email,$pw);
        auth_check(str_contains($r['body'],'email address or password is incorrect') && $guest->call('/customer/dashboard.php')['status']===303,'L2/L3: Wrong password or unknown email does not authenticate');
    }
    $r=$guest->login('',''); auth_check(str_contains($r['body'],'id="email-error"') && str_contains($r['body'],'id="password-error"'),'L4: Empty login has a server error for each field');
    $r=$guest->login("' OR '1'='1","' OR '1'='1");
    auth_check($guest->call('/customer/dashboard.php')['status']===303 && str_contains($r['body'],'id="email-error"'),'L5: Malformed login input does not authenticate');
    $customer->call('/auth/logout.php',['csrf'=>auth_csrf($customer->call('/customer/dashboard.php'))]);
    auth_check($customer->call('/customer/dashboard.php')['status']===303,'S2: Direct dashboard access is denied after logout');
    auth_check($customer->login($customerEmail,$old)['status']===303,'L1: Existing customer credentials sign in');
    $r=$guest->forgot($customerEmail); auth_check($r['status']===303,'F1: Known account recovery request accepted');
    $notice=$guest->call('/auth/forgot-password.php')['body'];
    auth_check(str_contains($notice,'Your request has been recorded.') && !str_contains($notice,'#token='),'F1: Request success does not expose a reset credential');
    $r=$guest->forgot($unknown);$unknownNotice=$guest->call('/auth/forgot-password.php')['body'];
    auth_check($r['status']===303 && str_contains($unknownNotice,'Your request has been recorded.') && (int)$pdo->query('SELECT COUNT(*) FROM password_recovery_requests')->fetchColumn()===1,'F2: Unknown email gets the same public response without an account or reset request');
    auth_check($guest->forgot('not-an-email')['status']===422,'Recovery validates email server-side');
    auth_check($guest->call('/admin/recovery.php')['status']===303 && $customer->call('/admin/recovery.php')['status']===403,'Only administrators can access the recovery queue');
    $requestId=(int)$pdo->query('SELECT id FROM password_recovery_requests')->fetchColumn();
    $act=function(string $action,string $pw,bool $confirmed=true) use ($admin,$requestId): array { return $admin->call('/admin/recovery.php',['csrf'=>auth_csrf($admin->call('/admin/recovery.php')),'request_id'=>(string)$requestId,'current_password'=>$pw,'action'=>$action,'confirm_identity'=>$confirmed?'1':'0']); };
    $getToken=function(array $r): string { if ($r['status']!==201 || !preg_match('/reset-password\.php#token=([a-f0-9]{64})/',$r['body'],$m)) throw new RuntimeException('Expected a one-time reset link.'); return $m[1]; };
    auth_check($admin->call('/admin/recovery.php',['csrf'=>'invalid','request_id'=>$requestId,'action'=>'issue'])['status']===403,'Reset-link issuance requires CSRF');
    auth_check($act('issue','wrong-password')['status']===422,'Reset-link issuance requires the administrator password');
    auth_check($act('issue',$adminPassword,false)['status']===422,'Reset-link issuance requires identity confirmation');
    $issued=$act('issue',$adminPassword);$token=$getToken($issued);
    auth_check(str_contains($issued['headers'],'no-store') && str_contains($issued['headers'],'no-referrer'),'Reset-link response is not cached or shared as a referrer');
    $stored=$pdo->query('SELECT * FROM password_reset_tokens ORDER BY id DESC LIMIT 1')->fetch();
    auth_check($stored['token_hash']===hash('sha256',$token) && $stored['token_hash']!==$token,'Only the reset-token hash is stored');
    auth_check(!str_contains($admin->call('/admin/recovery.php')['body'],$token),'Refreshing the administrator queue cannot reveal the raw token');
    $guest->forgot($customerEmail);
    auth_check((int)$pdo->query('SELECT COUNT(*) FROM password_recovery_requests')->fetchColumn()===1 && $pdo->query('SELECT revoked_at FROM password_reset_tokens')->fetchColumn()===null,'Repeated public request neither duplicates nor invalidates a link');
    auth_check($resetter->call('/auth/reset-password.php',['csrf'=>'bad','token'=>$token,'password'=>$new])['status']===403,'Password reset requires CSRF');
    auth_check($resetter->reset($token,'short')['status']===422,'Reset rejects weak passwords');
    auth_check($resetter->reset($token,$new,'different-confirmation')['status']===422,'Reset rejects mismatched confirmation');
    auth_check($resetter->reset($token,$old)['status']===422,'Reset rejects the unchanged password');
    auth_check($resetter->reset(str_repeat('0',64),$new)['status']===422,'Reset rejects a forged token');
    $pdo->exec('UPDATE password_reset_tokens SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND');
    auth_check($resetter->reset($token,$new)['status']===422,'Reset rejects an expired link');
    auth_check($act('revoke',$adminPassword)['status']===303,'Administrator can revoke outstanding reset links');
    auth_check($resetter->reset($token,$new)['status']===422,'A revoked link cannot change the password');
    $guest->forgot($customerEmail);$requestId=(int)$pdo->query('SELECT MAX(id) FROM password_recovery_requests')->fetchColumn();
    $act=function() use ($admin,$requestId,$adminPassword): array { return $admin->call('/admin/recovery.php',['csrf'=>auth_csrf($admin->call('/admin/recovery.php')),'request_id'=>(string)$requestId,'current_password'=>$adminPassword,'action'=>'issue','confirm_identity'=>'1']); };
    $oldToken=$getToken($act());$token=$getToken($act());
    auth_check($resetter->reset($oldToken,$new)['status']===422,'Replacing a reset link invalidates the previous link');
    $before=auth_row($customerId); $adminBefore=auth_row($adminId);
    $r=$resetter->reset($token,$new);
    auth_check($r['status']===200 && str_contains($r['body'],'login.php'),'F1: Valid single-use link completes password reset');
    auth_check(str_contains($resetter->call('/auth/login.php')['body'],'Your password has been reset.'),'F1: Reset success is visible on sign in');
    $after=auth_row($customerId);
    auth_check(verify_account_password($new,$after['password_hash']) && !verify_account_password($old,$after['password_hash']) && (int)$after['session_version']===(int)$before['session_version']+1,'Reset stores a new hash and invalidates old session versions');
    auth_check($customer->call('/customer/dashboard.php')['status']===303,'Existing customer session loses access after recovery');
    auth_check($admin->call('/admin/security.php')['status']===200 && auth_row($adminId)===$adminBefore,'Another account and administrator session are unchanged');
    auth_check(str_contains($guest->login($customerEmail,$old)['body'],'email address or password is incorrect'),'F3: OLD password fails after recovery');
    auth_check($guest->login($customerEmail,$new)['status']===303 && str_contains($guest->call('/customer/dashboard.php')['body'],'Document QA Customer'),'F4: NEW password signs in to the existing account');
    auth_check($resetter->reset($token,$new)['status']===422,'A successfully consumed reset link cannot be reused');
    $events=$pdo->query('SELECT * FROM password_recovery_events')->fetchAll();
    auth_check(in_array('password_reset',array_column($events,'event_type'),true) && !str_contains(json_encode($events),$token) && !str_contains(json_encode($events),$new),'Recovery audit records decisions without tokens or passwords');
    $rateEmail=$prefix.'-rate@example.test';$emails[]=$rateEmail;
    for($i=0;$i<5;$i++) $resetter->forgot($rateEmail);
    auth_check($resetter->forgot($rateEmail)['status']===429,'Recovery requests have a persistent per-email throttle');
    $passed=true;
    echo "\n$checks document authentication/recovery HTTP checks passed.\n";
    if (in_array('--keep-browser-fixtures',$argv,true)) file_put_contents($stateFile,json_encode(['database'=>$config['db_name'],'ids'=>$ids,'emails'=>$emails,'customer_email'=>$customerEmail,'customer_password'=>$new,'admin_email'=>$adminEmail,'admin_password'=>$adminPassword,'attempt_start'=>$attemptStart,'baseline'=>$baseline],JSON_THROW_ON_ERROR));
} finally {
    if (!$passed || !in_array('--keep-browser-fixtures',$argv,true)) { auth_cleanup($ids,$emails,$attemptStart); auth_check(auth_snapshot()===$baseline,'Original isolated rows preserved after fixture cleanup'); }
}
