<?php
// Shared bootstrap for Director-only workspace fragments (packages, passengers).
// Sets $pdo, $user, $notice and handles CSRF-checked POST through $handlePost.
if (!isset($fragmentRoute, $handlePost)) {
    http_response_code(404);
    exit;
}

$fragment = ($_GET['fragment'] ?? null) === '1';
if (!$fragment && $_SERVER['REQUEST_METHOD'] === 'GET') {
    header('Location: index.php?' . http_build_query(['view' => $fragmentRoute] + $_GET));
    exit;
}

require_once dirname(__DIR__, 2) . '/shared/session.php';
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (!startTeyvatSession(TEYVAT_GUILD_SESSION)) {
    http_response_code(503);
    exit('Guild Portal sessions are temporarily unavailable.');
}
require_once dirname(__DIR__) . '/api/mysql-store.php';
require_once dirname(__DIR__) . '/api/catalog-store.php';
require_once dirname(__DIR__, 2) . '/shared/departure-view.php';

$notice = '';
$noticeIsError = false;
require dirname(__DIR__, 2) . '/database/connection.php';
$user = liveSessionUser($pdo);
if (!$user) {
    http_response_code(401);
    exit;
}
if (!in_array($user['role'], ['admin', 'director'], true)) {
    http_response_code(403);
    exit('<p class="departure-notice" role="alert">Director access required.</p>');
}
$csrf = $_SESSION['csrf'] ?? '';
$flash = is_string($_SESSION['director_flash'] ?? null) ? $_SESSION['director_flash'] : '';
unset($_SESSION['director_flash']);
session_write_close();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || $csrf === '' || !hash_equals($csrf, $_POST['csrf'])) {
        http_response_code(403);
        $notice = 'Your session expired. Reload the page before making changes.';
        $noticeIsError = true;
    } else {
        try {
            $message = $handlePost($pdo, $_POST);
            if (startTeyvatSession(TEYVAT_GUILD_SESSION)) {
                $_SESSION['director_flash'] = $message;
                session_write_close();
            }
            $query = array_filter(['fragment' => $fragment ? '1' : null] + array_intersect_key($_GET, array_flip(['q', 'nation', 'status', 'upcoming', 'booking'])));
            header('Location: ' . basename($_SERVER['SCRIPT_NAME']) . '?' . http_build_query($query), true, 303);
            exit;
        } catch (InvalidArgumentException $error) {
            http_response_code(422);
            $notice = $error->getMessage();
            $noticeIsError = true;
        }
    }
} else {
    $notice = $flash;
}

function fragmentCsrf(string $csrf): string
{
    return '<input type="hidden" name="csrf" value="' . departureEsc($csrf) . '">';
}
