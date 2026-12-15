<?php

const TEYVAT_GUILD_SESSION = 'teyvat_guild';
const TEYVAT_CUSTOMER_SESSION = 'teyvat_customer';
// Sign-ins last a working day without activity (PHP's default is 24 minutes).
const TEYVAT_SESSION_IDLE_SECONDS = 8 * 60 * 60;

function startTeyvatSession(string $name): bool
{
    // Secure cookies when the site is served over HTTPS.
    $secure = (!empty($_SERVER['HTTPS']) && strcasecmp($_SERVER['HTTPS'], 'off') !== 0)
        || filter_var(ini_get('session.cookie_secure'), FILTER_VALIDATE_BOOLEAN);
    $settings = [
        'name' => $name,
        'use_strict_mode' => true,
        'use_cookies' => true,
        'use_only_cookies' => true,
        'use_trans_sid' => false,
        'cookie_domain' => '',
        'cookie_httponly' => true,
        'cookie_secure' => $secure,
        'cookie_samesite' => 'Lax',
        // Both sessions share one folder, so they need the same limit or the shorter one deletes the other.
        'gc_maxlifetime' => (string) TEYVAT_SESSION_IDLE_SECONDS,
    ];

    // Apache may have already locked some settings with php_admin_value.
    foreach ($settings as $key => $value) {
        $option = 'session.' . $key;
        $current = ini_get($option);
        if (is_bool($value)) $current = filter_var($current, FILTER_VALIDATE_BOOLEAN);
        if ($value !== $current && ini_set($option, (string) $value) === false) {
            return false;
        }
    }
    return session_start();
}