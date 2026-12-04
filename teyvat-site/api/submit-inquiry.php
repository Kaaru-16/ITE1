<?php
// Booking submission from the public site's booking dialog (signed-in travelers only).
// Saves the booking on the traveler's own customer row, with its invoice number, add-ons and total, in one transaction.
require_once dirname(__DIR__) . '/includes/customer.php';
require_once dirname(__DIR__, 2) . '/shared/payment-methods.php';

header("Content-Type: application/json; charset=UTF-8");
header('Cache-Control: no-store');

function inquiryResponse(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

function updatePaymentPreference(array $input, array $customer): never
{
    $choice = $input['preference'] ?? null;
    $method = $input['method'] ?? null;
    $methods = array_diff_key(PAYMENT_METHODS, ['other' => true]);
    if (!in_array($choice, ['instructions', 'later'], true)) {
        inquiryResponse(422, ['success' => false, 'message' => 'Choose a valid payment option.']);
    }
    if ($method !== null && ($choice !== 'instructions' || !is_string($method) || !isset($methods[$method]))) {
        inquiryResponse(422, ['success' => false, 'message' => 'Choose a listed payment method.']);
    }
    $orderId = departureId($input['order'] ?? null);
    if (!customerBooking(db(), (string) $customer['customer_id'], $orderId)) {
        inquiryResponse(404, ['success' => false, 'message' => 'That booking was not found in your account.']);
    }
    departureQuery(db(), "UPDATE order_details SET payment_preference = ?,
        preferred_payment_method = CASE WHEN ? = 'later' THEN NULL ELSE COALESCE(?, preferred_payment_method) END
        WHERE order_id = ?", [$choice, $choice, $method, $orderId]);
    inquiryResponse(200, ['success' => true, 'methods' => $choice === 'instructions' ? $methods : []]);
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    inquiryResponse(405, ["success" => false, "message" => "Method not allowed."]);
}

$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    inquiryResponse(400, ["success" => false, "message" => "Invalid request."]);
}

try {
    if (!startCustomerSession()) throw new RuntimeException('Could not start the traveler session.');
    $customer = currentCustomer();
} catch (RuntimeException $error) {
    error_log('Booking session: ' . $error->getMessage());
    inquiryResponse(503, ['success' => false, 'message' => 'Bookings are temporarily unavailable. Please try again later.']);
}
if (!validCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    inquiryResponse(403, ['success' => false, 'message' => 'Your session expired. Reload the page and try again.']);
}
if (!$customer) {
    inquiryResponse(401, ['success' => false, 'signIn' => true, 'message' => 'Sign in to book your journey.']);
}
session_write_close();

if (($_GET['action'] ?? '') === 'payment_preference') {
    updatePaymentPreference($data, $customer);
}

// Package mapping
$packages = [
    "mondstadt" => "Mondstadt",
    "liyue" => "Liyue",
    "inazuma" => "Inazuma",
    "sumeru" => "Sumeru",
    "fontaine" => "Fontaine",
    "natlan" => "Natlan",
    "snezhnaya" => "Snezhnaya"
];

// The lead traveler's name and email are the signed-in account's; the form only shows them.
$phone = $data["phone"] ?? "";
$packageKey = $data["package"] ?? "";
$travelDate = $data["date"] ?? "";
$travelerCount = $data["travelers"] ?? null;
$travelers = is_int($travelerCount) || is_string($travelerCount)
    ? filter_var($travelerCount, FILTER_VALIDATE_INT)
    : false;
$requests = $data["requests"] ?? "";
$departure = isset($data['departure']) ? departureId($data['departure']) : null;
$addons = $data['addons'] ?? [];

$errors = [];
if (isset($data['departure']) && $departure === null) {
    $errors['date'] = 'Choose a valid scheduled departure.';
}
$phoneError = is_string($phone) ? mobileNumberError(trim($phone)) : "Enter a valid phone number.";
if ($phoneError !== null) {
    $errors["phone"] = $phoneError;
}
if (!is_string($packageKey) || !isset($packages[$packageKey])) {
    $errors["package"] = "Select a valid package.";
}
if ($travelers === false || $travelers < 1 || $travelers > 1000000) {
    $errors["travelers"] = "Enter a whole number of travelers between 1 and 1,000,000.";
}
if (!is_array($addons) || array_filter($addons, static fn($code) => !is_string($code) || !isset(BOOKING_ADDONS[$code]))) {
    $errors["addons"] = "Choose listed add-ons only.";
}
if (!is_string($requests) || strlen(trim($requests)) > 65535) {
    $errors["requests"] = "Shorten your special requests.";
}

if (!is_string($travelDate) || !departureDate($travelDate) || $travelDate < earliestBookingDate()) {
    $errors["date"] = "Choose tomorrow or a later date (Philippine time).";
}

if ($errors) {
    inquiryResponse(422, [
        "success" => false,
        "message" => "Please check your booking information.",
        "errors" => $errors
    ]);
}

try {
    $pdo = db();
    $pdo->beginTransaction();
    // Found by nation, so the Director can rename a package without breaking its nation page.
    $package = departureQuery($pdo, 'SELECT p.package_id, p.package_name, p.package_price FROM packages p
        JOIN nations n ON n.nation_id = p.nation_id WHERE n.nation_name = ? AND p.is_active = 1 ORDER BY p.package_id LIMIT 1',
        [$packages[$packageKey]])->fetch();
    if (!$package) {
        $pdo->rollBack();
        inquiryResponse(409, ['success' => false, 'message' => 'This package is not currently offered. Choose another nation.']);
    }
    $scheduled = null;
    if ($departure !== null) {
        $scheduled = lockDeparture($pdo, $departure);
        if (!$scheduled || !$scheduled['published'] || $scheduled['start_date'] < earliestBookingDate()
            || (string) $scheduled['package_id'] !== (string) $package['package_id'] || $scheduled['start_date'] !== $travelDate
            || (int) $scheduled['capacity'] - confirmedDepartureGuests($pdo, $departure) < $travelers) {
            $pdo->rollBack();
            inquiryResponse(409, ['success' => false, 'message' => 'This departure is unavailable for your group. Choose another departure or reduce your group size.']);
        }
    }
    $rate = $scheduled['price'] ?? $package['package_price'];
    $lines = invoiceLines(tourDescription($package['package_name'], $scheduled['tour_code'] ?? null, $travelDate,
        $scheduled['end_date'] ?? null), $rate, $travelers, $addons);
    $total = invoiceTotal($lines);
    $dueDate = paymentDeadline($travelDate);
    // The booking belongs to the traveler's own customer row. A flexible booking keeps its tour rate in departure_rate,
    // and the Director can only confirm it on a departure with that rate.
    departureQuery($pdo, 'INSERT INTO order_details (customer_id, package_id, pax_number, travel_date, order_status, order_req,
            addons, payment_total, payment_due_date, departure_id, departure_rate, departure_downpayment)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [$customer['customer_id'], $package['package_id'], $travelers, $travelDate,
        'Pending', trim($requests) ?: null, implode(',', array_column(array_slice($lines, 1), 'item_code')), $total, $dueDate,
        $scheduled ? $departure : null, $rate, $scheduled['downpayment'] ?? null]);
    $orderId = $pdo->lastInsertId();
    $invoice = invoiceNumber($orderId);
    departureQuery($pdo, 'UPDATE order_details SET invoice_no = ? WHERE order_id = ?', [$invoice, $orderId]);
    if (trim($phone) !== '') {
        departureQuery($pdo, 'UPDATE customer_data SET customer_cell = ? WHERE customer_id = ?', [trim($phone), $customer['customer_id']]);
    }
    $pdo->commit();

    inquiryResponse(200, [
        "success" => true,
        "message" => "Your booking has been saved!",
        "id" => $orderId,
        "invoice_no" => $invoice,
        "lines" => array_map(static fn(array $line): array => $line + ['amount' => invoiceTotal([$line])], $lines),
        "total" => $total,
        "due_date" => $dueDate,
        "return_date" => $scheduled['end_date'] ?? bookingReturnDate($travelDate, $packageKey),
    ]);

} catch (RuntimeException $e) {

    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    inquiryResponse(500, [
        "success" => false,
        "message" => "Unable to save your inquiry. Please try again."
    ]);
}
