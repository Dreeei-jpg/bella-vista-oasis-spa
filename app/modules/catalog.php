<?php
declare(strict_types=1);
require_once __DIR__.'/money.php';

function services(): array
{
    return db()->query('SELECT * FROM services WHERE is_active = 1 ORDER BY sort_order, id')->fetchAll();
}
function remember_booking_service(mixed $id): void
{
    if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,9}$/D', $id)) return;
    $query=db()->prepare('SELECT id FROM services WHERE id=? AND is_active=1');
    $query->execute([$id]);
    if ($valid=$query->fetchColumn()) $_SESSION['booking_service_id']=(int)$valid;
}
function service_rooms(int $serviceId): array
{
    $query = db()->prepare('SELECT id, service_id, code, capacity FROM rooms WHERE service_id = ? AND is_active = 1 ORDER BY code');
    $query->execute([$serviceId]);
    return $query->fetchAll();
}
function service_total(array $service, int $guests): int|string
{
    if ($guests < 1 || $guests > (int)$service['max_capacity']) throw new InvalidArgumentException('Guest count exceeds this service’s capacity.');
    $centavos = decimal_centavos($service['base_price'])
        + max(0, $guests - (int)$service['base_capacity']) * decimal_centavos($service['extra_person_fee']);
    // Retain whole-peso results for existing callers while preserving fractional prices.
    return $centavos % 100 === 0 ? intdiv($centavos, 100) : decimal_amount($centavos);
}
function settings(): array
{
    static $settings = null;
    if ($settings === null) $settings = db()->query('SELECT * FROM business_settings WHERE id = 1')->fetch();
    return $settings;
}
