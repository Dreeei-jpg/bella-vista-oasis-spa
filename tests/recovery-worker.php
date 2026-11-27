<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(1);
$config=require __DIR__.'/../config/config.php';
if (!str_ends_with($config['db_name'],'_test')) exit(1);
require __DIR__.'/../app/database.php'; require __DIR__.'/../app/modules/auth.php'; require __DIR__.'/../app/modules/password-recovery.php';
$job=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
file_put_contents($job['ready'],'ready'); $deadline=microtime(true)+10;
while(!is_file($job['barrier'])) { if(microtime(true)>$deadline) exit(1); usleep(10000); }
try { complete_password_recovery($job['token'],$job['password'],$job['password'],$job['ip']); echo '{"ok":true}'; }
catch (AdminSecurityException $e) { echo json_encode(['ok'=>false,'code'=>$e->getCode()],JSON_THROW_ON_ERROR); }
