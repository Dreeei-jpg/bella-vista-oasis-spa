<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(1);
$config=require __DIR__.'/../config/config.php';
if (!str_ends_with($config['db_name'],'_test')) exit('Separate test database required.');
require __DIR__.'/../app/database.php'; require __DIR__.'/../app/modules/auth.php'; require __DIR__.'/../app/modules/password-recovery.php';
$p=db(); $checks=0; $ids=[]; $prefix='recovery-race-'.bin2hex(random_bytes(5)); $password='Initial-'.bin2hex(random_bytes(12));
function recovery_check(bool $ok,string $label): void { global $checks; if(!$ok)throw new RuntimeException('FAIL: '.$label); ++$checks; echo "PASS: $label\n"; }
function recovery_reject(callable $work,string $label,int $code=422): void { try{$work();}catch(AdminSecurityException $e){recovery_check($e->getCode()===$code,$label);return;}throw new RuntimeException('FAIL: '.$label); }
function recovery_race(array $jobs): array {
    $barrier=__DIR__.'/../var/recovery-race-'.bin2hex(random_bytes(5)); $processes=[];
    try {
        foreach($jobs as $i=>$job) {
            $ready=$barrier.'-'.$i;
            $process=proc_open([PHP_BINARY,__DIR__.'/recovery-worker.php'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
            if(!is_resource($process))throw new RuntimeException('Worker launch failed.');
            $job+=['ready'=>$ready,'barrier'=>$barrier]; fwrite($pipes[0],json_encode($job,JSON_THROW_ON_ERROR)); fclose($pipes[0]);$processes[]=[$process,$pipes,$ready];
        }
        $deadline=microtime(true)+8;
        while(!is_file($processes[0][2]) || !is_file($processes[1][2])){if(microtime(true)>$deadline)throw new RuntimeException('Worker readiness timeout.');usleep(10000);}
        file_put_contents($barrier,'go');$results=[];
        foreach($processes as [$process,$pipes]) {
            $out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            if(proc_close($process)!==0)throw new RuntimeException('Reset worker failed: '.$error);
            $results[]=json_decode($out,true,512,JSON_THROW_ON_ERROR);
        }
        return $results;
    } finally { if(is_file($barrier))unlink($barrier);foreach($processes as $job)if(is_file($job[2]))unlink($job[2]); }
}
try {
    foreach(['customer','admin'] as $role) {
        $q=$p->prepare('INSERT INTO users (full_name,email,password_hash,role,terms_accepted_at) VALUES (?,?,?,?,UTC_TIMESTAMP())');
        $q->execute(['Recovery Race QA '.$role,$prefix.'-'.$role.'@example.test',password_hash($password,PASSWORD_DEFAULT),$role]);$ids[$role]=(int)$p->lastInsertId();
    }
    $email=$prefix.'-customer@example.test'; $ip=$prefix.'-ip';
    request_password_recovery($email,$ip);$request=(int)$p->query('SELECT MAX(id) FROM password_recovery_requests')->fetchColumn();
    $issue=fn()=>manage_password_recovery($ids['admin'],1,$password,'issue',(string)$request,true);
    $link=$issue();
    $p->prepare('UPDATE users SET session_version=session_version+1 WHERE id=?')->execute([$ids['customer']]);
    recovery_reject(fn()=>complete_password_recovery($link['token'],'Changed-1234567890','Changed-1234567890',$ip),'A session-version change invalidates outstanding recovery links');
    recovery_reject($issue,'An outdated recovery request cannot be reissued');
    request_password_recovery($email,$ip);$request=(int)$p->query('SELECT MAX(id) FROM password_recovery_requests')->fetchColumn();
    $link=manage_password_recovery($ids['admin'],1,$password,'issue',(string)$request,true);
    $p->prepare('UPDATE users SET email=? WHERE id=?')->execute([$prefix.'-changed@example.test',$ids['customer']]);
    recovery_reject(fn()=>complete_password_recovery($link['token'],'Changed-1234567890','Changed-1234567890',$ip),'An email change invalidates the original recovery credential');
    $p->prepare('UPDATE users SET email=?,account_status=\'inactive\' WHERE id=?')->execute([$email,$ids['customer']]);
    recovery_reject(fn()=>complete_password_recovery($link['token'],'Changed-1234567890','Changed-1234567890',$ip),'An inactive account cannot consume a reset link');
    $count=(int)$p->query('SELECT COUNT(*) FROM password_recovery_requests')->fetchColumn();request_password_recovery($email,$ip);
    recovery_check((int)$p->query('SELECT COUNT(*) FROM password_recovery_requests')->fetchColumn()===$count,'Inactive-account requests do not create a new usable request');
    $p->prepare("UPDATE users SET account_status='active' WHERE id=?")->execute([$ids['customer']]);
    $link=manage_password_recovery($ids['admin'],1,$password,'issue',(string)$request,true);
    $p->prepare('UPDATE users SET session_version=session_version+1 WHERE id=?')->execute([$ids['admin']]);
    recovery_reject(fn()=>manage_password_recovery($ids['admin'],1,$password,'revoke',(string)$request,false),'A stale administrator session cannot manage recovery',403);
    $a='Winner-A-'.bin2hex(random_bytes(10));$b='Winner-B-'.bin2hex(random_bytes(10));
    $results=recovery_race([['token'=>$link['token'],'password'=>$a,'ip'=>$ip.'-a'],['token'=>$link['token'],'password'=>$b,'ip'=>$ip.'-b']]);
    recovery_check(count(array_filter($results,fn($r)=>$r['ok']))===1,'Two independent reset processes consume one token only once');
    $q=$p->prepare('SELECT password_hash,session_version FROM users WHERE id=?');$q->execute([$ids['customer']]);$user=$q->fetch();
    recovery_check((int)$user['session_version']===3 && (verify_account_password($a,$user['password_hash']) xor verify_account_password($b,$user['password_hash'])),'Concurrent recovery commits exactly one password and one session invalidation');
    $q=$p->prepare("SELECT COUNT(*) FROM password_recovery_events WHERE user_id=? AND event_type='password_reset'");$q->execute([$ids['customer']]);
    recovery_check((int)$q->fetchColumn()===1,'Only one reset completion audit event is committed');
    $rateIp=$ip.'-rate';
    for($i=0;$i<20;$i++) { try{complete_password_recovery('bad','irrelevant','irrelevant',$rateIp);}catch(AdminSecurityException $e){if($e->getCode()!==422)throw $e;} }
    recovery_reject(fn()=>complete_password_recovery('bad','irrelevant','irrelevant',$rateIp),'Invalid-token attempts persist and trigger the IP throttle',429);
    echo "\n$checks recovery state/concurrency checks passed.\n";
} finally {
    foreach($ids as $id) { $p->prepare('DELETE FROM password_recovery_events WHERE user_id=? OR actor_user_id=?')->execute([$id,$id]);$p->prepare('DELETE FROM password_reset_tokens WHERE user_id=? OR created_by=?')->execute([$id,$id]); }
    foreach($ids as $id) { $p->prepare('DELETE FROM password_recovery_requests WHERE user_id=? OR handled_by=?')->execute([$id,$id]);$p->prepare('DELETE FROM admin_security_throttles WHERE user_id=?')->execute([$id]);$p->prepare('DELETE FROM users WHERE id=?')->execute([$id]); }
    foreach([$prefix.'-ip',$prefix.'-ip-a',$prefix.'-ip-b',$prefix.'-ip-rate'] as $ip) $p->prepare('DELETE FROM password_recovery_attempts WHERE ip_hash=?')->execute([hash('sha256',$ip)]);
}
