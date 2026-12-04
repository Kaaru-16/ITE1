<?php
// Sign-in state for the static pages and the booking dialog: traveler name and email, the CSRF token,
// and the add-ons the dialog can offer. GET only; nothing here changes data.
require_once dirname(__DIR__) . '/includes/customer.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit(json_encode(['signedIn' => false]));
}
try {
    if (!startCustomerSession()) throw new RuntimeException('Could not start the traveler session.');
    $customer = currentCustomer();
    session_write_close();
    echo json_encode([
        'signedIn' => $customer !== null,
        'name' => $customer['full_name'] ?? '',
        'email' => $customer['email'] ?? '',
        'csrf' => $_SESSION['csrf'],
        'addons' => BOOKING_ADDONS,
    ]);
} catch (RuntimeException $error) {
    error_log('Traveler session: ' . $error->getMessage());
    http_response_code(503);
    echo json_encode(['signedIn' => false]);
}
