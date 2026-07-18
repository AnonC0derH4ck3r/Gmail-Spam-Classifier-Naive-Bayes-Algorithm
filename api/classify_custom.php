<?php
require_once __DIR__ . '/../includes/config.php';
header('Content-Type: application/json');

// Custom checks don't call the Gmail API, but we still keep them behind the
// same login gate as the rest of the app for consistency.
if (empty($_SESSION['access_token'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not connected to Gmail. Please log in first.']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true) ?? [];
$from = trim((string) ($input['from'] ?? ''));
$to = trim((string) ($input['to'] ?? ''));
$subject = trim((string) ($input['subject'] ?? ''));
$body = trim((string) ($input['body'] ?? ''));

if ($subject === '' && $body === '') {
    echo json_encode(['error' => 'Enter at least a subject or a body to check.']);
    exit;
}

$conn = get_db();

// ------------------------------------------------------------------
// Same "reuse cached model, or self-train from the DB" logic as
// api/classify.php — a custom check shouldn't need a manual scan first
// either, as long as the database already has enough balanced data.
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
                       'Click "Scan & train model" first, or check some real inbox emails to gather more.',
        ]);
        exit;
    }

    $data = load_training_data($conn);
    $nb = train_naive_bayes($data['emails'], $data['labels']);
    $_SESSION['nb_model'] = $nb->toArray();
}

// Prediction uses the same "subject + body" text formula the model was
// trained on. From/To are accepted purely for display/context — they
// intentionally don't affect the score, since the model was never trained
// on sender/recipient addresses, only on subject+body word frequencies.
$text = trim($subject . ' ' . $body);
$pred = $nb->predict([$text])[0];
$predictedLabel = $pred === 1 ? 'SPAM' : 'NOT SPAM';

// NOTE: unlike real Inbox/Spam emails, a custom entry has no verified
// folder/ground truth — it's a hypothetical test case, not a real Gmail
// message. So, deliberately, it is NOT written to the emails table: doing
// so would pollute the training data with an unverified label.
echo json_encode([
    'from' => $from,
    'to' => $to,
    'subject' => $subject,
    'prediction' => $predictedLabel,
]);
