<?php
declare(strict_types=1);

function installation_schema_requirements(): array
{
return [
    'schema_migrations'=>['version'],
    'users'=>['id','full_name','email','phone','terms_version','password_hash','role','terms_accepted_at','account_status','session_version','last_login_at'],
    'admin_invitations'=>['id','user_id','token_hash','expires_at','used_at','revoked_at','created_by'],
    'admin_security_throttles'=>['user_id','attempts','started_at'],
    'admin_security_events'=>['event_type','actor_user_id','target_user_id','created_at'],
    'password_recovery_requests'=>['user_id','session_version','email_hash','status','handled_by'],
    'password_reset_tokens'=>['request_id','user_id','session_version','email_hash','token_hash','expires_at','used_at','revoked_at','created_by','delivery_status'],
    'password_recovery_attempts'=>['action','email_hash','ip_hash','attempted_at'],
    'password_recovery_events'=>['request_id','user_id','actor_user_id','event_type','created_at'],
    'services'=>['id','slug','base_price','duration_minutes','base_capacity','max_capacity','extra_person_fee'],
    'rooms'=>['id','service_id','code','capacity'],
    'therapists'=>['id','full_name','is_active'],
    'therapist_schedules'=>['therapist_id','starts_at','ends_at','schedule_type'],
    'therapist_service_exclusions'=>['therapist_id','service_id'],
    'appointments'=>['id','user_id','service_id','room_id','health_declaration_id','starts_at','ends_at','cleaning_ends_at','payment_status','request_key','revision','booking_mode','service_name_snapshot','duration_minutes_snapshot','preferred_therapist_id'],
    'health_declarations'=>['id','user_id','declaration_version','responses_json','consented_at'],
    'business_settings'=>['cleaning_gap_minutes','slot_interval_minutes','checkout_hold_minutes','demo_payments_enabled','demo_downpayment_percentage','demo_hold_minutes'],
    'demo_payments'=>['appointment_id','user_id','request_key','transaction_reference','amount_centavos','remaining_centavos','is_demo'],
    'login_attempts'=>['email_hash','ip_hash','attempted_at'],
    'appointment_therapists'=>['appointment_id','therapist_id'],
    'operating_hours'=>['weekday','opens_at','closes_at'],
    'room_blocks'=>['room_id','starts_at','ends_at'],
    'service_staffing_requirements'=>['service_id','therapists_required'],
    'payments'=>['appointment_id','amount','verified_at','attempt_id','allocation_status','environment'],
    'payment_attempts'=>['appointment_id','public_id','status','environment'],
    'appointment_changes'=>['appointment_id','action'],
    'cancellation_records'=>['appointment_id','reason'],
    'refund_requests'=>['appointment_id','status'],
    'payment_reconciliation_cases'=>['appointment_id','status','environment'],
    'payment_webhook_events'=>['provider_event_id','attempt_id','environment'],
];
}

function installation_missing_columns(PDO $pdo, string $database): array
{
    $query=$pdo->prepare('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=?');
    $query->execute([$database]);
    $present=[];
    foreach ($query->fetchAll() as $row) $present[$row['TABLE_NAME']][$row['COLUMN_NAME']]=true;
    $missing=[];
    foreach (installation_schema_requirements() as $table=>$columns) {
        foreach ($columns as $column) if (!isset($present[$table][$column])) $missing[]=$table.'.'.$column;
    }
    return $missing;
}
