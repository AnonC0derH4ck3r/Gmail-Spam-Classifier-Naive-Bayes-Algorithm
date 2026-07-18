<?php
/**
 * Shared training helpers used by both api/train.php (manual "Scan & train")
 * and api/classify.php (so "Check latest email" can train itself on the fly
 * straight from whatever is already stored in the database, without forcing
 * every user/session to click "Scan & train model" first).
 */

// "Check latest email" only unlocks automatically once the database has a
// decent amount of *balanced* data — otherwise the model would be too weak
// or skewed to trust. Tune these two constants to adjust the bar.
define('MIN_TRAINING_TOTAL', 50);   // need at least this many emails stored overall
define('MIN_TRAINING_RATIO', 0.05);  // minority class must be >= 40% of the total (near 50/50)

/**
 * Pulls every stored 'ham' and 'spam' email out of the database and shapes
 * it into the parallel arrays NaiveBayes/metrics helpers expect.
 */
function load_training_data(mysqli $conn): array
{
    $storedHam = get_stored_emails($conn, 'ham');
    $storedSpam = get_stored_emails($conn, 'spam');

    $rowText = fn($e) => trim($e['subject'] . ' ' . $e['body']);

    $emails = array_merge(
        array_map($rowText, $storedSpam),
        array_map($rowText, $storedHam)
    );
    $labels = array_merge(
        array_fill(0, count($storedSpam), 1),
        array_fill(0, count($storedHam), 0)
    );
    $subjects = array_merge(
        array_map(fn($e) => $e['subject'], $storedSpam),
        array_map(fn($e) => $e['subject'], $storedHam)
    );
    $senders = array_merge(
        array_map(fn($e) => $e['sender'], $storedSpam),
        array_map(fn($e) => $e['sender'], $storedHam)
    );

    return [
        'emails' => $emails,
        'labels' => $labels,
        'subjects' => $subjects,
        'senders' => $senders,
        'storedHam' => $storedHam,
        'storedSpam' => $storedSpam,
    ];
}

/** Fits a fresh NaiveBayes model on the given texts/labels. */
function train_naive_bayes(array $emails, array $labels): NaiveBayes
{
    $nb = new NaiveBayes(STOP_WORDS);
    $nb->fit($emails, $labels);
    return $nb;
}

/**
 * Decides whether the database currently holds enough *balanced* data to
 * let "Check latest email" run without a manual "Scan & train" step first —
 * e.g. 50 total emails split ~25:25 (or reasonably close to it) passes;
 * 50 emails split 48:2 does not.
 */
function dataset_readiness(int $hamCount, int $spamCount): array
{
    $total = $hamCount + $spamCount;
    $minority = min($hamCount, $spamCount);
    $ratio = $total > 0 ? $minority / $total : 0.0;

    return [
        'ham' => $hamCount,
        'spam' => $spamCount,
        'total' => $total,
        'ratio' => round($ratio, 2),
        'ready' => $total >= MIN_TRAINING_TOTAL && $ratio >= MIN_TRAINING_RATIO,
    ];
}
