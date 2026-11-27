<?php
declare(strict_types=1);
// Run once against a fresh version-007 _test schema. All financial rows are pending fixtures.
require __DIR__.'/phase3-fixtures.php';
$p=db(); $fixture=null; $checks=0;
function migration_check(bool $ok,string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks; echo "PASS: $label\n";
}
function run_migration(): string {
    $process=proc_open([PHP_BINARY,__DIR__.'/../tools/migrate.php'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException('Could not launch migrator.');
    fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $error=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($process)!==0) throw new RuntimeException($error);
    return $out;
}
try {
    $q=$p->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payments' AND COLUMN_NAME='environment'");
    if ($q->fetchColumn()) throw new RuntimeException('Version-007 schema required.');
    $fixture=new Phase3Fixtures(); $a=$fixture->book('SR-1',0);
    $p->prepare("INSERT INTO payments (appointment_id,provider,idempotency_key,amount,payment_type,status) VALUES (?,'migration-fixture',?,'800.00','full','pending')")->execute([$a['id'],bin2hex(random_bytes(32))]);
    $p->prepare("INSERT INTO payment_attempts (appointment_id,public_id,request_key,provider,payment_type,amount_centavos,expires_at,terms_accepted_at) VALUES (?,?,?,'migration-fixture','full',80000,UTC_TIMESTAMP()+INTERVAL 15 MINUTE,UTC_TIMESTAMP())")->execute([$a['id'],bin2hex(random_bytes(16)),bin2hex(random_bytes(32))]);
    $tables=$p->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN); $before=[];
    foreach ($tables as $table) {
        if ($table==='schema_migrations') continue;
        $columns=$p->query('SHOW COLUMNS FROM `'.$table.'`')->fetchAll(PDO::FETCH_COLUMN);
        $before[$table]=['columns'=>$columns,'rows'=>$p->query('SELECT * FROM `'.$table.'` ORDER BY 1')->fetchAll()];
    }
    migration_check(str_contains(run_migration(),'008_payment_provenance applied'),'Migration 008 applies to version 007');
    foreach ($before as $table=>$snapshot) {
        $columns='`'.implode('`,`',$snapshot['columns']).'`';
        migration_check($p->query('SELECT '.$columns.' FROM `'.$table.'` ORDER BY 1')->fetchAll()===$snapshot['rows'],"Original $table values preserved");
    }
    migration_check($p->query('SELECT environment FROM payments')->fetchColumn()==='legacy_unknown','Historical payment is not relabelled sandbox or live');
    migration_check($p->query('SELECT environment FROM payment_attempts')->fetchColumn()==='legacy_unknown','Historical attempt remains environment unknown');
    migration_check(str_contains(run_migration(),'008_payment_provenance already applied'),'Versioned migration rerun is a no-op');
    echo "\n$checks migration checks passed. No verified provider payment was created.\n";
} finally { if ($fixture) $fixture->cleanup(); }
