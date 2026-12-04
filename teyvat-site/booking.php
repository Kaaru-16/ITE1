<?php
// Booking detail: invoice, countdowns and passenger records (Read / Update).
require __DIR__ . '/includes/page.php';

$customer = requireCustomer();
$customerId = (string) $customer['customer_id'];
$orderId = departureId($_GET['ref'] ?? null);
$booking = customerBooking(db(), $customerId, $orderId);
if (!$booking) {
    http_response_code(404);
    pageStart('Booking not found', 'My Bookings');
    echo '<p><a class="inquiry-status" href="bookings.php">&larr; Back to my bookings</a></p>';
    pageEnd();
    exit;
}
$self = 'booking.php?ref=' . $orderId;

$errors = [];
$failedForm = null; // passenger id (or "new") whose form is shown again with errors
$posted = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requirePost();
    [$posted, $errors] = passengerInput($_POST);
    $passengerId = departureId($_POST['passenger_id'] ?? null);
    if (!$errors) {
        $db = db();
        $db->beginTransaction();
        try {
            // Lock the booking so parallel submissions cannot exceed the number of travelers.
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

function passengerForm(string $action, array $values, array $errors, ?string $passengerId = null): string
{
    $html = '<form method="post" action="' . e($action) . '" novalidate>' . csrfField()
        . ($passengerId ? '<input type="hidden" name="passenger_id" value="' . e($passengerId) . '">' : '')
        . '<div class="inquiry-fields">'
        . input('Full name', 'full_name', $values['full_name'] ?? '', $errors, 'maxlength="120" required')
        . input('Birth date', 'birth_date', $values['birth_date'] ?? '', $errors, 'type="date" max="' . bookingToday()->format('Y-m-d') . '"')
        . select('Gender', 'gender', ['' => 'Not specified'] + array_combine(PASSENGER_GENDERS, PASSENGER_GENDERS), (string) ($values['gender'] ?? ''), $errors)
        . input('Nationality', 'nationality', $values['nationality'] ?? '', $errors, 'maxlength="80"')
        . input('Passport / ID no.', 'document_no', $values['document_no'] ?? '', $errors, 'maxlength="40"', true)
        . input('Special needs', 'special_needs', $values['special_needs'] ?? '', $errors, 'maxlength="240"', true)
        . '<div class="inquiry-actions"><button class="inquiry-primary" type="submit">' . ($passengerId ? 'Save passenger' : 'Add passenger') . '</button></div>'
        . '</div></form>';
    return $html;
}

pageStart($booking['invoice_no'] ?? 'Booking ' . $orderId, $booking['package_name'] . ' · ' . $booking['order_status'], intro: PRICE_NOTE);
?>
<p><a class="inquiry-status" href="bookings.php">&larr; Back to my bookings</a></p>

<div class="account-columns">
    <?php if ($payment['due_date'] && $payment['balance'] !== '0.00'): ?>
        <section class="inquiry-dialog account-card" aria-label="Payment deadline"><div class="inquiry-panel">
            <span class="inquiry-eyebrow">Payment deadline · <?= displayDate($payment['due_date']) ?></span>
            <?= countdown($payment['due_date'], true) ?>
            <p class="inquiry-muted">Balance <?= departureMoney($payment['balance']) ?><?= $payment['overdue'] ? ' · Overdue' : '' ?></p>
        </div></section>
    <?php endif; ?>
    <?php if ($booking['travel_date'] >= bookingToday()->format('Y-m-d')): ?>
        <section class="inquiry-dialog account-card" aria-label="Departure countdown"><div class="inquiry-panel">
            <span class="inquiry-eyebrow">Departure · <?= displayDate($booking['travel_date']) ?></span>
            <?= countdown($booking['travel_date'], false) ?>
            <p class="inquiry-muted"><?= e($booking['tour_code'] ?? '') ?></p>
        </div></section>
    <?php endif; ?>
</div>

<div class="account-columns">
    <section class="inquiry-dialog account-card" aria-labelledby="invoice-heading"><div class="inquiry-panel">
        <header class="inquiry-header"><span class="inquiry-eyebrow">Issued <?= displayDate($booking['created_at']) ?></span><h2 id="invoice-heading">Invoice</h2></header>
        <div class="inquiry-summary">
            <div class="inquiry-summary-row"><span>Billed to</span><strong><?= e("{$customer['full_name']} · {$customer['email']}") ?></strong></div>
            <div class="inquiry-summary-row"><span>Package</span><strong><?= e("{$booking['package_name']} ({$booking['nation_name']})") ?></strong></div>
            <?php if ($booking['tour_code']): ?>
                <div class="inquiry-summary-row"><span>Departure</span><strong><?= e($booking['tour_code']) ?> · <?= displayDate($booking['travel_date']) ?> to <?= displayDate($booking['end_date']) ?></strong></div>
                <div class="inquiry-summary-row"><span>Route</span><strong><?= e("{$booking['departure_city']} to {$booking['destination_city']} · {$booking['carrier']}") ?></strong></div>
            <?php endif; ?>
        </div>
        <div class="account-scroll">
        <table class="account-table">
            <thead><tr><th scope="col">Item</th><th scope="col" class="num">Qty</th><th scope="col" class="num">Unit price</th><th scope="col" class="num">Amount</th></tr></thead>
            <tbody>
            <?php foreach ($items as $item): ?>
                <tr><td><?= e($item['description']) ?></td><td class="num"><?= (int) $item['quantity'] ?></td>
                    <td class="num"><?= departureMoney($item['unit_price']) ?></td><td class="num"><?= departureMoney($item['amount']) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr><th scope="row" colspan="3">Total</th><td class="num"><?= departureMoney($payment['total']) ?></td></tr>
                <tr><th scope="row" colspan="3">Paid</th><td class="num"><?= departureMoney($payment['paid']) ?></td></tr>
            </tfoot>
        </table>
        </div>
        <p class="inquiry-estimate">Balance · <?= e($payment['status']) ?> <strong><?= departureMoney($payment['balance']) ?></strong></p>
        <?php if ($booking['departure_downpayment'] !== null): ?>
            <p class="inquiry-hint">Down payment to reserve: <?= departureMoney(paymentDecimal(paymentCents($booking['departure_downpayment']) * (int) $booking['pax_number'])) ?>.
                Quote <?= e($booking['invoice_no']) ?> when paying.</p>
        <?php endif; ?>
        <?php if ($booking['order_req']): ?><p class="inquiry-muted">Special requests: <?= nl2br(e($booking['order_req'])) ?></p><?php endif; ?>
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
<?php pageEnd();
