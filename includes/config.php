<?php
session_start();

// ============================================================
// FILL THESE IN with your own Google Cloud OAuth credentials
// (Console > APIs & Services > Credentials > OAuth Client ID > Web application)
// ============================================================
define('GOOGLE_CLIENT_ID', '<YOUR_GOOGLE_ID>.apps.googleusercontent.com');
define('GOOGLE_CLIENT_SECRET', '<CLIENT_SECRET_KEY>');

// Must exactly match an "Authorized redirect URI" in your Google Cloud OAuth client.
// Change host/port if you serve this app somewhere other than localhost:8000
define('GOOGLE_REDIRECT_URI', 'http://localhost/spam_web2/oauth/callback.php');

define('GOOGLE_SCOPE', 'https://www.googleapis.com/auth/gmail.readonly');

// ============================================================
// MySQL connection settings — matches a typical local dev setup
// (XAMPP/WAMP/MAMP + phpMyAdmin at http://localhost/phpmyadmin/).
// Default XAMPP credentials are root with no password; change these
// if your setup differs.
// ============================================================
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'inbox_scanner');
define('DB_PORT', 3306);

// How many of the most recent Inbox emails "Check latest emails" fetches and
// classifies in one click. Tune anywhere in the 5–10 range you'd like.
define('LATEST_CHECK_COUNT', 10);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/NaiveBayes.php';
require_once __DIR__ . '/Utils.php';
require_once __DIR__ . '/Trainer.php';
require_once __DIR__ . '/gmail_api.php';
