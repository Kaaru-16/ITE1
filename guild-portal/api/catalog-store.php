<?php
// Director-only package CRUD, departure deletion, passenger management and KPI queries.
// Every statement is prepared with bound parameters; table and column names are never taken from input.

require_once dirname(__DIR__, 2) . '/database/departures.php';
require_once dirname(__DIR__, 2) . '/database/passengers.php';

function packageRows(PDO $db, array $filters = []): array
{
    $sql = 'SELECT p.package_id, p.package_name, p.package_price, p.description, p.is_active, p.nation_id, n.nation_name,
                   (SELECT COUNT(*) FROM departures d WHERE d.package_id = p.package_id) AS departures,
                   (SELECT COUNT(*) FROM departures d WHERE d.package_id = p.package_id AND d.published = 1 AND d.start_date >= ?) AS upcoming,
                   (SELECT COUNT(*) FROM order_details o WHERE o.package_id = p.package_id) AS bookings,
                   (SELECT COALESCE(SUM(d.capacity), 0) FROM departures d WHERE d.package_id = p.package_id AND d.start_date >= ?) AS seats
            FROM packages p JOIN nations n ON n.nation_id = p.nation_id WHERE 1 = 1';
    $today = bookingToday()->format('Y-m-d');
    $params = [$today, $today];
    if (($filters['q'] ?? '') !== '') {
        $sql .= ' AND (LOCATE(?, p.package_name) OR LOCATE(?, p.description))';
        array_push($params, $filters['q'], $filters['q']);
    }
    if (($filters['nation'] ?? '') !== '') {
        $sql .= ' AND n.nation_name = ?';
        $params[] = $filters['nation'];
    }
    if (in_array($filters['status'] ?? '', ['active', 'inactive'], true)) {
        $sql .= ' AND p.is_active = ?';
        $params[] = $filters['status'] === 'active' ? 1 : 0;
    }
    return departureQuery($db, $sql . ' ORDER BY n.nation_name, p.package_name', $params)->fetchAll();
}

function savePackage(PDO $db, array $input): string
{
    $id = departureId($input['id'] ?? null);
    if ($id === null && ($input['id'] ?? '') !== '') {
        throw new InvalidArgumentException('Choose a valid package.');
    }
    $name = is_string($input['package_name'] ?? null) ? trim($input['package_name']) : '';
    $description = is_string($input['description'] ?? null) ? trim($input['description']) : '';
    $price = is_string($input['package_price'] ?? null) ? trim($input['package_price']) : '';
    $nation = departureId($input['nation_id'] ?? null);
    if ($name === '' || mb_strlen($name) > 80 || preg_match('/[\p{Cc}<>]/u', $name)) {
        throw new InvalidArgumentException('Enter a package name of up to 80 characters.');
    }
    if (mb_strlen($description) > 500) {
        throw new InvalidArgumentException('Keep the description under 500 characters.');
    }
    if (!preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $price) || (float) $price <= 0) {
        throw new InvalidArgumentException('Enter a base price greater than zero with up to two decimal places.');
    }
    if ($nation === null || !departureQuery($db, 'SELECT 1 FROM nations WHERE nation_id = ?', [$nation])->fetchColumn()) {
        throw new InvalidArgumentException('Choose a nation.');
    }
    $active = isset($input['is_active']) ? 1 : 0;
    try {
        if ($id === null) {
            departureQuery($db, 'INSERT INTO packages (package_name, package_price, nation_id, description, is_active) VALUES (?, ?, ?, ?, ?)',
                [$name, $price, $nation, $description, $active]);
            return 'Package created.';
        }
        if (!departureQuery($db, 'SELECT 1 FROM packages WHERE package_id = ?', [$id])->fetchColumn()) {
            throw new InvalidArgumentException('This package no longer exists.');
        }
        departureQuery($db, 'UPDATE packages SET package_name = ?, package_price = ?, nation_id = ?, description = ?, is_active = ?
            WHERE package_id = ?', [$name, $price, $nation, $description, $active, $id]);
        return 'Package updated.';
    } catch (PDOException $error) {
        if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
            throw new InvalidArgumentException('Another package already uses that name.', 0, $error);
        }
        throw $error;
    }
}

