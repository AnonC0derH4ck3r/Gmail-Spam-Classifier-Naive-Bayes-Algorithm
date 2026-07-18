<?php
/**
 * Persistence layer for scanned emails, backed by MySQL/MariaDB via
 * mysqli — the same server phpMyAdmin (http://localhost/phpmyadmin/)
 * points at. The database and its table are created automatically the
 * first time the app runs, so there's no manual setup beyond having a
 * MySQL server running locally.
 *
 * Label convention (matches NaiveBayes.php): 'ham' = legit/Inbox, 'spam' = Spam folder.
 */

/**
 * Returns a shared mysqli connection, creating the database and the
 * `emails` table the first time this is called if they don't exist yet.
 */
function get_db(): mysqli
{
    static $conn = null;
    if ($conn !== null) {
        return $conn;
    }

    // Connect to the server first WITHOUT selecting a database, so we can
    // create it ourselves if it's missing ("create a database if non-given").
    $conn = mysqli_connect(DB_HOST, DB_USER, DB_PASS, '', DB_PORT);
    if (!$conn) {
        http_response_code(500);
        die(json_encode([
            'error' => 'Could not connect to MySQL at ' . DB_HOST . ':' . DB_PORT .
                       '. Make sure your local MySQL server (e.g. via XAMPP/phpMyAdmin) is running, ' .
                       'and that DB_HOST/DB_USER/DB_PASS in includes/config.php are correct. ' .
                       'mysqli error: ' . mysqli_connect_error(),
        ]));
    }

    $dbName = mysqli_real_escape_string($conn, DB_NAME);
    if (!mysqli_query($conn, "CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
        die(json_encode(['error' => 'Could not create database: ' . mysqli_error($conn)]));
    }

    if (!mysqli_select_db($conn, DB_NAME)) {
        die(json_encode(['error' => 'Could not select database: ' . mysqli_error($conn)]));
    }

    init_schema($conn);

    return $conn;
}

/** Creates the emails table/index if they don't already exist (idempotent). */
function init_schema(mysqli $conn): void
{
    $sql = "
        CREATE TABLE IF NOT EXISTS emails (
            id            INT AUTO_INCREMENT PRIMARY KEY,
            gmail_id      VARCHAR(255) NOT NULL,
            subject       TEXT NOT NULL,
            sender        VARCHAR(500) NOT NULL DEFAULT '',
            body          LONGTEXT NOT NULL,
            label         ENUM('ham','spam') NOT NULL,
            source_folder VARCHAR(20) NOT NULL DEFAULT '',
            predicted     VARCHAR(20) DEFAULT NULL,
            fetched_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_gmail_id (gmail_id),
            KEY idx_label (label)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";
    if (!mysqli_query($conn, $sql)) {
        die(json_encode(['error' => 'Could not create emails table: ' . mysqli_error($conn)]));
    }
}

/**
 * Insert an email, or update it if we've already stored that Gmail message
 * id before (e.g. it was re-fetched on a later scan). This is how "store
 * the emails in a database" is satisfied: every scanned email lands here,
 * labeled by which folder it came from — Inbox => ham (legit), Spam => spam.
 */
function store_email(
    mysqli $conn,
    string $gmailId,
    string $subject,
    string $sender,
    string $body,
    string $label,
    string $sourceFolder,
    ?string $predicted = null
): void {
    $sql = "
        INSERT INTO emails (gmail_id, subject, sender, body, label, source_folder, predicted)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            subject       = VALUES(subject),
            sender        = VALUES(sender),
            body          = VALUES(body),
            label         = VALUES(label),
            source_folder = VALUES(source_folder),
            predicted     = COALESCE(VALUES(predicted), predicted)
    ";
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        die(json_encode(['error' => 'Failed to prepare insert: ' . mysqli_error($conn)]));
    }
    mysqli_stmt_bind_param($stmt, 'sssssss', $gmailId, $subject, $sender, $body, $label, $sourceFolder, $predicted);
    if (!mysqli_stmt_execute($stmt)) {
        die(json_encode(['error' => 'Failed to store email: ' . mysqli_stmt_error($stmt)]));
    }
    mysqli_stmt_close($stmt);
}

/** Fetch every stored email, optionally filtered to one label ('ham' or 'spam'). */
function get_stored_emails(mysqli $conn, ?string $label = null): array
{
    if ($label !== null) {
        $stmt = mysqli_prepare($conn, "SELECT * FROM emails WHERE label = ? ORDER BY id");
        mysqli_stmt_bind_param($stmt, 's', $label);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
    } else {
        $result = mysqli_query($conn, "SELECT * FROM emails ORDER BY id");
    }

    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }
    return $rows;
}

/** Count how many stored emails currently have the given label. */
function count_emails(mysqli $conn, string $label): int
{
    $stmt = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM emails WHERE label = ?");
    mysqli_stmt_bind_param($stmt, 's', $label);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($result);
    return (int) ($row['c'] ?? 0);
}
