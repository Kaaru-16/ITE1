<?php
// Tour departures on the public site: the shared departure list (shared/departure-content.php) in the site's page frame.
require __DIR__ . '/includes/page.php';
require_once dirname(__DIR__) . '/database/departures.php';
require_once dirname(__DIR__) . '/shared/departure-view.php';

$staffView = false;
$canManage = false;
$options = $departures = $nations = [];
$reservation = null;
$notice = '';
$filters = departureFilters($_GET);

try {
    $pdo = db();
    $nations = $pdo->query('SELECT nation_name FROM nations ORDER BY nation_name')->fetchAll(PDO::FETCH_COLUMN);
    $options = departureRows($pdo, ['active_only' => true], false);
    // Packages the Director has deactivated are hidden from the public catalog.
    $departures = departureRows($pdo, $filters + ['active_only' => true], false);
    if (isset($_GET['reserve'])) {
        $id = departureId($_GET['reserve']);
        $reservation = $id === null ? null : (departureRows($pdo, ['id' => $id, 'available' => true, 'active_only' => true], false)[0] ?? null);
        if (!$reservation) {
            $notice = 'That departure is no longer available. Choose another date.';
        }
    }
} catch (PDOException | RuntimeException $error) {
    error_log($error->getMessage());
    http_response_code(503);
    $notice = 'Departure schedules are temporarily unavailable.';
}

// Choosing a departure opens the booking dialog (js/inquiry.js) for it.
pageStart('Tour departures', 'Scheduled trips', styles: ['../shared/css/departures.css'], scripts: $reservation ? ['inquiry'] : []);
require dirname(__DIR__) . '/shared/departure-content.php';
pageEnd();
