<?php
// Copy to local.php only when overriding the default XAMPP settings.
return [
    'db_host' => '127.0.0.1',
    'db_port' => '3306',
    'db_name' => 'bella_vista_spa',
    'db_user' => 'root',
    'db_password' => '',
    'development_mode' => false, // Set true only for an explicitly local development/demo installation.
    'admin_invitation_minutes' => 60, // Allowed range: 5–1440 minutes.
    'auth_timing_log' => false,
    'recovery_mail_enabled' => false,
    'recovery_public_url' => '', // Trusted HTTPS application base URL, including /public if applicable.
    'recovery_mail_from' => '', // Address at your Resend-verified sending domain.
    'recovery_resend_key' => getenv('BELLA_VISTA_RESEND_KEY') ?: '',
];
