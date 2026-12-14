<?php
// Booking detail: invoice, countdowns and passengers.
require __DIR__ . '/includes/page.php';

$customer = requireCustomer();
$customerId = (string) $customer['customer_id'];
$orderId = departureId($_GET['ref'] ?? null);
$booking = customerBooking(db(), $customerId, $orderId);
if (!$booking) {
    http_response_code(404);
    pageStart('Booking not found', back: ['bookings.php', 'Back to my bookings']);
    pageEnd();
    exit;
}
$self = 'booking.php?ref=' . $orderId;

$errors = [];
$failedForm = null; // passenger form to show again with errors
$posted = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    [$posted, $errors] = passengerInput($_POST);
    $passengerId = departureId($_POST['passenger_id'] ?? null);
    if (!$errors) {
        $db = db();
        $db->beginTransaction();
        try {
            // Lock the booking so passengers can't exceed the travelers.
            $locked = customerBooking($db, $customerId, $orderId, true);
            $list = orderPassengers($locked['passengers']);
            $changed = passengersEditable($locked) && ($passengerId !== null || count($list) < (int) $locked['pax_number'])
                ? putPassenger($list, $posted, $passengerId) : false;
            if ($changed) storePassengers($db, $orderId, $changed);
            $message = match (true) {
                !passengersEditable($locked) => 'Passenger details can no longer be changed for this booking.',
                $passengerId === null && !$changed => 'All passengers are already recorded.',
                !$changed => 'That passenger record was not found.',
                default => $passengerId === null ? 'Passenger added.' : 'Passenger details updated.',
            };
            $db->commit();
        } catch (Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        redirect("$self#passengers", $message);
    }
    http_response_code(422);
    $failedForm = $passengerId ?? 'new';
}

$items = bookingInvoiceLines($booking);
$passengers = orderPassengers($booking['passengers']);
$payment = $booking['payment'];
$editable = passengersEditable($booking);
$returnDate = $booking['end_date'] ?? bookingReturnDate($booking['travel_date'], $booking['nation_name']);

function passengerForm(string $action, array $values, array $errors, ?string $passengerId = null): string
{
    $html = '<form method="post" action="' . e($action) . '" novalidate>' . csrfField()
        . ($passengerId ? '<input type="hidden" name="passenger_id" value="' . e($passengerId) . '">' : '')
        . '<div class="inquiry-fields">'
        . input('Full name', 'full_name', $values['full_name'] ?? '', $errors, 'maxlength="120" required')
        . input('Birth date', 'birth_date', $values['birth_date'] ?? '', $errors, 'type="date" max="' . bookingToday()->format('Y-m-d') . '"')
        . select('Gender', 'gender', ['' => 'Not specified'] + array_combine(PASSENGER_GENDERS, PASSENGER_GENDERS), (string) ($values['gender'] ?? ''), $errors)
        . input('Nationality', 'nationality', $values['nationality'] ?? '', $errors, 'maxlength="80" list="nationalities" autocomplete="off"')
        . input('Passport / ID no.', 'document_no', $values['document_no'] ?? '', $errors, 'maxlength="40"')
        . input('Special needs', 'special_needs', $values['special_needs'] ?? '', $errors, 'maxlength="240"')
        . '<div class="inquiry-actions"><button class="inquiry-primary" type="submit">' . ($passengerId ? 'Save passenger' : 'Add passenger') . '</button></div>'
        . '</div></form>';
    return $html;
}

pageStart($booking['invoice_no'] ?? 'Booking ' . $orderId, $booking['package_name'] . ' · ' . $booking['order_status'] . ' · ' . PRICE_NOTE, scripts: ['../shared/js/suggest-field.js'], back: ['bookings.php', 'Back to my bookings']);
?>

