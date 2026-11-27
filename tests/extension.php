<?php
declare(strict_types=1);
// Local fixtures only: no gateway requests or genuine payment evidence are generated.
require __DIR__.'/phase3-fixtures.php';
require __DIR__.'/../app/modules/auth.php';
require __DIR__.'/../app/modules/admin.php';
require __DIR__.'/../app/modules/admin-security.php';
$pdo=db(); $checks=0; $fixture=null;
if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() || (int)$pdo->query('SELECT COUNT(*) FROM therapists')->fetchColumn()) throw new RuntimeException('Fresh isolated test database required.');
function extension_check(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks; echo "PASS: $label\n";
}
function extension_reject(callable $work,string $label): void {
    try { $work(); } catch (PaymentUnavailable|PDOException $e) { extension_check(true,$label); return; }
    throw new RuntimeException('FAIL: '.$label);
}
$rules=$pdo->query('SELECT demo_payments_enabled,demo_downpayment_percentage,demo_hold_minutes FROM business_settings WHERE id=1')->fetch();
$prices=$pdo->query("SELECT base_price,extra_person_fee FROM services WHERE slug='single-room-massage'")->fetch();
try {
    $fixture=new Phase3Fixtures();
    foreach ([4=>4000,5=>4750,6=>5500] as $guests=>$expected) {
        $service=$pdo->query('SELECT * FROM services WHERE id='.(int)$fixture->rooms['FL-1']['service_id'])->fetch();
        extension_check(service_total($service,$guests)===$expected,"Existing family price for $guests guests is preserved");
    }
    $pdo->exec("UPDATE services SET base_price=800.50,extra_person_fee=750.75 WHERE slug='single-room-massage'");
    $service=['base_price'=>'800.50','extra_person_fee'=>'750.75','base_capacity'=>1,'max_capacity'=>6];
    extension_check(service_total($service,1)==='800.50','Fractional base price keeps centavos');
    extension_check(service_total($service,2)==='1551.25','Fractional extra-guest price keeps centavos');
    $pdo->exec('UPDATE business_settings SET demo_payments_enabled=1 WHERE id=1');
    $booking=$fixture->book('SR-1',0);
    extension_check($booking['total_amount']==='800.50' && $booking['extra_amount']==='0.00','Fractional booking persists without a negative extra amount');
    $plan=demo_plan($booking,'downpayment');
    extension_check($plan['amount']===24015 && $plan['remaining']===56035,'Existing 30% rule computes exact centavos');
    $receipt=complete_demo_payment($fixture->users[0],$booking['booking_reference'],'downpayment','demo_maya',$booking['revision'],bin2hex(random_bytes(32)),(string)$plan['amount']);
    extension_check((int)$receipt['is_demo']===1 && (int)$receipt['amount_centavos']===24015,'Fractional checkout stays in the simulated ledger');
    extension_check((int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn()===0,'Simulated checkout creates no provider transaction');
    $password=str_repeat('a',80);
    if (in_array('argon2id',password_algos(),true)) extension_check(verify_account_password($password,new_admin_password_hash($password,$password)),'80-character administrator password works through server validation');
    $bad="abcdefghijkl\0mnop";
    extension_check((bool)validate_registration(['full_name'=>'QA User','email'=>'qa@example.test','phone'=>'','password'=>$bad,'password_confirmation'=>$bad,'terms'=>'1']),'Registration rejects a password that login would reject');
    extension_check(payment_readiness()['ready']===false && payment_config()['enabled']===false,'Actual provider checkout remains disabled');
    foreach ([null,'live','legacy_unknown'] as $environment) {
        $o=new PaymentObservation('unknown','unknown','','pending',80000,'PHP',$environment);
        extension_reject(fn()=>apply_payment_observation($o,'offline-fixture'),'Unknown or mismatched observation environment is rejected before writing');
    }
    extension_check((int)$pdo->query('SELECT COUNT(*) FROM payment_webhook_events')->fetchColumn()===0,'Rejected observations write no webhook events');
    $attempts=[];
    $insert=$pdo->prepare("INSERT INTO payment_attempts (appointment_id,public_id,request_key,provider,provider_attempt_reference,payment_type,amount_centavos,expires_at,terms_accepted_at,environment) VALUES (?,?,?,'offline-fixture','shared-reference','full',80000,UTC_TIMESTAMP()+INTERVAL 15 MINUTE,UTC_TIMESTAMP(),?)");
    foreach (['sandbox','live','legacy_unknown'] as $environment) {
        $insert->execute([$booking['id'],bin2hex(random_bytes(16)),bin2hex(random_bytes(32)),$environment]);
        $attempts[$environment]=(int)$pdo->lastInsertId();
    }
    extension_check(count(array_unique($attempts))===3,'Provider references are scoped to sandbox/live/unknown environments');
    extension_reject(fn()=>$insert->execute([$booking['id'],bin2hex(random_bytes(16)),bin2hex(random_bytes(32)),'sandbox']),'Same-environment duplicate provider attempt is rejected');
    $ledger=$pdo->prepare("INSERT INTO payments (appointment_id,provider,provider_reference,idempotency_key,amount,payment_type,status,environment) VALUES (?,'offline-fixture','shared-receipt',?,'1.00','full','pending',?)");
    foreach (['sandbox','live','legacy_unknown'] as $environment) $ledger->execute([$booking['id'],bin2hex(random_bytes(32)),$environment]);
    extension_check((int)$pdo->query('SELECT COUNT(*) FROM payments')->fetchColumn()===3,'Pending ledger fixtures can share a reference across environments');
    extension_reject(fn()=>$ledger->execute([$booking['id'],bin2hex(random_bytes(32)),'sandbox']),'Duplicate receipt reference within one environment is rejected');
    $attempt=$pdo->query('SELECT * FROM payment_attempts WHERE id='.$attempts['sandbox'])->fetch();
    apply_payment_observation(new PaymentObservation($attempt['public_id'],'shared-reference','','pending',80000,'PHP','sandbox'),'offline-fixture');
    extension_check((int)$pdo->query("SELECT COUNT(*) FROM payments WHERE status='verified'")->fetchColumn()===0,'A pending fixture observation creates no verified payment');
    reconciliation_case($attempt,'offline-fixture','timeout-reference',null,null,'initiation_uncertain');
    reconciliation_case($attempt,'offline-fixture','timeout-reference',null,null,'initiation_uncertain');
    $case=$pdo->query('SELECT * FROM payment_reconciliation_cases')->fetchAll();
    extension_check(count($case)===1 && $case[0]['environment']==='sandbox','Reconciliation retains provenance and deduplicates timeout cases');
    extension_reject(fn()=>reconcile_payment_attempt($attempt),'An unconfigured provider cannot reconcile a fixture as genuine payment');
    extension_check(payment_environment_label('sandbox')!==payment_environment_label('live') && str_contains(payment_environment_label(null),'unknown'),'Customer/admin provenance labels distinguish all environments');
    $result=admin_daily((new DateTimeImmutable('today',spa_timezone()))->format('Y-m-d'));
    extension_check($result['provider_receipts']===['sandbox'=>0,'live'=>0,'legacy_unknown'=>0],'Financial report keeps provider environments separate');
    if (isset($argv[1])) {
        $base=rtrim($argv[1],'/');
        if ($base!=='http://127.0.0.1:8099') throw new RuntimeException('Use only the isolated HTTP server.');
        $client=curl_init();
        curl_setopt_array($client,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>'',CURLOPT_TIMEOUT=>10]);
        $call=function(string $path,?array $data=null) use ($client,$base):array {
            curl_setopt_array($client,[CURLOPT_URL=>$base.$path,CURLOPT_POST=>$data!==null]);
            if ($data!==null) curl_setopt($client,CURLOPT_POSTFIELDS,http_build_query($data));
            $body=curl_exec($client);
            if ($body===false) throw new RuntimeException(curl_error($client));
            return ['status'=>curl_getinfo($client,CURLINFO_RESPONSE_CODE),'body'=>$body];
        };
        try {
            $login=$call('/auth/login.php');
            if (!preg_match('/name="csrf" value="([a-f0-9]+)"/',$login['body'],$match)) throw new RuntimeException('Missing CSRF.');
            extension_check($call('/auth/login.php',['csrf'=>$match[1],'email'=>$fixture->emails[0],'password'=>$fixture->password])['status']===303,'Isolated provenance fixture customer signs in');
            $dashboard=$call('/customer/dashboard.php');
            extension_check($dashboard['status']===200 && str_contains($dashboard['body'],payment_environment_label('sandbox')) && str_contains($dashboard['body'],payment_environment_label('live')) && str_contains($dashboard['body'],payment_environment_label(null)),'Customer activity renders sandbox/live/unknown labels from stored rows');
            $page=$call('/customer/payment-result.php?attempt='.$attempt['public_id']);
            extension_check($page['status']===200 && str_contains($page['body'],payment_environment_label('sandbox')) && !str_contains($page['body'],'Refresh payment status'),'Payment result shows provenance without offering unconfigured provider verification');
        } finally { curl_close($client); }
    }
    echo "\n$checks extension checks passed. No external provider tests performed.\n";
} finally {
    $pdo->prepare("UPDATE services SET base_price=?,extra_person_fee=? WHERE slug='single-room-massage'")->execute([$prices['base_price'],$prices['extra_person_fee']]);
    $pdo->prepare('UPDATE business_settings SET demo_payments_enabled=?,demo_downpayment_percentage=?,demo_hold_minutes=? WHERE id=1')->execute(array_values($rules));
    if ($fixture) $fixture->cleanup();
}
