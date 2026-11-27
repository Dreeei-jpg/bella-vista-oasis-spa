<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../app/database.php';
require __DIR__.'/../app/installation.php';
require __DIR__.'/../app/modules/auth.php';
$checks=0;
function hosting_check(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    ++$checks; echo "PASS: $label\n";
}
$valid=['db_host'=>'sql123.infinityfree.com','db_port'=>'3306','db_name'=>'if0_123_demo','db_user'=>'if0_123','db_password'=>"private'password\\value",'hosting_profile'=>'infinityfree'];
validate_database_configuration($valid);
hosting_check(true,'Hosted configuration accepts a password containing quotes/backslashes without altering it');
foreach (['db_host'=>'localhost','db_port'=>'3307','db_user'=>'root','db_password'=>'','db_name'=>'REPLACE_WITH_FULL_DATABASE_NAME'] as $key=>$value) {
    try { validate_database_configuration(array_replace($valid,[$key=>$value])); throw new RuntimeException('Invalid configuration accepted.'); }
    catch (DatabaseConfigurationException $exception) { hosting_check(database_error_reference($exception)==='BV-DB-CONFIG','Rejects invalid hosted '.$key); }
}
foreach ([' sql123.infinityfree.com','sql123.infinityfree.com;dbname=other',"sql123.infinityfree.com\n"] as $host) {
    try { validate_database_configuration(array_replace($valid,['db_host'=>$host])); throw new RuntimeException('Invalid host accepted.'); }
    catch (DatabaseConfigurationException $exception) { hosting_check(true,'Rejects malformed connection hostname'); }
}
$local=array_replace($valid,['hosting_profile'=>'local','db_host'=>'127.0.0.1','db_port'=>'3307','db_user'=>'root','db_password'=>'']);
validate_database_configuration($local);
hosting_check(true,'Existing local development settings remain supported');
foreach ([1045,1049,1054,1146,2002] as $number) {
    $exception=new PDOException('PRIVATE sql or customer content');
    $exception->errorInfo=['HY000',$number,'PRIVATE provider text'];
    $reference=database_error_reference($exception);
    hosting_check($reference==='BV-DB-'.$number && !str_contains($reference,'PRIVATE'),'Database reference '.$number.' excludes exception text');
    hosting_check(database_error_advice($reference)!=='','Installation provides advice for '.$number);
}
hosting_check(database_error_reference(new RuntimeException('PRIVATE'))==='BV-SERVICE','Unexpected exceptions have a generic reference');
hosting_check(in_array('phone',installation_schema_requirements()['users'],true) && in_array('terms_version',installation_schema_requirements()['users'],true),'Installer checks registration-specific columns');
hosting_check(isset(installation_schema_requirements()['login_attempts']),'Installer checks the login throttle table');
$password='Hosting-QA-'.bin2hex(random_bytes(10));
$hash=password_hash($password,PASSWORD_DEFAULT);
hosting_check(verify_account_password($password,$hash) && !verify_account_password('wrong-password',$hash),'Existing password hashing/verifying contract is preserved');
hosting_check((bool)validate_customer_password('short','short'),'Weak registration passwords remain rejected');
hosting_check((bool)validate_customer_password($password,'different'),'Password confirmation remains enforced');
$_SESSION=['after_login'=>'booking','booking_service_id'=>3];
hosting_check(authentication_destination('customer')==='/booking.php' && $_SESSION['booking_service_id']===3,'Pending booking destination and service survive signing in');
$_SESSION=[];
hosting_check(authentication_destination('customer')==='/customer/dashboard.php','Ordinary customer sign-in reaches the dashboard');
hosting_check(authentication_destination('admin')==='/admin/index.php','Administrator sign-in reaches management');
echo "\n$checks hosting configuration/authentication checks passed.\n";
