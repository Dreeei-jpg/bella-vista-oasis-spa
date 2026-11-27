<?php
declare(strict_types=1);
// Isolated mail sink. This suite never contacts a mail provider.
if (PHP_SAPI !== 'cli') exit(1);
$config = require __DIR__.'/../config/config.php';
$base = $argv[1] ?? 'http://127.0.0.1:8099';
if (!str_ends_with($config['db_name'], '_test') || $config['db_host'] !== '127.0.0.1' || $base !== 'http://127.0.0.1:8099') {
    throw new RuntimeException('Use the isolated local database and HTTP server.');
}
require __DIR__.'/../app/database.php';
require __DIR__.'/../app/modules/auth.php';
require __DIR__.'/../app/modules/password-recovery.php';

function email_check(bool $result, string $description): void
{
    global $checks;
    if (!$result) throw new RuntimeException('FAIL '.$description);
    ++$checks;
    echo "PASS $description\n";
}

function auth_client(): CurlHandle
{
    $client=curl_init();
    curl_setopt_array($client,[CURLOPT_COOKIEFILE=>'',CURLOPT_RETURNTRANSFER=>true,CURLOPT_HEADER=>true,CURLOPT_TIMEOUT=>10]);
    return $client;
}

function auth_request(CurlHandle $client,string $path,#[SensitiveParameter] ?array $body=null): array
{
    global $base;
    curl_setopt($client,CURLOPT_URL,$base.$path);
    if ($body===null) curl_setopt($client,CURLOPT_HTTPGET,true);
    else curl_setopt_array($client,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query($body)]);
    $response=curl_exec($client);
    if ($response===false) throw new RuntimeException('Isolated HTTP request failed.');
    $size=curl_getinfo($client,CURLINFO_HEADER_SIZE);
    return [curl_getinfo($client,CURLINFO_RESPONSE_CODE),substr($response,$size),substr($response,0,$size)];
}

