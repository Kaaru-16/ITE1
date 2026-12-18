<?php

require_once dirname(__DIR__, 2) . '/shared/passwords.php';
require_once dirname(__DIR__, 2) . '/database/departures.php';
require_once __DIR__ . '/payment-store.php';
require_once dirname(__DIR__, 2) . '/shared/booking-notices.php';
require_once __DIR__ . '/catalog-store.php';

function liveQuery(PDO $db, string $sql, array $params = []): PDOStatement
{
    $query = $db->prepare($sql);
    $query->execute($params);
    return $query;
}

function liveUser(array $record, bool $ownAccount = false): array
{
    return publicUser([
        'id' => (int) $record['user_id'],
        'name' => $record['display_name'],
        'email' => $record['email'],
        'role' => $record['role'] === 'director' ? 'admin' : $record['role'],
        'role_label' => $record['role'] === 'director' ? 'Director' : null,
        'status' => $record['access_status'],
        'booking_access' => $record['booking_access'],
        'profile_photo' => $record['profile_photo'] ?? null,
    ], $ownAccount);
}

function liveBookingScope(array $actor): array
{
    return match (true) {
        $actor['role'] === 'admin', in_array($actor['booking_access'], ['view_all', 'review_all'], true) => ['1 = 1', []],
        in_array($actor['booking_access'], ['view', 'review'], true) => ['o.assigned_user_id = ?', [$actor['id']]],
        default => ['1 = 0', []],
    };
}

function liveBookings(PDO $db, array $actor): array
{
    [$scope, $params] = liveBookingScope($actor);
    $isAdmin = $actor['role'] === 'admin';
    $paymentColumns = $isAdmin ? ', o.payment_due_date, o.payment_preference,
        o.preferred_payment_method, COALESCE(pay.paid, 0.00) AS amount_paid' : '';
    $paymentJoin = $isAdmin ? ' LEFT JOIN (SELECT order_id, SUM(amount) AS paid FROM order_payments GROUP BY order_id) pay
                                 ON pay.order_id = o.order_id' : '';
    $sql = 'SELECT o.order_id, o.travel_date, o.pax_number, o.order_status, o.order_req, o.payment_total,
                   o.assigned_user_id, o.invoice_no, c.customer_name, c.customer_email, c.customer_cell,
                   p.package_name, COALESCE(o.departure_rate, p.package_price) AS package_price,
                   o.departure_downpayment, d.tour_code, d.end_date, n.nation_name, u.display_name AS assignee' . $paymentColumns . '
            FROM order_details AS o
            JOIN customer_data AS c ON c.customer_id = o.customer_id
            JOIN packages AS p ON p.package_id = o.package_id
            JOIN nations AS n ON n.nation_id = p.nation_id
            LEFT JOIN users AS u ON u.user_id = o.assigned_user_id
            LEFT JOIN departures AS d ON d.departure_id = o.departure_id' . $paymentJoin . '
            WHERE ' . $scope;
    $bookings = [];
    $today = bookingToday()->format('Y-m-d');
    foreach (liveQuery($db, $sql . ' ORDER BY o.order_id DESC', $params) as $row) {
        $bookings[] = [
            'reference' => (string) $row['order_id'],
            'invoice_no' => $row['invoice_no'],
            'traveler' => $row['customer_name'],
            'email' => $row['customer_email'],
            'phone' => $row['customer_cell'] ?: 'Not provided',
            'nation' => $row['nation_name'],
            'package' => $row['package_name'],
            'travel_date' => $row['travel_date'],
            'return_date' => $row['end_date'] ?? bookingReturnDate($row['travel_date'], $row['nation_name']),
            'guests' => (int) $row['pax_number'],
            'rate' => (float) $row['package_price'],
            // The invoice total with add-ons; older bookings without one use rate x travelers.
            'total' => (float) ($row['payment_total'] ?? $row['package_price'] * $row['pax_number']),
            'departure_code' => $row['tour_code'],
            'downpayment' => $row['tour_code'] === null ? null : (float) $row['departure_downpayment'],
            'requests' => $row['order_req'],
            'status' => $row['order_status'],
            'assigned_to' => $row['assignee'] ?? 'Unassigned',
            'assigned_user_id' => $row['assigned_user_id'] === null ? null : (int) $row['assigned_user_id'],
            ...($isAdmin ? ['payment' => paymentTotals($row['payment_total'], $row['package_price'],
                (int) $row['pax_number'], paymentCents($row['amount_paid']), $row['payment_due_date'], $today)
                + paymentPreferenceFields($row)] : []),
        ];
    }
    return $bookings;
}

