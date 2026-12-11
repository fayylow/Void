<?php
$hadSessionCookie = isset($_COOKIE[session_name()]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    $cookieParams = session_get_cookie_params();
    $cookieParams['lifetime'] = 0;
    session_set_cookie_params($cookieParams);
    session_start();
}

if ($hadSessionCookie) {
    $cookieParams = session_get_cookie_params();
    setcookie(session_name(), session_id(), [
        'expires' => 0,
        'path' => $cookieParams['path'] ?: '/',
        'domain' => $cookieParams['domain'],
        'secure' => $cookieParams['secure'],
        'httponly' => $cookieParams['httponly'],
        'samesite' => $cookieParams['samesite'] ?? 'Lax',
    ]);
}

function require_login(): void
{
    if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
        header('Location: /Latiansql/login/login.php');
        exit;
    }
}
