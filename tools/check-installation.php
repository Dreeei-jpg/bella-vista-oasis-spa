<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$config=require __DIR__.'/../config/config.php';
require __DIR__.'/../app/database.php';
require __DIR__.'/../app/modules/staffing.php';
if (isset($argv[1]) && str_starts_with($argv[1],'--target-port=')) {
    $port=substr($argv[1],14);
    if ($config['db_host']!=='127.0.0.1' || (string)$config['db_port']!==$port || $config['db_name']!=='bella_vista_spa') {
        fwrite(STDERR,"Local configuration points to a different database. Use its configured MySQL server, or update config/local.php before starting the demo.\n");exit(1);
    }
    exit(0);
}
require_once __DIR__.'/../app/installation.php';
$report=['database'=>['host'=>$config['db_host'],'port'=>$config['db_port'],'name'=>$config['db_name']],'connected'=>false,'missing'=>[]];
try {
    $pdo=db();$report['connected']=true;
    $report['missing']=installation_missing_columns($pdo, (string)$config['db_name']);
    $report['healthy']=!$report['missing'];
    if($report['healthy']){
        $report['migrations']=$pdo->query('SELECT version FROM schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_COLUMN);
        $report['counts']=[];foreach(['users','services','rooms','therapists','appointments','health_declarations','demo_payments'] as $table)$report['counts'][$table]=(int)$pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
        $report['demo']=$pdo->query('SELECT demo_payments_enabled,demo_downpayment_percentage,demo_hold_minutes FROM business_settings WHERE id=1')->fetch();
        $report['active_therapists']=(int)$pdo->query('SELECT COUNT(*) FROM therapists WHERE is_active=1')->fetchColumn();
        $validShift=valid_staff_shift_sql('s');
        $report['future_available_shifts']=(int)$pdo->query("SELECT COUNT(*) FROM therapist_schedules s JOIN therapists t ON t.id=s.therapist_id WHERE t.is_active=1 AND s.schedule_type='available' AND s.ends_at>UTC_TIMESTAMP() AND $validShift")->fetchColumn();
        $report['shift_entries_outside_hours']=(int)$pdo->query("SELECT COUNT(*) FROM therapist_schedules s WHERE NOT $validShift")->fetchColumn();
        $report['overlapping_shift_pairs']=(int)$pdo->query("SELECT COUNT(*) FROM therapist_schedules s JOIN therapist_schedules other
            ON s.therapist_id=other.therapist_id AND s.schedule_type=other.schedule_type AND s.id<other.id
            AND other.starts_at<s.ends_at AND other.ends_at>s.starts_at")->fetchColumn();
        $report['staffing_note']=!$report['active_therapists']||!$report['future_available_shifts']?'Add active staff and publish future Available shifts before accepting appointments.':null;
    }
} catch(Throwable $e) { $report['healthy']=false;$report['error']='Database inspection failed. Check MySQL, connection settings and migrations; no credentials are printed.'; }
echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
exit($report['healthy']?0:1);
