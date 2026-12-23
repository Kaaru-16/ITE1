<?php
// My Bookings with countdowns.
require __DIR__ . '/includes/page.php';

$customer = requireCustomer();
$bookings = customerBookings(db(), (string) $customer['customer_id']);
$today = bookingToday()->format('Y-m-d');

pageStart('My Bookings', PRICE_NOTE);
?>
<?php if (!$bookings): ?>
    <section class="inquiry-dialog account-card account-narrow">
        <div class="inquiry-panel"><h2>No bookings yet</h2><p>Choose a nation or a scheduled departure, then use Book your Journey.</p>
            <a class="inquiry-primary" href="departures.php">See tour departures</a></div>
    </section>
<?php endif; ?>
<div class="account-columns account-list">
    <?php foreach ($bookings as $booking): $payment = $booking['payment']; ?>
        <article class="inquiry-dialog account-card" data-nation="<?= e($booking['nation_name']) ?>">
            <div class="inquiry-panel">
                <header class="inquiry-header">
                    <span class="inquiry-eyebrow"><?= e($booking['invoice_no'] ?? 'Booking ' . $booking['order_id']) ?></span>
                    <h2><?= e($booking['package_name']) ?></h2>
                    <div class="account-pills"><?= statusPill($booking['order_status']) ?><?= paymentPill($payment) ?></div>
                </header>
                <div class="account-facts">
                    <?= factTile('Departure', displayDate($booking['travel_date']), '', $booking['tour_code'] ?? 'To be scheduled') ?>
                    <?= passengerTile($booking) ?>
                    <?= factTile('Balance', departureMoney($payment['balance']), 'gold') ?>
                </div>
                <?php $due = $payment['due_date'] && $payment['balance'] !== '0.00'; $upcoming = $booking['travel_date'] >= $today; ?>
                <?php if ($due || $upcoming): ?>
                    <div class="inquiry-summary">
                        <?php if ($due): ?>
                            <div class="inquiry-summary-row"><span>Payment due <?= displayDate($payment['due_date']) ?></span><?= countdown($payment['due_date'], true) ?></div>
                        <?php endif; ?>
                        <?php if ($upcoming): ?>
                            <div class="inquiry-summary-row"><span>Departs in</span><?= countdown($booking['travel_date'], false) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <a class="inquiry-change" href="booking.php?ref=<?= e($booking['order_id']) ?>">View invoice &amp; passengers</a>
            </div>
        </article>
    <?php endforeach; ?>
</div>
<?php pageEnd();
