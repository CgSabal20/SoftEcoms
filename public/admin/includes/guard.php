<?php
/**
 * Protect server-rendered admin pages using the same Express session and
 * database-backed role check used by the API.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rawCookieHeader = $_SERVER['HTTP_COOKIE'] ?? '';
$sessionCookie = '';
if (preg_match('/(?:^|;\s*)connect\.sid=([^;]+)/', $rawCookieHeader, $cookieMatch)) {
    // Forward the browser's original encoded Express cookie unchanged.
    $sessionCookie = $cookieMatch[1];
} elseif (!empty($_COOKIE['connect.sid'])) {
    $sessionCookie = rawurlencode($_COOKIE['connect.sid']);
}

if ($sessionCookie === '') {
    $_SESSION['code'] = 'error';
    $_SESSION['message'] = 'Invalid access. Only administrators can access the admin area.';
    header('Location: /SoftEcoms/public/index.php');
    exit;
}

$apiUrl = getenv('ADMIN_SESSION_CHECK_URL') ?: 'http://127.0.0.1:3000/me';
$context = stream_context_create([
    'http' => [
        'method' => 'GET',
        'header' => "Cookie: connect.sid=" . $sessionCookie . "\r\nAccept: application/json\r\n",
        'timeout' => 4,
        'ignore_errors' => true,
    ],
]);

$response = @file_get_contents($apiUrl, false, $context);
$statusCode = 0;
foreach ($http_response_header ?? [] as $headerLine) {
    if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $headerLine, $matches)) {
        $statusCode = (int)$matches[1];
        break;
    }
}

if ($response === false || $statusCode >= 500 || $statusCode === 0) {
    http_response_code(503);
    exit('Admin access could not be verified because the application service is unavailable. Please try again shortly.');
}

$sessionData = json_decode($response, true);
$role = $sessionData['role'] ?? $sessionData['user']['role'] ?? null;

if ($statusCode !== 200 || $role !== 'admin') {
    $_SESSION['code'] = 'error';
    $_SESSION['message'] = 'Invalid access. Only administrators can access the admin area.';
    header('Location: /SoftEcoms/public/index.php');
    exit;
}
