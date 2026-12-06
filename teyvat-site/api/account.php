<?php
// Sign-in state for static pages and the booking dialog. GET only.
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
        'photo' => $customer['profile_photo'] ?? null,
        'csrf' => $_SESSION['csrf'],
        'addons' => BOOKING_ADDONS,
    ]);
} catch (RuntimeException $error) {
    error_log('Traveler session: ' . $error->getMessage());
    http_response_code(503);
    echo json_encode(['signedIn' => false]);
}
