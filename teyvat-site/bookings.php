<?php
// My Bookings with payment and departure countdowns (Read).
require __DIR__ . '/includes/page.php';

$customer = requireCustomer();
$bookings = customerBookings(db(), (string) $customer['customer_id']);
$today = bookingToday()->format('Y-m-d');

pageStart('My Bookings', 'Your journeys', intro: PRICE_NOTE);
?>
<?php if (!$bookings): ?>
    <section class="inquiry-dialog account-card account-narrow">
        <div class="inquiry-panel"><h2>No bookings yet</h2><p>Choose a nation or a scheduled departure, then use Book your Journey.</p>
            <a class="inquiry-primary" href="departures.php">See tour departures</a></div>
    </section>
<?php endif; ?>
<div class="account-columns">
    <?php foreach ($bookings as $booking): $payment = $booking['payment']; ?>
        <article class="inquiry-dialog account-card">
            <div class="inquiry-panel">
                <header class="inquiry-header">
                    <span class="inquiry-eyebrow"><?= e($booking['invoice_no'] ?? 'Booking ' . $booking['order_id']) ?></span>
                    <h2><?= e($booking['package_name']) ?></h2>
                    <span class="inquiry-status"><?= e($booking['order_status']) ?></span>
                </header>
                <div class="inquiry-summary">
                    <div class="inquiry-summary-row"><span>Departure</span><strong><?= e($booking['tour_code'] ?? 'To be scheduled') ?> · <?= displayDate($booking['travel_date']) ?></strong></div>
                    <div class="inquiry-summary-row"><span>Passengers recorded</span><strong><?= count(orderPassengers($booking['passengers'])) ?> of <?= (int) $booking['pax_number'] ?></strong></div>
                    <div class="inquiry-summary-row"><span>Balance</span><strong><?= departureMoney($payment['balance']) ?> · <?= e($payment['status']) ?></strong></div>
                    <?php if ($payment['due_date'] && $payment['balance'] !== '0.00'): ?>
                        <div class="inquiry-summary-row"><span>Payment due <?= displayDate($payment['due_date']) ?></span><?= countdown($payment['due_date'], true) ?></div>
                    <?php endif; ?>
                    <?php if ($booking['travel_date'] >= $today): ?>
                        <div class="inquiry-summary-row"><span>Departs in</span><?= countdown($booking['travel_date'], false) ?></div>
                    <?php endif; ?>
                </div>
                <a class="inquiry-change" href="booking.php?ref=<?= e($booking['order_id']) ?>">View invoice &amp; passengers</a>
            </div>
        </article>
    <?php endforeach; ?>
</div>
<?php pageEnd();
