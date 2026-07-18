<?php
require_once __DIR__ . '/../includes/config.php';

if (isset($_GET['error'])) {
    die('Google login was cancelled or denied: ' . htmlspecialchars($_GET['error']));
}
if (!isset($_GET['code'])) {
    die('Authorization failed: no code received from Google.');
}

$ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'code' => $_GET['code'],
    'client_id' => GOOGLE_CLIENT_ID,
    'client_secret' => GOOGLE_CLIENT_SECRET,
    'redirect_uri' => GOOGLE_REDIRECT_URI,
    'grant_type' => 'authorization_code',
]));
$response = json_decode(curl_exec($ch), true);
curl_close($ch);

if (!isset($response['access_token'])) {
    die('Failed to get access token from Google: ' . htmlspecialchars(json_encode($response)));
}

$_SESSION['access_token'] = $response['access_token'];
// Google only sends a refresh_token on the FIRST consent; keep the old one otherwise
$_SESSION['refresh_token'] = $response['refresh_token'] ?? ($_SESSION['refresh_token'] ?? null);
$_SESSION['token_expires'] = time() + ($response['expires_in'] ?? 3600);

// Look up + cache the connected Gmail address now (see includes/gmail_api.php),
// so the navbar can show it right away without an extra round trip later.
get_connected_email();

header('Location: ../index.php');
exit;