// The booking's invoice allows this departure price: its tour rate per traveler, or for older bookings the total.
function invoiceMatchesPrice(array $booking, string $price): bool
{
    if ($booking['departure_rate'] !== null) return paymentCents($booking['departure_rate']) === paymentCents($price);
    return $booking['payment_total'] === null || paymentCents($booking['payment_total']) === paymentCents($price) * (int) $booking['pax_number'];
}

function bookingDepartureChoices(PDO $db, array $actor, array $input): never
{
    [$scope, $params] = liveBookingScope($actor);
    $booking = liveQuery($db, 'SELECT o.departure_id, o.package_id, o.travel_date, o.pax_number, o.payment_total, o.departure_rate
        FROM order_details o WHERE o.order_id = ? AND ' . $scope,
        [departureId(field($input, 'reference')), ...$params])->fetch();
    if (!$booking) reply(['error' => 'Booking unavailable.'], 404);

    $date = $booking['travel_date'];
    if ($booking['departure_id'] === null && (!departureDate($date) || $date < bookingToday()->format('Y-m-d'))) {
        reply(['linked' => false, 'departures' => [], 'expired' => true]);
    }
    $filters = $booking['departure_id'] === null
        ? ['from' => $date, 'to' => $date, 'package' => $booking['package_id']]
        : ['id' => $booking['departure_id']];
    $choices = [];
    $otherPrice = 0; // departures left out because the invoice has another price
    foreach (departureRows($db, $filters, true) as $row) {
        if ($booking['departure_id'] === null && !$row['published']) continue;
        if ($booking['departure_id'] === null && !invoiceMatchesPrice($booking, $row['price'])) {
            $otherPrice++;
            continue;
        }
        $choices[] = [
            'id' => (string) $row['departure_id'],
            'code' => $row['tour_code'],
            'capacity' => (int) $row['capacity'],
            'slots' => (int) $row['slots'],
        ];
    }
    $template = $booking['departure_id'] === null && $actor['role'] === 'admin' ? departureTemplate($db, (string) $booking['package_id']) : false;
    reply(['linked' => $booking['departure_id'] !== null, 'departures' => $choices, 'other_price' => $otherPrice,
        'package_id' => (string) $booking['package_id'],
        'template' => $template ? ['code' => $template['tour_code'], 'capacity' => (int) $template['capacity']] : null]);
}

// The package's latest departure; a new date copies its details.
function departureTemplate(PDO $db, string $packageId): array|false
{
    return liveQuery($db, 'SELECT d.*, n.nation_name FROM departures d JOIN packages p ON p.package_id = d.package_id
        JOIN nations n ON n.nation_id = p.nation_id WHERE d.package_id = ? ORDER BY d.start_date DESC, d.departure_id DESC LIMIT 1',
        [$packageId])->fetch();
}

