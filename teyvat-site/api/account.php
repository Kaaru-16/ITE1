<?php
// Sign-in state for static pages and the booking dialog. GET only.
require_once dirname(__DIR__) . '/includes/customer.php';
require_once dirname(__DIR__, 2) . '/shared/payment-methods.php';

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
    // Package price per nation page, as booking uses it (the first active package of each nation).
    $rates = [];
    foreach (db()->query('SELECT n.nation_name, p.package_price FROM packages p JOIN nations n ON n.nation_id = p.nation_id
                          WHERE p.is_active = 1 ORDER BY p.package_id DESC') as $row) {
        $rates[strtolower($row['nation_name'])] = (float) $row['package_price'];
    }
    [$phoneCode, $phone] = empty($customer['phone']) ? ['+63', ''] : phoneParts($customer['phone']);
    echo json_encode([
        'signedIn' => $customer !== null,
        'name' => $customer['full_name'] ?? '',
        'email' => $customer['email'] ?? '',
        'phoneCode' => $phoneCode,
        'phone' => $phone,
        'photo' => $customer['profile_photo'] ?? null,
        'csrf' => $_SESSION['csrf'],
        'addons' => BOOKING_ADDONS,
        'rates' => $rates,
        'paymentMethods' => TRAVELER_PAYMENT_METHODS,
    ]);
} catch (RuntimeException $error) {
    error_log('Traveler session: ' . $error->getMessage());
    http_response_code(503);
    echo json_encode(['signedIn' => false]);
}