<?php

$fragment = ($_GET['fragment'] ?? null) === '1';
if (!$fragment && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Location: index.php?' . http_build_query(['view' => 'departures'] + $_GET));
    exit;
}

require_once dirname(__DIR__) . '/shared/session.php';
header('Cache-Control: no-store');
if (!startTeyvatSession(TEYVAT_GUILD_SESSION)) {
    http_response_code(503);
    exit('Guild Portal sessions are temporarily unavailable.');
}
require_once __DIR__ . '/api/mysql-store.php';
require_once __DIR__ . '/api/departure-store.php';
require_once __DIR__ . '/api/catalog-store.php';
require_once dirname(__DIR__) . '/shared/departure-view.php';

$staffView = true;
$notice = '';
$filters = departureFilters($_GET);
$edit = null;
$options = $departures = $nations = $packages = $packageDays = $handlers = [];
$canManage = false;

try {
    require dirname(__DIR__) . '/database/connection.php';
    $user = liveSessionUser($pdo);
    if (!$user) {
        http_response_code(401);
        exit;
    }
    session_write_close();
    $canManage = in_array($user['role'], ['admin', 'director'], true);
    $canViewOperations = $canManage || in_array($user['booking_access'], ['view_all', 'review_all'], true);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!$canManage || !is_string($_POST['csrf'] ?? null)
            || !isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
            http_response_code(403);
            $notice = 'Sign in as the Director and reload the page before making changes.';
        } else {
            try {
                if (($_POST['action'] ?? '') === 'delete') {
                    deleteDeparture($pdo, $_POST['id'] ?? null);
                    $saved = 'deleted';
                } else {
                    saveDeparture($pdo, $_POST);
                    $saved = '1';
                }
                header('Location: ' . ($fragment ? "departures.php?fragment=1&saved=$saved" : "index.php?view=departures&saved=$saved"), true, 303);
                exit;
            } catch (InvalidArgumentException $error) {
                http_response_code(422);
                $notice = $error->getMessage();
                $edit = ($_POST['action'] ?? '') === 'delete' ? null : array_filter($_POST, 'is_string');
            }
        }
    } elseif (isset($_GET['saved'])) {
        $notice = $_GET['saved'] === 'deleted' ? 'Departure deleted.' : 'Departure saved.';
    }
    $nations = $pdo->query('SELECT nation_name FROM nations ORDER BY nation_name')->fetchAll(PDO::FETCH_COLUMN);
    $options = departureRows($pdo, [], $canViewOperations);
    $departures = departureRows($pdo, $filters, $canViewOperations);
    if ($canManage) {
        foreach ($pdo->query('SELECT p.package_id, p.package_name, n.nation_name FROM packages p
            JOIN nations n ON n.nation_id = p.nation_id ORDER BY p.package_name') as $row) {
            $packages[$row['package_id']] = $row['package_name'];
            $packageDays[$row['package_id']] = PACKAGE_JOURNEY_DAYS[strtolower($row['nation_name'])] ?? null;
        }
        $handlers = $pdo->query("SELECT user_id, display_name FROM users WHERE access_status = 'approved'
            AND role IN ('admin','director','staff') ORDER BY display_name")->fetchAll(PDO::FETCH_KEY_PAIR);
        if ($edit === null && isset($_GET['new'])) {
            // A booking's "Add a departure" link prefills its package, date and per-traveler rate.
            $edit = array_intersect_key(array_filter($_GET, 'is_string'), array_flip(['package_id', 'start_date', 'price']));
            $days = $packageDays[$edit['package_id'] ?? ''] ?? null;
            if ($days && departureDate($edit['start_date'] ?? '')) {
                $edit['end_date'] = (new DateTimeImmutable($edit['start_date']))->modify('+' . ($days - 1) . ' days')->format('Y-m-d');
            }
        }
        if ($edit === null && ($id = departureId($_GET['edit'] ?? null)) !== null) {
            $edit = departureRows($pdo, ['id' => $id], true)[0] ?? null;
        }
    }
} catch (Throwable $error) {
    error_log('Departures: ' . $error->getMessage());
    http_response_code(503);
    $notice = 'Departure schedules are temporarily unavailable.';
}

require dirname(__DIR__) . '/shared/departure-content.php';
