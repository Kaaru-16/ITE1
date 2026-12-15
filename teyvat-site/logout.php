<?php
// Signs the traveler out (POST with CSRF token only).
require __DIR__ . '/includes/page.php';
requirePost();
$_SESSION = [];
session_regenerate_id(true);
redirect('login.php', 'You have signed out.');