function auth_form(CurlHandle $client,string $path,#[SensitiveParameter] array $body): array
{
    [, $html]=auth_request($client,$path);
    if (!preg_match('/name="csrf" value="([a-f0-9]{64})"/',$html,$match)) throw new RuntimeException('Missing CSRF field.');
    return auth_request($client,$path,['csrf'=>$match[1]]+$body);
}

$checks=0; $ids=[];
$prefix='recovery-'.bin2hex(random_bytes(6));
$email=$prefix.'@example.test';
$admin=$prefix.'-admin@example.test';
$ip=$prefix;
$old='Initial-'.bin2hex(random_bytes(14));
$new='Updated-'.bin2hex(random_bytes(14));
$pdo=db();
$firstAttempt=(int)$pdo->query('SELECT COALESCE(MAX(id),0) FROM password_recovery_attempts')->fetchColumn();
$oldConfig=$config;
$config=array_replace($config,[
    'recovery_mail_enabled'=>true,
    'recovery_mail_from'=>'spa@example.test',
    'recovery_public_url'=>'https://spa.example.test/public/',
    'recovery_resend_key'=>'re_local_fixture',
]);
$messages=[];
$outcome='failed';
$send=function(array $settings, array $payload, string $idempotencyKey) use (&$messages,&$outcome): string {
    $messages[]=['payload'=>$payload,'key'=>$idempotencyKey];
    return $outcome;
};
try {
    $insert=$pdo->prepare("INSERT INTO users(full_name,email,password_hash,role,terms_accepted_at) VALUES (?,?,?, ?,UTC_TIMESTAMP())");
    foreach ([$email=>'customer',$admin=>'admin'] as $address=>$role) {
        $insert->execute(['Email Recovery QA',$address,password_hash($old,PASSWORD_DEFAULT),$role]);
        $ids[]=(int)$pdo->lastInsertId();
    }
    $tokens=$pdo->prepare('SELECT * FROM password_reset_tokens WHERE user_id=? ORDER BY id DESC');
    $reset=static fn(CurlHandle $c,string $token,string $password): array=>auth_form($c,'/auth/reset-password.php',['token'=>$token,'password'=>$password,'password_confirmation'=>$password]);
    $login=static fn(CurlHandle $c,string $password): array=>auth_form($c,'/auth/login.php',['email'=>$email,'password'=>$password]);
    $readToken=static function(array $message): string {
        if (!preg_match('~https://spa\.example\.test/public/auth/reset-password\.php#token=([a-f0-9]{64})~',$message['payload']['text'],$match)) throw new RuntimeException('Expected configured HTTPS reset link.');
        return $match[1];
    };
    email_check(recovery_mail_settings($config)!==null,'Trusted HTTPS mail configuration accepted');
    foreach (['http://spa.example.test','https://evil.example@spa.example.test','https://spa.example.test/public?next=elsewhere'] as $bad) {
        email_check(recovery_mail_settings(array_replace($config,['recovery_public_url'=>$bad]))===null,'Unsafe configured link base rejected');
    }
    foreach ([[202,'{"id":"fixture"}','accepted'],[200,'{}','uncertain'],[422,'{}','failed'],[429,'{}','failed'],[503,'{}','uncertain'],[0,false,'uncertain']] as [$status,$body,$expected]) {
        email_check(recovery_mail_outcome($status,$body)===$expected,'Provider response classification '.$status.' as '.$expected);
    }
    request_password_recovery($prefix.'-unknown@example.test',$ip,$send);
    request_password_recovery($admin,$ip,$send);
    email_check(!$messages,'Unknown addresses and administrator accounts receive no automated email');
    $client=auth_client(); $resetClient=auth_client(); $anonymous=auth_client();
    email_check($login($client,$old)[0]===303,'OLD password works before reset');
    request_password_recovery($email,$ip,$send);
    $tokens->execute([$ids[0]]); $failed=$tokens->fetch();
    $failedToken=$readToken($messages[0]);
    email_check($failed['delivery_status']==='failed' && $failed['revoked_at']!==null,'Definitive mail rejection revokes the token');
    email_check(($pdo->query('SELECT status FROM password_recovery_requests WHERE id='.(int)$failed['request_id'])->fetchColumn())==='pending','Mail failure returns request to administrator fallback');
    email_check($reset($resetClient,$failedToken,$new)[0]===422,'Rejected delivery link cannot reset the password');
    $outcome='uncertain';
    request_password_recovery($email,$ip,$send);
    $uncertainToken=$readToken($messages[1]);
    $tokens->execute([$ids[0]]); $uncertain=$tokens->fetch();
    email_check($uncertain['delivery_status']==='uncertain' && $uncertain['revoked_at']===null,'Ambiguous timeout preserves a potentially delivered link');
    request_password_recovery($email,$ip,$send);
    email_check(count($messages)===2,'Repeated requests preserve a usable token and avoid duplicate email');
    $pdo->prepare('UPDATE password_reset_tokens SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE id=?')->execute([$uncertain['id']]);
    email_check($reset($resetClient,$uncertainToken,$new)[0]===422,'Expired email link is rejected');
    $outcome='accepted';
    request_password_recovery($email,$ip,$send);
    $token=$readToken($messages[2]);
    $tokens->execute([$ids[0]]); $accepted=$tokens->fetch();
    email_check($messages[2]['payload']['to']===[$email] && $messages[2]['key']==='password-reset-'.hash('sha256',$token),'Mail sink captured the configured recipient, link and idempotency key');
    email_check($accepted['delivery_status']==='accepted' && $accepted['created_by']===null && $accepted['token_hash']===hash('sha256',$token),'Database records provider acceptance and only a token digest');
    email_check($reset($resetClient,str_repeat('0',64),$new)[0]===422,'Invalid email link is rejected');
    [$status,$body]=$reset($resetClient,$token,$new);
    email_check($status===200 && json_decode($body,true)['redirect']==='/auth/login.php','Valid emailed token resets the password and directs to login');
    email_check(str_contains(auth_request($resetClient,'/auth/login.php')[1],'Your password has been reset.'),'Sign-in displays the reset success message');
    email_check(auth_request($client,'/customer/dashboard.php')[0]===303,'Previously signed-in session is invalidated by recovery');
    email_check($reset($resetClient,$token,$new)[0]===422,'Used email link cannot be reused');
    email_check(str_contains($login($anonymous,$old)[1],'email address or password is incorrect'),'OLD password fails after reset');
    email_check($login($anonymous,$new)[0]===303 && str_contains(auth_request($anonymous,'/customer/dashboard.php')[1],'Email Recovery QA'),'NEW password signs in to the same customer account');
    if (isset($argv[2])) {
        $cookies=curl_getinfo($anonymous,CURLINFO_COOKIELIST);
        if (!preg_match('/bella_vista_session\s+([a-zA-Z0-9,-]+)$/',implode("\n",$cookies),$match)) throw new RuntimeException('Missing fixture session.');
        $file=rtrim($argv[2],'/\\').'/sess_'.$match[1];
        $data=file_get_contents($file);
        if (!is_string($data) || !preg_match('/last_activity\|i:\d+;/',$data)) throw new RuntimeException('Missing fixture activity timestamp.');
        file_put_contents($file,preg_replace('/last_activity\|i:\d+;/','last_activity|i:1;',$data),LOCK_EX);
        email_check(auth_request($anonymous,'/customer/dashboard.php')[0]===303,'Inactive session expires and returns to login');
    }
    echo "$checks recovery-email and session assertions passed.\n";
} finally {
    $config=$oldConfig;
    foreach ($ids as $id) {
        foreach (['password_recovery_events','password_reset_tokens','password_recovery_requests','users'] as $table) {
            $column=$table==='users'?'id':'user_id';
            $pdo->prepare("DELETE FROM $table WHERE $column=?")->execute([$id]);
        }
    }
    $pdo->prepare("DELETE FROM password_recovery_attempts WHERE id>? AND (ip_hash=? OR (action='consume' AND ip_hash=?))")->execute([$firstAttempt,hash('sha256',$ip),hash('sha256','127.0.0.1')]);
    $pdo->prepare('DELETE FROM login_attempts WHERE email_hash=?')->execute([hash('sha256',$email)]);
}