// Director's one-click confirm: a published departure on the booking's date, copied from the template,
// priced at the booking's tour rate. Runs inside the caller's transaction; returns the new id.
function createBookingDeparture(PDO $db, array $booking, string $orderId): string
{
    $template = departureTemplate($db, (string) $booking['package_id']);
    $end = $template ? bookingReturnDate($booking['travel_date'], $template['nation_name']) : null;
    if (!$template || $end === null) {
        $db->rollBack();
        reply(['error' => 'Add a departure for this package first; the next ones copy its details.'], 422);
    }
    $rate = $booking['departure_rate']
        ?? liveQuery($db, 'SELECT package_price FROM packages WHERE package_id = ?', [$booking['package_id']])->fetchColumn();
    $share = static fn(string $amount): string => (float) $template['price'] > 0
        ? number_format(min((float) $rate, (float) $rate * (float) $amount / (float) $template['price']), 2, '.', '') : '0.00';
    // Same code style as the template (MON-20261225); a letter is added if that code is taken.
    $code = strtok($template['tour_code'], '-') . '-' . str_replace('-', '', $booking['travel_date']);
    foreach (['', ...range('B', 'Z')] as $suffix) {
        if (!liveQuery($db, 'SELECT 1 FROM departures WHERE tour_code = ?', [$code . $suffix])->fetchColumn()) break;
    }
    liveQuery($db, 'INSERT INTO departures (package_id, tour_code, itinerary, departure_city, destination_city, category, carrier,
            operations_note, start_date, end_date, price, downpayment, commission, capacity, handler_id, published)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)', [$template['package_id'], $code . $suffix, $template['itinerary'],
        $template['departure_city'], $template['destination_city'], $template['category'], $template['carrier'],
        "Added when confirming booking $orderId.", $booking['travel_date'], $end, $rate, $share($template['downpayment']),
        $share($template['commission']), max((int) $template['capacity'], (int) $booking['pax_number']), $template['handler_id']]);
    return (string) $db->lastInsertId();
}

function saveLiveStaff(PDO $db, array $input, bool $signup): never
{
    $id = $signup ? 0 : (int) ($input['user_id'] ?? 0);
    $status = $signup ? 'pending' : field($input, 'status');
    if (!in_array($status, ['pending', 'approved', 'rejected', 'disabled'], true)) {
        reply(['error' => 'Choose a valid access status.'], 422);
    }
    $name = field($input, 'name');
    $email = strtolower(field($input, 'email'));
    $password = is_string($input['password'] ?? null) ? $input['password'] : '';
    if ($error = staffError($input, $id === 0)) {
        reply(['success' => false, 'message' => $error], 422);
    }
    if (in_array($password, ['admin123', 'staff123'], true)) {
        reply(['success' => false, 'message' => 'Choose a password other than a sample portal password.'], 422);
    }
    $current = $id ? liveQuery($db, "SELECT booking_access FROM users WHERE user_id = ? AND role = 'staff' AND access_status <> 'deleted'", [$id])->fetchColumn() : null;
    if ($id && $current === false) {
        reply(['error' => 'Staff account not found.'], 404);
    }
    $access = !$signup && array_key_exists('booking_access', $input)
        ? field($input, 'booking_access') : ($current ?? 'review');
    if (!in_array($access, ['none', 'view', 'review', 'view_all', 'review_all'], true)) {
        reply(['error' => 'Choose valid booking permissions.'], 422);
    }
    try {
        if ($id) {
            $sql = 'UPDATE users SET display_name = ?, email = ?, access_status = ?, booking_access = ?';
            $params = [$name, $email, $status, $access];
            if ($password !== '') {
                $sql .= ', password_hash = ?';
                $params[] = hashPassword($password);
            }
            $params[] = $id;
            liveQuery($db, $sql . " WHERE user_id = ? AND role = 'staff'", $params);
        } else {
            liveQuery($db, "INSERT INTO users (display_name, email, password_hash, role, access_status, booking_access)
                            VALUES (?, ?, ?, 'staff', ?, ?)",
                [$name, $email, hashPassword($password), $status, $access]);
        }
    } catch (PDOException $error) {
        if ($error->getCode() === '23000') {
            reply(['success' => false, 'message' => 'An account already uses that email.'], 422);
        }
        throw $error;
    }
    reply(['success' => true, 'message' => $signup
        ? 'Access requested. An admin must approve your account before you can sign in.'
        : 'Staff account saved.']);
}

