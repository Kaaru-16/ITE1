<?php

require_once dirname(__DIR__, 2) . '/shared/payment-methods.php';
require_once dirname(__DIR__, 2) . '/database/invoices.php';

// The traveler's payment choice: label for display, code to preselect "Payment method" (js/booking-payments.js).
function paymentPreferenceFields(array $booking): array
{
    $code = $booking['preferred_payment_method'] ?? '';
    return [
        'preference' => $booking['payment_preference'],
        'preferred_method' => PAYMENT_METHODS[$code] ?? null,
        'preferred_method_code' => isset(PAYMENT_METHODS[$code]) ? $code : null,
    ];
}

function loadPaymentBooking(PDO $db, array $actor, string $reference, bool $write): array
{
    [$scope, $params] = liveBookingScope($actor);
    $booking = liveQuery($db, 'SELECT o.payment_due_date, o.payment_total, o.payment_preference, o.preferred_payment_method,
                        COALESCE(o.departure_rate, p.package_price) AS rate, o.pax_number
                 FROM order_details AS o JOIN packages AS p ON p.package_id = o.package_id
                 WHERE o.order_id = ? AND ' . $scope . ($write ? ' FOR UPDATE' : ''),
        [$reference, ...$params])->fetch();
    if (!$booking) {
        if ($write) $db->rollBack();
        reply(['error' => 'Booking unavailable.'], 404);
    }
    return $booking;
}

function paymentSummary(PDO $db, array $booking, string $reference): array
{
    $entries = liveQuery($db, 'SELECT amount, received_on, method, receipt_reference
        FROM order_payments WHERE order_id = ? ORDER BY received_on DESC, payment_id DESC', [$reference])->fetchAll();
    $paid = 0;
    foreach ($entries as &$entry) {
        $paid += paymentCents($entry['amount']);
        $entry['method'] = PAYMENT_METHODS[$entry['method']] ?? PAYMENT_METHODS['other'];
    }
    unset($entry);
    return paymentTotals($booking['payment_total'], $booking['rate'], (int) $booking['pax_number'],
        $paid, $booking['payment_due_date'], bookingToday()->format('Y-m-d'))
        + ['entries' => $entries] + paymentPreferenceFields($booking);
}

function handleBookingPayments(PDO $db, array $actor, string $action, array $input): never
{
    $reference = departureId(field($input, 'reference'));
    if ($reference === null) {
        reply(['error' => 'Booking unavailable.'], 404);
    }
    $canEdit = $actor['role'] === 'admin' || in_array($actor['booking_access'], ['review', 'review_all'], true);
    $today = bookingToday()->format('Y-m-d');
    if ($action === 'booking_payments') {
        // Read the quote and its ledger from the same snapshot.
        $db->beginTransaction();
        $booking = loadPaymentBooking($db, $actor, $reference, false);
        $summary = paymentSummary($db, $booking, $reference);
        $db->commit();
        reply(['payment' => $summary, 'can_edit' => $canEdit, 'today' => $today]);
    }
    if (!$canEdit) {
        reply(['error' => 'Your account cannot manage payments.'], 403);
    }

    $db->beginTransaction();
    try {
        // Serialize receipt insertion and balance checks for the same booking.
        $booking = loadPaymentBooking($db, $actor, $reference, true);
        if ($actor['role'] !== 'admin') {
            $access = liveQuery($db, "SELECT booking_access FROM users WHERE user_id = ?
                         AND role = 'staff' AND access_status = 'approved' FOR UPDATE", [$actor['id']])->fetchColumn();
            if ($access !== $actor['booking_access']) {
                $db->rollBack();
                reply(['error' => 'Your booking permissions changed. Reload and try again.'], 403);
            }
        }

        $summary = paymentSummary($db, $booking, $reference);
        $wasPaid = $summary['status'] === 'Paid';
        if ($action === 'record_payment') {
            $error = recordBookingPayment($db, $actor, $reference, $summary, $input, $today);
        } else {
            $due = $input['due_date'] ?? null;
            $error = match (true) {
                !is_string($due) || ($due !== '' && !departureDate($due)) => 'Enter a valid due date.',
                $due !== '' && $due < $today && $due !== $booking['payment_due_date'] => 'Choose a due date from today onward.',
                default => null,
            };
            if (!$error) {
                liveQuery($db, 'UPDATE order_details SET payment_due_date = ? WHERE order_id = ?',
                    [$due === '' ? null : $due, $reference]);
            }
        }
        if ($error) {
            $db->rollBack();
            reply(['error' => $error], 422);
        }
        $booking = loadPaymentBooking($db, $actor, $reference, true);
        $summary = paymentSummary($db, $booking, $reference);
        $db->commit();
        if (!$wasPaid && $summary['status'] === 'Paid') {
            sendBookingNotice($db, $reference, 'paid');
        }
        reply(['success' => true, 'payment' => $summary, 'can_edit' => true, 'today' => $today]);
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}

function recordBookingPayment(PDO $db, array $actor, string $reference, array $summary, array $input, string $today): ?string
{
    $amount = field($input, 'amount');
    $date = field($input, 'received_on');
    $method = field($input, 'method');
    $receipt = field($input, 'receipt_reference');
    $key = field($input, 'request_key');
    if (!preg_match('/\A[0-9]{1,14}(?:\.[0-9]{1,2})?\z/', $amount) || paymentCents($amount) <= 0) {
        return 'Enter a positive amount with up to two decimal places.';
    }
    if (!departureDate($date) || $date > $today) {
        return 'Choose a payment date of today or earlier.';
    }
    if (!isset(PAYMENT_METHODS[$method]) || mb_strlen($receipt) > 100 || !preg_match('/\A[a-f0-9]{32}\z/', $key)) {
        return 'Choose a payment method and use up to 100 characters for the receipt reference.';
    }
    $normalized = paymentDecimal(paymentCents($amount));
    $existing = liveQuery($db, 'SELECT amount, received_on, method, receipt_reference FROM order_payments
        WHERE order_id = ? AND request_key = ?', [$reference, $key])->fetch();
    if ($existing) {
        return array_values($existing) === [$normalized, $date, $method, $receipt]
            ? null : 'This payment request was already used. Reopen the booking to record another payment.';
    }
    if (paymentCents($amount) > paymentCents($summary['balance'])) {
        return 'The payment exceeds the outstanding balance.';
    }
    liveQuery($db, 'UPDATE order_details SET payment_total = COALESCE(payment_total, ?) WHERE order_id = ?',
        [$summary['total'], $reference]);
    liveQuery($db, 'INSERT INTO order_payments
                  (order_id, amount, received_on, method, receipt_reference, recorded_by, request_key)
                  VALUES (?, ?, ?, ?, ?, ?, ?)', [$reference, $normalized, $date, $method, $receipt, $actor['id'], $key]);
    return null;
}
