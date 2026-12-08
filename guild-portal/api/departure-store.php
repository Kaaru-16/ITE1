<?php

function saveDeparture(PDO $db, array $input): void
{
    $id = departureId($input['id'] ?? null);
    $package = departureId($input['package_id'] ?? null);
    $handler = departureId($input['handler_id'] ?? null);
    if (($id === null && ($input['id'] ?? '') !== '') || $package === null
        || ($handler === null && ($input['handler_id'] ?? '') !== '')) {
        throw new InvalidArgumentException('Choose a valid departure, package and handler.');
    }

    $values = ['package_id' => $package];
    foreach (['tour_code' => 40, 'itinerary' => 160, 'departure_city' => 100, 'destination_city' => 100,
              'category' => 80, 'carrier' => 100, 'operations_note' => 240] as $name => $limit) {
        $value = is_string($input[$name] ?? null) ? trim($input[$name]) : '';
        if (mb_strlen($value) > $limit || ($value === '' && !in_array($name, ['category', 'operations_note'], true))) {
            throw new InvalidArgumentException('Complete the required fields and check their length.');
        }
        $values[$name] = $value;
    }
    $start = $input['start_date'] ?? null;
    if (!is_string($start) || !departureDate($start)) {
        throw new InvalidArgumentException('Enter a valid departure date.');
    }
    $values['start_date'] = $start;
    foreach (['price', 'downpayment', 'commission'] as $name) {
        $value = $input[$name] ?? null;
        if (!is_string($value) || !preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $value)) {
            throw new InvalidArgumentException('Enter valid peso amounts with up to two decimal places.');
        }
        $values[$name] = $value;
    }
    if ($values['downpayment'] > $values['price'] || $values['commission'] > $values['price']) {
        throw new InvalidArgumentException('The down payment and commission cannot exceed the per-person price.');
    }
    $capacity = filter_var($input['capacity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
    if ($capacity === false) {
        throw new InvalidArgumentException('Enter a capacity from 1 to 1,000,000 seats.');
    }
    $values += ['capacity' => $capacity, 'handler_id' => $handler, 'published' => isset($input['published']) ? 1 : 0];

    $db->beginTransaction();
    try {
        if ($handler !== null && !departureQuery($db, "SELECT user_id FROM users
            WHERE user_id = ? AND access_status = 'approved' AND role IN ('admin','director','staff') FOR UPDATE", [$handler])->fetchColumn()) {
            throw new InvalidArgumentException('Choose an approved handler.');
        }
        $current = $id === null ? null : lockDeparture($db, $id);
        if ($current === false) {
            throw new InvalidArgumentException('This departure no longer exists.');
        }
        $nation = departureQuery($db, 'SELECT n.nation_name FROM packages p JOIN nations n ON n.nation_id = p.nation_id
            WHERE p.package_id = ?', [$package])->fetchColumn();
        if ($nation === false) {
            throw new InvalidArgumentException('Choose an existing package.');
        }
        // The return date follows the tour length; past dates are kept only on unchanged departures.
        if ($current && $current['start_date'] === $start && (string) $current['package_id'] === (string) $package) {
            $values['end_date'] = $current['end_date'];
        } elseif ($start < bookingToday()->format('Y-m-d')) {
            throw new InvalidArgumentException('Choose a departure date from today onward.');
        } else {
            $values['end_date'] = bookingReturnDate($start, $nation)
                ?? throw new InvalidArgumentException('This package has no tour length set.');
        }
        if ($current !== null) {
            if ($capacity < confirmedDepartureGuests($db, $id)) {
                throw new InvalidArgumentException('Capacity cannot be lower than the number of confirmed guests.');
            }
            foreach (['package_id', 'start_date', 'end_date'] as $name) {
                if ((string) $current[$name] !== $values[$name]
                    && departureQuery($db, 'SELECT 1 FROM order_details WHERE departure_id = ? LIMIT 1', [$id])->fetchColumn()) {
                    throw new InvalidArgumentException('This departure has inquiries. Create a new departure to change its package or dates.');
                }
            }
        }
        $columns = array_keys($values);
        if ($id === null) {
            $placeholders = implode(', ', array_fill(0, count($columns), '?'));
            departureQuery($db, 'INSERT INTO departures (' . implode(', ', $columns) . ") VALUES ($placeholders)", array_values($values));
        } else {
            $assignments = implode(' = ?, ', $columns) . ' = ?';
            departureQuery($db, "UPDATE departures SET $assignments WHERE departure_id = ?", [...array_values($values), $id]);
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        if ($error instanceof PDOException && (int) ($error->errorInfo[1] ?? 0) === 1062) {
            throw new InvalidArgumentException('That tour code is already used by another departure.', 0, $error);
        }
        throw $error;
    }
}
