<?php
// Same role as CountVectorizer(stop_words="english") in the Python version:
// common filler words that carry no spam/ham signal, so we ignore them.
define('STOP_WORDS', [
    'a','about','above','after','again','against','all','am','an','and','any','are',
    'as','at','be','because','been','before','being','below','between','both','but',
    'by','can','did','do','does','doing','down','during','each','few','for','from',
    'further','had','has','have','having','he','her','here','hers','herself','him',
    'himself','his','how','i','if','in','into','is','it','its','itself','just','me',
    'more','most','my','myself','no','nor','not','now','of','off','on','once','only',
    'or','other','our','ours','ourselves','out','over','own','same','she','should',
    'so','some','such','than','that','the','their','theirs','them','themselves',
    'then','there','these','they','this','those','through','to','too','under','until',
    'up','very','was','we','were','what','when','where','which','while','who','whom',
    'why','will','with','you','your','yours','yourself','yourselves',
]);

/**
 * Stratified train/test split, equivalent to:
 * train_test_split(X, y, test_size=0.3, random_state=42, stratify=y)
 * Splits spam and ham indices separately so both classes are represented
 * proportionally in the test set.
 */
function stratified_split(array $labels, float $testSize = 0.3, int $seed = 42): array
{
    mt_srand($seed);

    $byClass = [0 => [], 1 => []];
    foreach ($labels as $i => $label) {
        $byClass[$label][] = $i;
    }

    $trainIdx = [];
    $testIdx = [];

    foreach ($byClass as $idxs) {
        shuffle($idxs);
        $nTest = (int) round(count($idxs) * $testSize);
        $testIdx = array_merge($testIdx, array_slice($idxs, 0, $nTest));
        $trainIdx = array_merge($trainIdx, array_slice($idxs, $nTest));
    }

    return [$trainIdx, $testIdx];
}

/**
 * Equivalent to sklearn's accuracy_score + classification_report combined:
 * returns overall accuracy plus precision/recall/f1/support per class.
 */
function classification_metrics(array $yTrue, array $yPred): array
{
    $tp = [0 => 0, 1 => 0];
    $fp = [0 => 0, 1 => 0];
    $fn = [0 => 0, 1 => 0];
    $support = [0 => 0, 1 => 0];
    $correct = 0;

    foreach ($yTrue as $i => $true) {
        $pred = $yPred[$i];
        $support[$true]++;
        if ($true === $pred) {
            $tp[$true]++;
            $correct++;
        } else {
            $fp[$pred]++;
            $fn[$true]++;
        }
    }

    $perClass = [];
    foreach ([0, 1] as $c) {
        $precision = ($tp[$c] + $fp[$c]) > 0 ? $tp[$c] / ($tp[$c] + $fp[$c]) : 0.0;
        $recall = ($tp[$c] + $fn[$c]) > 0 ? $tp[$c] / ($tp[$c] + $fn[$c]) : 0.0;
        $f1 = ($precision + $recall) > 0 ? 2 * $precision * $recall / ($precision + $recall) : 0.0;
        $perClass[$c] = [
            'precision' => round($precision, 2),
            'recall' => round($recall, 2),
            'f1' => round($f1, 2),
            'support' => $support[$c],
        ];
    }

    return [
        'accuracy' => count($yTrue) > 0 ? round($correct / count($yTrue), 2) : 0.0,
        'per_class' => $perClass,
    ];
}
