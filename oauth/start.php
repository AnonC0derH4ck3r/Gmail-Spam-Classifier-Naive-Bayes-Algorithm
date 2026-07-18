<?php
require_once __DIR__ . '/../includes/config.php';

$params = [
    'client_id' => GOOGLE_CLIENT_ID,
    'redirect_uri' => GOOGLE_REDIRECT_URI,
    'response_type' => 'code',
    'scope' => GOOGLE_SCOPE,
    'access_type' => 'offline', // needed to get a refresh_token
    'prompt' => 'consent',
];

header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params));
exit;
