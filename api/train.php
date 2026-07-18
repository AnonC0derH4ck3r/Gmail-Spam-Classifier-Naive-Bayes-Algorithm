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
// 1. Pull fresh emails from Gmail and STORE them in the database.
//    The folder they live in is the ground-truth label:
//    Inbox => 'ham' (legit), Spam => 'spam'.
// ------------------------------------------------------------------
$newHam = fetch_emails($accessToken, 'INBOX', 50);
$newSpam = fetch_emails($accessToken, 'SPAM', 50);

foreach ($newHam as $e) {
    store_email($conn, $e['id'], $e['subject'], $e['sender'], $e['body'], 'ham', 'INBOX');
}
foreach ($newSpam as $e) {
    store_email($conn, $e['id'], $e['subject'], $e['sender'], $e['body'], 'spam', 'SPAM');
}

$totalHam = count_emails($conn, 'ham');
$totalSpam = count_emails($conn, 'spam');

if ($totalHam === 0 || $totalSpam === 0) {
    echo json_encode([
        'error' => 'Need at least some emails in both Inbox and Spam folders to train. ' .
                   "Database currently has {$totalHam} legit / {$totalSpam} spam saved.",
    ]);
    exit;
}

// ------------------------------------------------------------------
// 2. Train from everything that's been stored in the database so far
//    (not just this scan) — accuracy improves the more you scan over time.
//    This is the "based on that, make the predictions" step: Inbox-derived
//    rows are treated as Legit (0), Spam-derived rows as Spam (1).
// ------------------------------------------------------------------
$data = load_training_data($conn);
$emails = $data['emails'];
$labels = $data['labels'];
$subjects = $data['subjects'];
$senders = $data['senders'];
$storedHam = $data['storedHam'];
$storedSpam = $data['storedSpam'];

[$trainIdx, $testIdx] = stratified_split($labels, 0.3, 42);

$XTrain = array_map(fn($i) => $emails[$i], $trainIdx);
$yTrain = array_map(fn($i) => $labels[$i], $trainIdx);
$XTest = array_map(fn($i) => $emails[$i], $testIdx);
$yTest = array_map(fn($i) => $labels[$i], $testIdx);
$subjectsTest = array_map(fn($i) => $subjects[$i], $testIdx);
$sendersTest = array_map(fn($i) => $senders[$i], $testIdx);

$nb = train_naive_bayes($XTrain, $yTrain);
$yPred = $nb->predict($XTest);

$metrics = classification_metrics($yTest, $yPred);

// Stash the trained model in the session so api/classify.php can reuse it later
$_SESSION['nb_model'] = $nb->toArray();

$predictedSpam = [];
$predictedHam = [];
foreach ($yPred as $i => $p) {
    $entry = ['subject' => $subjectsTest[$i], 'sender' => $sendersTest[$i]];
    if ($p === 1) {
        $predictedSpam[] = $entry;
    } else {
        $predictedHam[] = $entry;
    }
}

// Whether "Check latest email" can now run automatically (>= 50 stored
// emails, roughly balanced ham/spam split) — the frontend uses this to
// enable/disable the button after a scan, same rule used on page load.
$readiness = dataset_readiness($totalHam, $totalSpam);

echo json_encode([
    'ham_count' => $totalHam,
    'spam_count' => $totalSpam,
    'new_ham_count' => count($newHam),
    'new_spam_count' => count($newSpam),
    'actual_spam' => array_map(fn($e) => ['subject' => $e['subject'], 'sender' => $e['sender']], $storedSpam),
    'actual_ham' => array_map(fn($e) => ['subject' => $e['subject'], 'sender' => $e['sender']], $storedHam),
    'accuracy' => $metrics['accuracy'],
    'metrics' => $metrics['per_class'],
    'predicted_spam' => $predictedSpam,
    'predicted_ham' => $predictedHam,
    'ready' => $readiness['ready'],
    'min_total' => MIN_TRAINING_TOTAL,
    'min_ratio' => MIN_TRAINING_RATIO,
]);