// Removes a deleted staff account for good. Their bookings become unassigned;
// departures and payments clear the name through their foreign keys.
function purgeStaff(PDO $db, int $id): never
{
    $db->beginTransaction();
    try {
        if (!liveQuery($db, "SELECT 1 FROM users WHERE user_id = ? AND role = 'staff' AND access_status = 'deleted' FOR UPDATE", [$id])->fetchColumn()) {
            $db->rollBack();
            reply(['error' => 'This account changed. Reload the page and try again.'], 409);
        }
        $unassigned = liveQuery($db, 'UPDATE order_details SET assigned_user_id = NULL WHERE assigned_user_id = ?', [$id])->rowCount();
        liveQuery($db, 'DELETE FROM users WHERE user_id = ?', [$id]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
    reply(['success' => true, 'unassigned' => $unassigned]);
}

function eligibleAssignee(PDO $db, string $id): bool
{
    return (bool) liveQuery($db, "SELECT user_id FROM users WHERE user_id = ? AND role = 'staff'
        AND access_status = 'approved' AND booking_access IN ('view', 'review', 'view_all', 'review_all') FOR UPDATE",
        [$id])->fetchColumn();
}

function updateLiveBooking(PDO $db, array $actor, array $input): never
{
    $isAdmin = $actor['role'] === 'admin';
    if (!$isAdmin && !in_array($actor['booking_access'], ['review', 'review_all'], true)) {
        reply(['error' => 'Your account cannot update booking statuses.'], 403);
    }
    $status = field($input, 'status');
    if (!in_array($status, ['Pending', 'In review', 'Confirmed'], true)) {
        reply(['error' => 'Choose a valid booking status.'], 422);
    }
    $reference = departureId(field($input, 'reference'));
    if ($reference === null) {
        reply(['error' => 'Booking unavailable.'], 404);
    }
    $assignee = field($input, 'assigned_to');
    $db->beginTransaction();
    try {
        $booking = liveQuery($db, 'SELECT assigned_user_id, departure_id, package_id, travel_date,
                                          pax_number, order_status, payment_total, departure_rate
                                     FROM order_details WHERE order_id = ? FOR UPDATE',
            [$reference])->fetch();
        if (!$booking) {
            $db->rollBack();
            reply(['error' => 'Booking unavailable.'], 404);
        }
        if (!$isAdmin) {
            // Recheck the scope while locked in case the Director changed permissions mid-request.
            $access = liveQuery($db, "SELECT booking_access FROM users WHERE user_id = ? AND role = 'staff'
                        AND access_status = 'approved' FOR UPDATE", [$actor['id']])->fetchColumn();
            if (!in_array($access, ['review', 'review_all'], true)) {
                $db->rollBack();
                reply(['error' => 'Your account cannot update booking statuses.'], 403);
            }
            if ($access === 'review' && (int) $booking['assigned_user_id'] !== $actor['id']) {
                $db->rollBack();
                reply(['error' => 'Booking unavailable.'], 404);
            }
        }
        $assignedId = $booking['assigned_user_id'];
        if ($isAdmin) {
            if ($assignee === 'Unassigned') {
                $assignedId = null;
            } elseif (departureId($assignee) === null
                || ($assignee !== (string) $assignedId && !eligibleAssignee($db, $assignee))) {
                $db->rollBack();
                reply(['error' => 'Choose an approved staff member with booking access.'], 422);
            } else {
                $assignedId = $assignee;
            }
        }
        $newDeparture = null;
        if ($status === 'Confirmed' && $booking['order_status'] !== 'Confirmed') {
            $departureId = $booking['departure_id'] ?? ($isAdmin && field($input, 'departure_id') === 'new'
                ? createBookingDeparture($db, $booking, $reference) : departureId(field($input, 'departure_id')));
            if ($departureId === null) {
                $db->rollBack();
                reply(['error' => 'Choose a scheduled departure before confirming this booking.'], 422);
            }
            // Lock this departure's bookings while confirming or releasing.
            $departure = lockDeparture($db, (string) $departureId);
            if (!$departure || !$departure['bookable_date'] || ($booking['departure_id'] === null
                && (!$departure['published'] || $departure['start_date'] !== $booking['travel_date']
                    || (string) $departure['package_id'] !== (string) $booking['package_id']))) {
                $db->rollBack();
                reply(['error' => 'Choose an available departure for this package and travel date.'], 409);
            }
            if (confirmedDepartureGuests($db, (string) $departureId) + (int) $booking['pax_number'] > (int) $departure['capacity']) {
                $db->rollBack();
                reply(['error' => 'This departure no longer has enough seats to confirm this group.'], 409);
            }
            if ($booking['departure_id'] === null) {
                if (!invoiceMatchesPrice($booking, $departure['price'])) {
                    $db->rollBack();
                    reply(['error' => 'Choose a departure whose price matches the booking invoice.'], 409);
                }
                $newDeparture = $departure;
            }
        } elseif ($booking['departure_id'] !== null && $status !== 'Confirmed' && $booking['order_status'] === 'Confirmed') {
            lockDeparture($db, (string) $booking['departure_id']);
        }
        if ($newDeparture) {
            liveQuery($db, 'UPDATE order_details SET departure_id = ?, departure_rate = ?, departure_downpayment = ? WHERE order_id = ?',
                [$newDeparture['departure_id'], $newDeparture['price'], $newDeparture['downpayment'], $reference]);
        }
        liveQuery($db, 'UPDATE order_details SET order_status = ?, assigned_user_id = ? WHERE order_id = ?',
            [$status, $assignedId, $reference]);
        $db->commit();
        if ($status === 'Confirmed' && $booking['order_status'] !== 'Confirmed') {
            sendBookingNotice($db, $reference, 'confirmed');
        }
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
    reply(['success' => true, 'bookings' => liveBookings($db, $actor)]);
}

function liveSessionUser(PDO $db): ?array
{
    if (isset($_SESSION['live_user_id'])) {
        $user = liveQuery($db, "SELECT * FROM users
                               WHERE user_id = ? AND access_status = 'approved'
                                 AND role IN ('admin', 'director', 'staff')", [$_SESSION['live_user_id']])->fetch();
        if ($user && ($_SESSION['live_credential'] ?? '') === hash('sha256', $user['password_hash'])) {
            return $user;
        }
        unset($_SESSION['live_user_id'], $_SESSION['live_credential']);
    }
    return null;
}

function handleLivePortal(PDO $db, string $action, array $input): never
{
    $user = liveSessionUser($db);
    $actor = $user ? liveUser($user, true) : null;
    $isAdmin = ($actor['role'] ?? null) === 'admin';
    if (in_array($action, ['save_staff', 'approve_staff'], true) && !$isAdmin) {
        reply(['error' => 'Admin access required.'], 403);
    }
    if (in_array($action, ['dashboard_data', 'update_booking', 'update_profile', 'change_password',
        'booking_departures', 'booking_payments', 'record_payment', 'set_payment_due_date'], true) && !$actor) {
        reply(['error' => 'Sign in to access the workspace.'], 401);
    }

    switch ($action) {
        case 'session':
            reply($actor ? ['authenticated' => true, 'user' => $actor] : ['authenticated' => false]);

        case 'login':
            $user = liveQuery($db, "SELECT * FROM users WHERE email = ? AND role IN ('admin', 'director', 'staff')",
                [strtolower(field($input, 'email'))])->fetch();
            $password = is_string($input['password'] ?? null) ? $input['password'] : '';
            if (!checkPassword($password, $user['password_hash'] ?? null) || in_array($password, ['admin123', 'staff123'], true)) {
                reply(['success' => false, 'message' => 'Invalid work email or password.'], 401);
            }
            if ($user['access_status'] !== 'approved') {
                reply(['success' => false, 'message' => 'Your staff account does not currently have portal access.'], 403);
            }
            session_regenerate_id(true);
            $_SESSION['live_user_id'] = $user['user_id'];
            $_SESSION['live_credential'] = hash('sha256', $user['password_hash']);
            reply(['success' => true, 'user' => liveUser($user, true)]);

        case 'update_profile':
            $changes = profileChanges($input);
            $sql = 'UPDATE users SET display_name = ?';
            $params = [$changes['name']];
            if (array_key_exists('profile_photo', $changes)) {
                $sql .= ', profile_photo = ?';
                $params[] = $changes['profile_photo'];
            }
            $params[] = $actor['id'];
            liveQuery($db, $sql . " WHERE user_id = ? AND access_status = 'approved'", $params);
            reply(['success' => true, 'user' => array_replace($actor, $changes)]);

        case 'change_password':
            $hash = changedPasswordHash($input, $user['password_hash']);
            $updated = liveQuery($db, "UPDATE users SET password_hash = ?
                                       WHERE user_id = ? AND password_hash = ? AND access_status = 'approved'",
                [$hash, $actor['id'], $user['password_hash']]);
            if (!$updated->rowCount()) {
                reply(['error' => 'Your account changed. Sign in again and retry.'], 409);
            }
            session_regenerate_id(true);
            $_SESSION['live_credential'] = hash('sha256', $hash);
            reply(['success' => true]);

        case 'signup':
        case 'save_staff':
            saveLiveStaff($db, $input, $action === 'signup');

        case 'logout':
            $_SESSION = [];
            session_destroy();
            reply(['success' => true]);

        case 'dashboard_data':
            $users = $isAdmin ? liveQuery($db, "SELECT user_id, display_name, email, role, access_status, booking_access FROM users
                                               WHERE role = 'staff' ORDER BY display_name, user_id")->fetchAll() : [];
            reply(['user' => $actor, 'bookings' => liveBookings($db, $actor), 'users' => array_map('liveUser', $users),
                   'kpis' => $isAdmin ? directorKpis($db) : null]);

        case 'update_booking':
            updateLiveBooking($db, $actor, $input);

        case 'booking_departures':
            bookingDepartureChoices($db, $actor, $input);

        case 'booking_payments':
        case 'record_payment':
        case 'set_payment_due_date':
            handleBookingPayments($db, $actor, $action, $input);

        case 'approve_staff':
            $id = (int) ($input['user_id'] ?? 0);
            $decision = field($input, 'decision');
            // Statuses each decision may start from. Deleting keeps the row, so a deleted account can be restored.
            $from = [
                'approved' => ['pending', 'rejected', 'disabled'],
                'rejected' => ['pending'],
                'disabled' => ['approved', 'deleted'],
                'deleted' => ['rejected', 'disabled'],
                'purge' => ['deleted'],
            ][$decision] ?? null;
            if (!$from) {
                reply(['error' => 'Choose a valid access decision.'], 422);
            }
            $current = liveQuery($db, "SELECT access_status FROM users WHERE user_id = ? AND role = 'staff'", [$id])->fetchColumn();
            if ($current === false) {
                reply(['error' => 'Staff account not found.'], 404);
            }
            if (!in_array($current, $from, true)) {
                reply(['error' => 'This account changed. Reload the page and try again.'], 409);
            }
            if ($decision === 'purge') {
                purgeStaff($db, $id);
            }
            liveQuery($db, "UPDATE users SET access_status = ? WHERE user_id = ? AND access_status = ?", [$decision, $id, $current]);
            reply(['success' => true]);

        default:
            reply(['error' => 'Unknown action.'], 404);
    }
}