function deletePackage(PDO $db, mixed $value): string
{
    $id = departureId($value);
    if ($id === null) throw new InvalidArgumentException('Choose a valid package.');
    $db->beginTransaction();
    try {
        $row = departureQuery($db, 'SELECT package_name FROM packages WHERE package_id = ? FOR UPDATE', [$id])->fetch();
        if (!$row) throw new InvalidArgumentException('This package no longer exists.');
        if (departureQuery($db, 'SELECT 1 FROM order_details WHERE package_id = ? LIMIT 1', [$id])->fetchColumn()) {
            throw new InvalidArgumentException('This package has bookings, so it cannot be deleted. Deactivate it instead to hide it from customers.');
        }
        departureQuery($db, 'DELETE FROM departures WHERE package_id = ?', [$id]);
        departureQuery($db, 'DELETE FROM packages WHERE package_id = ?', [$id]);
        $db->commit();
        return 'Package "' . $row['package_name'] . '" and its unbooked departures were deleted.';
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

function deleteDeparture(PDO $db, mixed $value): string
{
    $id = departureId($value);
    if ($id === null) throw new InvalidArgumentException('Choose a valid departure.');
    $db->beginTransaction();
    try {
        $row = lockDeparture($db, $id);
        if (!$row) throw new InvalidArgumentException('This departure no longer exists.');
        if (departureQuery($db, 'SELECT 1 FROM order_details WHERE departure_id = ? LIMIT 1', [$id])->fetchColumn()) {
            throw new InvalidArgumentException('This departure has bookings, so it cannot be deleted. Unpublish it instead.');
        }
        departureQuery($db, 'DELETE FROM departures WHERE departure_id = ?', [$id]);
        $db->commit();
        return 'Departure ' . $row['tour_code'] . ' deleted.';
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

/** A Director passenger reference such as "123-2" (booking 123, passenger 2 of it) as [order id, passenger id], or null. */
function passengerRef(mixed $value): ?array
{
    return is_string($value) && preg_match('/\A([1-9][0-9]{0,19})-([1-9][0-9]{0,8})\z/', $value, $parts)
        && departureId($parts[1]) !== null ? [$parts[1], $parts[2]] : null;
}

// shortcut: the search runs in PHP over every booking that has passengers. Fine for thousands of bookings;
// move the filter into SQL with JSON_TABLE if this page slows down.
function passengerRows(PDO $db, array $filters): array
{
    $sql = 'SELECT o.order_id, o.passengers, o.invoice_no, o.travel_date, o.order_status, o.pax_number,
                   c.customer_name, c.customer_email, p.package_name, d.tour_code
            FROM order_details o
            JOIN customer_data c ON c.customer_id = o.customer_id
            JOIN packages p ON p.package_id = o.package_id
            LEFT JOIN departures d ON d.departure_id = o.departure_id
            WHERE o.passengers IS NOT NULL';
    $params = [];
    if (($filters['booking'] ?? '') !== '') {
        $sql .= ' AND o.order_id = ?';
        $params[] = $filters['booking'];
    }
    if (($filters['upcoming'] ?? false)) {
        $sql .= ' AND o.travel_date >= ?';
        $params[] = bookingToday()->format('Y-m-d');
    }
    $q = $filters['q'] ?? '';
    $rows = [];
    foreach (departureQuery($db, $sql . ' ORDER BY o.travel_date, o.order_id', $params) as $booking) {
        foreach (orderPassengers($booking['passengers']) as $passenger) {
            $row = ['passenger_id' => "{$booking['order_id']}-{$passenger['id']}"] + $passenger + $booking;
            $searched = [$row['full_name'], $row['invoice_no'], $row['customer_name'], $row['document_no'], $row['tour_code'] ?? ''];
            if ($q !== '' && !array_filter($searched, static fn($text): bool => mb_stripos((string) $text, $q) !== false)) continue;
            $rows[] = $row;
            if (count($rows) === 500) return $rows;
        }
    }
    return $rows;
}

/** Replaces ($values) or removes (null) one passenger, with the booking row locked against parallel edits. */
function changePassenger(PDO $db, mixed $ref, ?array $values): string
{
    [$orderId, $id] = passengerRef($ref) ?? [null, null];
    $db->beginTransaction();
    try {
        $list = $orderId === null ? [] : lockedPassengers($db, $orderId) ?? [];
        $current = current(array_filter($list, static fn(array $passenger): bool => (string) $passenger['id'] === $id));
        if (!$current) throw new InvalidArgumentException('This passenger record no longer exists.');
        storePassengers($db, $orderId, $values === null
            ? array_filter($list, static fn(array $passenger): bool => (string) $passenger['id'] !== $id)
            : putPassenger($list, $values, $id));
        $db->commit();
        return 'Passenger ' . ($values ?? $current)['full_name'] . ($values === null ? ' removed.' : ' updated.');
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

function directorUpdatePassenger(PDO $db, array $input): string
{
    [$values, $errors] = passengerInput($input);
    if ($errors) throw new InvalidArgumentException(implode(' ', $errors));
    return changePassenger($db, $input['passenger_id'] ?? null, $values);
}

function directorDeletePassenger(PDO $db, mixed $value): string
{
    return changePassenger($db, $value, null);
}

/** Live Director KPIs computed in one round trip. */
function directorKpis(PDO $db): array
{
    $row = departureQuery($db, "SELECT
            (SELECT COUNT(*) FROM order_details) AS total_bookings,
            (SELECT COUNT(*) FROM order_details WHERE order_status = 'Pending') AS pending,
            (SELECT COUNT(*) FROM order_details WHERE order_status = 'In review') AS in_review,
            (SELECT COUNT(*) FROM order_details WHERE order_status = 'Confirmed') AS confirmed,
            (SELECT COUNT(*) FROM packages WHERE is_active = 1) AS active_packages,
            (SELECT COUNT(*) FROM departures WHERE published = 1 AND start_date >= ?) AS open_departures,
            (SELECT COALESCE(SUM(amount), 0) FROM order_payments) AS revenue_collected,
            (SELECT COALESCE(SUM(COALESCE(o.payment_total, COALESCE(o.departure_rate, p.package_price) * o.pax_number)), 0)
               FROM order_details o JOIN packages p ON p.package_id = o.package_id
              WHERE o.order_status = 'Confirmed') AS revenue_booked,
            (SELECT COALESCE(SUM(JSON_LENGTH(passengers)), 0) FROM order_details) AS passengers", [bookingToday()->format('Y-m-d')])->fetch();
    return array_map(static fn($v) => is_numeric($v) && !str_contains((string) $v, '.') ? (int) $v : (string) $v, $row);
}
