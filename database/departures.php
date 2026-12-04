<?php

require_once __DIR__ . '/booking-dates.php';

function departureQuery(PDO $db, string $sql, array $parameters = []): PDOStatement
{
    $stmt = $db->prepare($sql);
    $stmt->execute($parameters);
    return $stmt;
}

/** A database id (bookings, departures, staff): a positive whole number that fits BIGINT UNSIGNED, or null. */
function departureId(mixed $value): ?string
{
    return is_string($value) && preg_match('/\A[1-9][0-9]{0,19}\z/', $value)
        && (strlen($value) < 20 || strcmp($value, '18446744073709551615') <= 0) ? $value : null;
}

function departureDate(string $value): bool
{
    if (!preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $parts)) {
        return false;
    }
    return (int) $parts[1] >= 1000 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
}

function departureRows(PDO $db, array $filters, bool $staff): array
{
    $columns = $staff ? ', d.commission, d.handler_id, d.operations_note,
                      u.display_name AS handler_name, u.email AS handler_email' : '';
    $handler = $staff ? 'LEFT JOIN users u ON u.user_id = d.handler_id' : '';
    $sql = "SELECT d.departure_id, d.package_id, d.tour_code, d.itinerary, d.start_date, d.end_date,
                   d.departure_city, d.destination_city, d.category, d.carrier, d.price, d.downpayment,
                   d.capacity, d.published, p.package_name, n.nation_name,
                   GREATEST(d.capacity - COALESCE(booked.guests, 0), 0) AS slots $columns
            FROM departures d
            JOIN packages p ON p.package_id = d.package_id
            JOIN nations n ON n.nation_id = p.nation_id
            $handler
            LEFT JOIN (SELECT departure_id, SUM(pax_number) AS guests FROM order_details
                       WHERE departure_id IS NOT NULL AND order_status = 'Confirmed' GROUP BY departure_id) booked
                ON booked.departure_id = d.departure_id
            WHERE 1 = 1";
    $parameters = [];
    if (!$staff || !empty($filters['available'])) {
        $sql .= ' AND d.published = 1 AND d.start_date >= ?';
        $parameters[] = earliestBookingDate();
    }
    if (($filters['q'] ?? '') !== '') {
        $search = $filters['q'];
        $sql .= ' AND (LOCATE(?, d.tour_code) OR LOCATE(?, p.package_name) OR LOCATE(?, d.itinerary))';
        array_push($parameters, $search, $search, $search);
    }
    foreach (['from' => 'd.start_date >=', 'to' => 'd.start_date <=', 'origin' => 'd.departure_city =',
              'nation' => 'n.nation_name =', 'city' => 'd.destination_city =', 'category' => 'd.category =',
              'package' => 'd.package_id =',
              'id' => 'd.departure_id ='] as $name => $condition) {
        if (isset($filters[$name]) && $filters[$name] !== '') {
            $sql .= " AND $condition ?";
            $parameters[] = $filters[$name];
        }
    }
    if (!empty($filters['active_only'])) {
        // Tranche 4: hide packages the Director has deactivated.
        $sql .= ' AND p.is_active = 1';
    }
    if (!empty($filters['available'])) {
        $sql .= ' AND d.capacity > COALESCE(booked.guests, 0)';
    }
    return departureQuery($db, $sql . ' ORDER BY d.start_date, d.tour_code', $parameters)->fetchAll();
}

function lockDeparture(PDO $db, string $id): array|false
{
    return departureQuery($db, 'SELECT *, start_date >= ? AS bookable_date
        FROM departures WHERE departure_id = ? FOR UPDATE', [bookingToday()->format('Y-m-d'), $id])->fetch();
}

function confirmedDepartureGuests(PDO $db, string $id): int
{
    return (int) departureQuery($db, "SELECT COALESCE(SUM(pax_number), 0) FROM order_details
        WHERE departure_id = ? AND order_status = 'Confirmed'", [$id])->fetchColumn();
}
