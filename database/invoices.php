<?php
// Money, invoice and payment-balance rules shared by the public site and the Guild Portal.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/departures.php';

// Optional add-ons a customer can include on a booking invoice; order_details.addons stores the chosen codes.
// shortcut: invoices read these prices every time, so changing one re-prices issued invoices. Store prices per booking first.
const BOOKING_ADDONS = [
    'insurance' => ['label' => 'Travel insurance', 'price' => '750.00', 'per' => 'traveler'],
    'transfer' => ['label' => 'Airport transfer (round trip)', 'price' => '1200.00', 'per' => 'booking'],
    'photo' => ['label' => 'Guided photo package', 'price' => '2500.00', 'per' => 'booking'],
];

/** Converts a DECIMAL string such as "12500.50" to integer cents without float rounding. */
function paymentCents(string $amount): int
{
    [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
    return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
}

function paymentDecimal(int $cents): string
{
    return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
}

/** Total, paid and balance for a booking; $snapshot is the stored invoice total when one exists. */
function paymentTotals(?string $snapshot, string $rate, int $guests, int $paid, ?string $due, string $today): array
{
    $total = $snapshot === null ? paymentCents($rate) * $guests : paymentCents($snapshot);
    $balance = max(0, $total - $paid);
    return [
        'total' => paymentDecimal($total),
        'paid' => paymentDecimal($paid),
        'balance' => paymentDecimal($balance),
        'status' => $balance === 0 ? 'Paid' : ($paid > 0 ? 'Partially paid' : 'Unpaid'),
        'due_date' => $due,
        'overdue' => $balance > 0 && $due !== null && $due < $today,
    ];
}

/**
 * Invoice lines for a tour, group size and chosen add-ons.
 * Prices come from the database and BOOKING_ADDONS, never from the browser.
 */
function invoiceLines(string $tour, string $rate, int $travelers, array $addonCodes): array
{
    $lines = [['item_code' => 'tour', 'description' => $tour, 'quantity' => $travelers, 'unit_price' => $rate]];
    foreach (array_intersect_key(BOOKING_ADDONS, array_flip($addonCodes)) as $code => $addon) {
        $lines[] = [
            'item_code' => $code,
            'description' => "{$addon['label']} (per {$addon['per']})",
            'quantity' => $addon['per'] === 'traveler' ? $travelers : 1,
            'unit_price' => $addon['price'],
        ];
    }
    return $lines;
}

function invoiceTotal(array $lines): string
{
    return paymentDecimal(array_sum(array_map(
        static fn(array $line): int => paymentCents($line['unit_price']) * (int) $line['quantity'], $lines)));
}

function invoiceNumber(string $orderId): string
{
    return 'INV-' . bookingToday()->format('Ymd') . '-' . str_pad($orderId, 6, '0', STR_PAD_LEFT);
}

/** Payment deadline: seven days after booking, but no later than the day before departure. */
function paymentDeadline(string $departureDate): string
{
    $today = bookingToday();
    $dayBefore = (new DateTimeImmutable($departureDate, $today->getTimezone()))->modify('-1 day')->format('Y-m-d');
    return max($today->format('Y-m-d'), min($today->modify('+7 days')->format('Y-m-d'), $dayBefore));
}

function tourDescription(string $package, ?string $tourCode, string $start, ?string $end): string
{
    return $tourCode ? "$package · $tourCode ($start to $end)" : "$package tour package (departing $start)";
}

/** A stored booking's invoice: the tour at its booked rate plus its add-ons, each with its amount. */
function bookingInvoiceLines(array $booking): array
{
    $lines = invoiceLines(tourDescription($booking['package_name'], $booking['tour_code'], $booking['travel_date'], $booking['end_date']),
        $booking['rate'], (int) $booking['pax_number'], explode(',', $booking['addons']));
    return array_map(static fn(array $line): array => $line + ['amount' => invoiceTotal([$line])], $lines);
}
