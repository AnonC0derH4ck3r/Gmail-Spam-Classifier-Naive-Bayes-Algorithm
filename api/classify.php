<?php
require_once __DIR__ . '/../includes/config.php';
header('Content-Type: application/json');

$accessToken = get_valid_access_token();
if (!$accessToken) {
    http_response_code(401);
    echo json_encode(['error' => 'Not connected to Gmail. Please log in first.']);
    exit;
}

$conn = get_db();

// ------------------------------------------------------------------
// Get a trained model: reuse the one cached in this session if we have
// one, otherwise train fresh straight from whatever's already stored in
// the database. This means a brand-new session/user does NOT have to
// click "Scan & train model" themselves if enough balanced data was
// already gathered previously — the database is the shared source of
// truth, not the session.
// ------------------------------------------------------------------
$hamCount = count_emails($conn, 'ham');
$spamCount = count_emails($conn, 'spam');
$readiness = dataset_readiness($hamCount, $spamCount);

if (isset($_SESSION['nb_model'])) {
    $nb = NaiveBayes::fromArray($_SESSION['nb_model'], STOP_WORDS);
} else {
    if (!$readiness['ready']) {
        echo json_encode([
            'error' => "Not enough balanced training data yet ({$hamCount} legit / {$spamCount} spam saved, " .
                       'need at least ' . MIN_TRAINING_TOTAL . ' total with a roughly even split). ' .
                       'Click "Scan & train model" first to gather more.',
        ]);
        exit;
    }

    $data = load_training_data($conn);
    $nb = train_naive_bayes($data['emails'], $data['labels']);
    $_SESSION['nb_model'] = $nb->toArray();
}

// ------------------------------------------------------------------
// Fetch the most recent Inbox emails from Gmail right now (LATEST_CHECK_COUNT
// of them, defined in includes/config.php) and classify each one.
// ------------------------------------------------------------------
$list = gmail_list_messages($accessToken, 'INBOX', LATEST_CHECK_COUNT);
if ($list['code'] !== 200 || empty($list['data']['messages'])) {
    echo json_encode(['error' => 'No emails found in Inbox.']);
    exit;
}

$results = [];
foreach ($list['data']['messages'] as $msg) {
    $full = gmail_get_message($accessToken, $msg['id']);
    if ($full['code'] !== 200) {
        continue; // skip any message that failed to fetch, don't fail the whole batch
    }

    $payload = $full['data']['payload'] ?? [];
    $headers = $payload['headers'] ?? [];
    $subject = get_header($headers, 'Subject', '(no subject)');
    $sender = get_header($headers, 'From', '(unknown sender)');
    $body = extract_body($payload);
    $text = "{$subject} {$body}";

    $pred = $nb->predict([$text])[0];
    $predictedLabel = $pred === 1 ? 'SPAM' : 'NOT SPAM';

    // Persist each one too — they live in the Inbox, so by the same
    // folder-based convention used in training they're stored as 'ham'
    // (legit), alongside the model's live prediction for reference.
    store_email($conn, $msg['id'], $subject, $sender, $body, 'ham', 'INBOX', $predictedLabel);

    $results[] = [
        'subject' => $subject,
        'sender' => $sender,
        'prediction' => $predictedLabel,
    ];
}

echo json_encode([
    'results' => $results,
    'db_ham_count' => count_emails($conn, 'ham'),
    'db_spam_count' => count_emails($conn, 'spam'),
]);
