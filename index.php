<?php
require_once __DIR__ . '/includes/config.php';
$isConnected = !empty($_SESSION['access_token']);

$connectedEmail = null;
$dbHamCount = 0;
$dbSpamCount = 0;
$dbReady = false;
if ($isConnected) {
    $connectedEmail = get_connected_email();

    // The database is the shared source of truth for training data, not the
    // session — so a new login can see data a previous user/scan already
    // gathered and skip straight to checking, if there's enough of it.
    $conn = get_db();
    $dbHamCount = count_emails($conn, 'ham');
    $dbSpamCount = count_emails($conn, 'spam');
    $dbReady = dataset_readiness($dbHamCount, $dbSpamCount)['ready'];
}
$connectedEmailUser = $connectedEmail ? explode('@', $connectedEmail)[0] : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Inbox Scanner — Gmail Spam Classifier</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;700&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>

<div class="scanline"></div>

<header class="topbar">
    <div class="brand">
        <span class="brand-mark">&gt;_</span>
        <span class="brand-name">Inbox Scanner</span>
    </div>
    <div class="status-cluster">
        <?php if ($isConnected): ?>
            <?php if ($connectedEmailUser): ?>
                <span class="status-pill status-account" title="<?= htmlspecialchars($connectedEmail) ?>">
                    <span class="dot"></span><?= htmlspecialchars($connectedEmailUser) ?>
                </span>
            <?php endif; ?>
            <span class="status-pill status-connected"><span class="dot"></span>Gmail connected</span>
            <a href="oauth/logout.php" class="btn btn-ghost">Disconnect</a>
        <?php else: ?>
            <span class="status-pill status-disconnected"><span class="dot"></span>Not connected</span>
        <?php endif; ?>
    </div>
</header>

<main class="wrap">

    <section class="hero">
        <p class="eyebrow">supervised learning · multinomial naive bayes</p>
        <h1>Your inbox, put on trial.</h1>
        <p class="hero-sub">Connect Gmail, and this reads what's already sorted into your Inbox and Spam folder, saves each email to a local database (Inbox = Legit, Spam = Spam), and trains on everything stored so far to learn the difference on its own — no hand-labeling required.</p>

        <?php if (!$isConnected): ?>
            <a href="oauth/start.php" class="btn btn-primary btn-lg">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/><path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/><path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/><path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/></svg>
                Connect Gmail to begin
            </a>
        <?php else: ?>
            <div class="hero-actions">
                <button id="scanBtn" class="btn btn-primary btn-lg">Scan &amp; train model</button>
                <button id="checkBtn" class="btn btn-secondary btn-lg" <?= $dbReady ? '' : 'disabled' ?>>Check latest emails</button>
                <button id="customBtn" class="btn btn-secondary btn-lg" <?= $dbReady ? '' : 'disabled' ?>>Check custom</button>
            </div>
            <p id="datasetStatus" class="dataset-status">
                <?= $dbHamCount ?> legit / <?= $dbSpamCount ?> spam saved in the database so far —
                <?= $dbReady
                    ? 'that\'s enough balanced data to check emails right away.'
                    : 'need at least ' . MIN_TRAINING_TOTAL . ' total with a roughly even split before checks unlock automatically. Click "Scan & train model" to gather more.' ?>
            </p>
        <?php endif; ?>
    </section>

    <div id="app" class="app-results hidden">

        <section class="stat-row">
            <div class="stat-card">
                <span class="stat-label">Legit in database</span>
                <span id="statHam" class="stat-value stat-ham">—</span>
            </div>
            <div class="stat-card">
                <span class="stat-label">Spam in database</span>
                <span id="statSpam" class="stat-value stat-spam">—</span>
            </div>
            <div class="stat-card">
                <span class="stat-label">Test accuracy</span>
                <span id="statAccuracy" class="stat-value stat-accent">—</span>
            </div>
        </section>

        <section class="report-card">
            <h2 class="section-title">Classification report</h2>
            <table class="report-table">
                <thead>
                    <tr><th></th><th>Precision</th><th>Recall</th><th>F1</th><th>Support</th></tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="tag tag-ham">NOT SPAM</td>
                        <td id="hamPrecision">—</td><td id="hamRecall">—</td><td id="hamF1">—</td><td id="hamSupport">—</td>
                    </tr>
                    <tr>
                        <td class="tag tag-spam">SPAM</td>
                        <td id="spamPrecision">—</td><td id="spamRecall">—</td><td id="spamF1">—</td><td id="spamSupport">—</td>
                    </tr>
                </tbody>
            </table>
        </section>

        <section class="feed-row">
            <div class="feed-panel feed-spam">
                <h2 class="section-title">
                    <span class="feed-icon">✕</span>
                    Flagged as spam <span id="feedSpamCount" class="feed-count">(0)</span>
                </h2>
                <div id="feedSpam" class="feed-log"></div>
            </div>

            <div class="feed-panel feed-ham">
                <h2 class="section-title">
                    <span class="feed-icon">✓</span>
                    Looks legitimate <span id="feedHamCount" class="feed-count">(0)</span>
                </h2>
                <div id="feedHam" class="feed-log"></div>
            </div>
        </section>

    </div>

    <section class="latest-card hidden" id="latestCard">
        <h2 class="section-title">Latest inbox emails</h2>
        <div id="latestList" class="latest-list"></div>
    </section>

    <p id="errorBox" class="error-box hidden"></p>

</main>

<!-- "Check custom" modal: lets the user hand-enter From/To/Subject/Body and
     run it through the same trained model, without touching Gmail at all. -->
<div id="customModalOverlay" class="modal-overlay hidden">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="customModalTitle">
        <div class="modal-header">
            <h2 id="customModalTitle" class="section-title">Check a custom email</h2>
            <button type="button" id="customModalClose" class="modal-close" aria-label="Close">&times;</button>
        </div>

        <form id="customForm" class="modal-form">
            <label class="form-field">
                <span>From</span>
                <input type="text" id="customFrom" placeholder="sender@example.com">
            </label>
            <label class="form-field">
                <span>To</span>
                <input type="text" id="customTo" placeholder="you@example.com">
            </label>
            <label class="form-field">
                <span>Subject</span>
                <input type="text" id="customSubject" placeholder="Subject line">
            </label>
            <label class="form-field">
                <span>Body</span>
                <textarea id="customBody" rows="6" placeholder="Paste or write the email body…"></textarea>
            </label>
            <button type="submit" id="customSubmitBtn" class="btn btn-primary btn-lg">Check</button>
        </form>

        <div id="customResult" class="latest-row custom-result hidden">
            <div>
                <p id="customResultSubject" class="latest-subject">—</p>
                <p id="customResultSender" class="latest-sender">—</p>
            </div>
            <span id="customResultBadge" class="badge">—</span>
        </div>

        <p id="customError" class="error-box hidden"></p>
    </div>
</div>

<script src="assets/script.js"></script>
</body>
</html>
