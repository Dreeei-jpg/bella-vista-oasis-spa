<?php
declare(strict_types=1);

function recovery_mail_settings(array $config): ?array
{
    if (($config['recovery_mail_enabled'] ?? false) !== true || !function_exists('curl_init')) return null;
    $base = $config['recovery_public_url'] ?? '';
    $from = $config['recovery_mail_from'] ?? '';
    $key = $config['recovery_resend_key'] ?? '';
    // Construct links solely from private configuration, never the incoming Host header.
    if (!is_string($base) || !preg_match('~\Ahttps://([a-z0-9.-]+)(?:/[a-z0-9_-]+)*/?\z~i', $base, $parts)
        || !filter_var($parts[1], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || !str_contains($parts[1], '.')
        || !is_string($from) || !filter_var($from, FILTER_VALIDATE_EMAIL)
        || !is_string($key) || !preg_match('/\Are_[a-zA-Z0-9_-]+\z/', $key)) return null;
    return ['base'=>rtrim($base, '/'), 'from'=>$from, 'key'=>$key];
}

function recovery_mail_payload(string $from, string $recipient, #[SensitiveParameter] string $url, int $minutes): array
{
    return [
        'from'=>'Bella Vista Oasis Spa <'.$from.'>',
        'to'=>[$recipient],
        'subject'=>'Reset your Bella Vista password',
        'text'=>"Open this private link to choose a new password:\n\n".$url."\n\nThis link expires after ".$minutes." minutes and works once. If you did not request it, you can ignore this email.",
    ];
}

/** A successful API response means accepted for delivery, not received in an inbox. */
function recovery_mail_outcome(int $status, #[SensitiveParameter] string|false $body): string
{
    if ($body === false) return 'uncertain';
    if ($status >= 200 && $status < 300) {
        $result = json_decode($body, true);
        return is_string($result['id'] ?? null) && $result['id'] !== '' ? 'accepted' : 'uncertain';
    }
    return $status >= 400 && $status < 500 && !in_array($status, [408,409], true) ? 'failed' : 'uncertain';
}

function send_recovery_email(#[SensitiveParameter] array $settings, #[SensitiveParameter] array $payload, string $idempotencyKey): string
{
    $client = curl_init('https://api.resend.com/emails');
    if ($client === false) return 'failed';
    try {
        curl_setopt_array($client, [
            CURLOPT_POST=>true,
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_SSL_VERIFYPEER=>true,
            CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_CONNECTTIMEOUT_MS=>1500,
            CURLOPT_TIMEOUT_MS=>4000,
            CURLOPT_HTTPHEADER=>[
                'Authorization: Bearer '.$settings['key'],
                'Content-Type: application/json',
                'Idempotency-Key: '.$idempotencyKey,
            ],
            CURLOPT_POSTFIELDS=>json_encode($payload, JSON_THROW_ON_ERROR),
        ]);
        $body = curl_exec($client);
        return recovery_mail_outcome((int)curl_getinfo($client, CURLINFO_RESPONSE_CODE), $body);
    } finally {
        curl_close($client);
    }
}