<!-- One screen on wide displays: payment and trip, then the invoice, then the passengers, side by side. -->
<div class="account-columns account-booking">
    <div class="account-stack">
    <section class="inquiry-dialog account-card" aria-labelledby="payment-heading"><div class="inquiry-panel">
        <header class="account-card-head"><h2 id="payment-heading">Payment</h2><?= paymentPill($payment) ?></header>
        <?php if ($payment['due_date'] && $payment['balance'] !== '0.00'): ?>
            <p class="account-deadline"><span class="inquiry-eyebrow">Payment deadline · <?= displayDate($payment['due_date']) ?><?php if ($payment['overdue'] && $payment['paid'] === '0.00' && $booking['order_status'] !== 'Confirmed'): ?>
                · Cancelled <?= displayDate(overdueDeletionDate($payment['due_date'])) ?> unless paid<?php endif; ?></span><?= countdown($payment['due_date'], true) ?></p>
        <?php endif; ?>
        <div class="account-facts">
            <?= factTile('Paid', departureMoney($payment['paid']), 'green', 'of ' . departureMoney($payment['total']) . ' total') ?>
            <?= factTile('Balance', departureMoney($payment['balance']), 'gold') ?>
        </div>
        <?php if ($booking['departure_downpayment'] !== null): ?>
            <p class="inquiry-hint">Down payment to reserve: <?= departureMoney(paymentDecimal(paymentCents($booking['departure_downpayment']) * (int) $booking['pax_number'])) ?>.
                Quote <?= e($booking['invoice_no']) ?> when paying.</p>
        <?php endif; ?>
    </div></section>
    <section class="inquiry-dialog account-card" aria-labelledby="trip-heading"><div class="inquiry-panel">
        <header class="account-card-head"><h2 id="trip-heading">Trip</h2><?= statusPill($booking['order_status']) ?></header>
        <?php if ($booking['travel_date'] >= bookingToday()->format('Y-m-d')): ?>
            <p class="account-deadline"><span class="inquiry-eyebrow">Departure · <?= displayDate($booking['travel_date']) ?></span><?= countdown($booking['travel_date'], false) ?></p>
        <?php endif; ?>
        <div class="account-facts">
            <?= factTile('Travel date', displayDate($booking['travel_date']), '', $returnDate ? 'Return ' . displayDate($returnDate) : '') ?>
            <?= passengerTile($booking) ?>
        </div>
    </div></section>
    </div>
    <section class="inquiry-dialog account-card" aria-labelledby="invoice-heading"><div class="inquiry-panel">
        <header class="inquiry-header"><span class="inquiry-eyebrow">Issued <?= displayDate($booking['created_at']) ?></span><h2 id="invoice-heading">Invoice</h2></header>
        <div class="inquiry-summary">
            <div class="inquiry-summary-row"><span>Billed to</span><strong><?= e("{$customer['full_name']} · {$customer['email']}") ?></strong></div>
            <div class="inquiry-summary-row"><span>Package</span><strong><?= e("{$booking['package_name']} ({$booking['nation_name']})") ?></strong></div>
            <?php if ($booking['tour_code']): ?>
                <div class="inquiry-summary-row"><span>Departure</span><strong><?= e($booking['tour_code']) ?> · <?= displayDate($booking['travel_date']) ?> to <?= displayDate($booking['end_date']) ?></strong></div>
                <div class="inquiry-summary-row"><span>Route</span><strong><?= e("{$booking['departure_city']} to {$booking['destination_city']} · {$booking['carrier']}") ?></strong></div>
            <?php endif; ?>
            <?php if ($booking['order_req']): ?><div class="inquiry-summary-row"><span>Special requests</span><strong><?= nl2br(e($booking['order_req'])) ?></strong></div><?php endif; ?>
        </div>
        <div class="account-scroll">
        <table class="account-table">
            <thead><tr><th scope="col">Item</th><th scope="col" class="num">Amount</th></tr></thead>
            <tbody>
            <?php foreach ($items as $item): ?>
                <tr><td><?= e($item['description']) ?><small><?= (int) $item['quantity'] ?> × <?= departureMoney($item['unit_price']) ?></small></td>
                    <td class="num"><?= departureMoney($item['amount']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <table class="account-table account-totals" aria-label="Invoice totals">
            <tbody>
                <tr><th scope="row">Total</th><td class="num"><?= departureMoney($payment['total']) ?></td></tr>
                <tr><th scope="row">Paid</th><td class="num"><?= departureMoney($payment['paid']) ?></td></tr>
                <tr class="account-balance"><th scope="row">Balance due</th><td class="num"><?= departureMoney($payment['balance']) ?></td></tr>
            </tbody>
        </table>
        </div>
    </div></section>

    <section class="inquiry-dialog account-card" id="passengers" aria-labelledby="passenger-heading"><div class="inquiry-panel">
        <header class="inquiry-header"><span class="inquiry-eyebrow">Manifest</span>
            <h2 id="passenger-heading">Passengers (<?= count($passengers) ?> of <?= (int) $booking['pax_number'] ?>)</h2>
            <?php if (!$editable): ?><p>Passenger details are locked because this trip has started or passed.</p><?php endif; ?>
        </header>
        <?php foreach ($passengers as $index => $passenger): $pid = (string) $passenger['id']; ?>
            <details class="inquiry-review"<?= $failedForm === $pid ? ' open' : '' ?>>
                <summary><?= $index + 1 ?>. <?= e($passenger['full_name']) ?></summary>
                <?php if ($editable): ?>
                    <?= passengerForm($self, $failedForm === $pid ? $posted : $passenger, $failedForm === $pid ? $errors : [], $pid) ?>
                <?php else: ?>
                    <dl><dt>Birth date</dt><dd><?= displayDate($passenger['birth_date']) ?></dd><dt>Gender</dt><dd><?= e($passenger['gender'] ?: '—') ?></dd><dt>Nationality</dt><dd><?= e($passenger['nationality'] ?: '—') ?></dd>
                        <dt>Passport / ID</dt><dd><?= e($passenger['document_no'] ?: '—') ?></dd><dt>Special needs</dt><dd><?= e($passenger['special_needs'] ?: '—') ?></dd></dl>
                <?php endif; ?>
            </details>
        <?php endforeach; ?>
        <?php if ($editable && count($passengers) < (int) $booking['pax_number']): ?>
            <h3 class="inquiry-eyebrow">Add passenger <?= count($passengers) + 1 ?></h3>
            <?= passengerForm($self, $failedForm === 'new' ? $posted : [], $failedForm === 'new' ? $errors : []) ?>
        <?php endif; ?>
    </div></section>
</div>
<?= nationalityList('nationalities') ?>
<?php pageEnd();
