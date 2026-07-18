<?php
/**
 * Multinomial Naive Bayes classifier, written from scratch in PHP
 * (there is no scikit-learn for PHP, so this reimplements the same
 * "bag of words + word probability voting" logic as the Python version).
 *
 * Label convention: 1 = SPAM, 0 = NOT SPAM
 */
class NaiveBayes
{
    private array $wordCounts = [0 => [], 1 => []];   // class => word => count
    private array $classTotalWords = [0 => 0, 1 => 0]; // class => total word occurrences
    private array $vocabulary = [];                    // word => true (unique words seen)
    private array $stopwords;

    public function __construct(array $stopwords)
    {
        $this->stopwords = array_flip($stopwords); // flip for O(1) isset() lookups
    }

    /** Lowercase, strip punctuation, drop stopwords/short tokens */
    private function tokenize(string $text): array
    {
        $text = strtolower($text);
        preg_match_all("/[a-z']+/", $text, $matches);

        $tokens = [];
        foreach ($matches[0] as $tok) {
            if (strlen($tok) < 2) continue;
            if (isset($this->stopwords[$tok])) continue;
            $tokens[] = $tok;
        }
        return $tokens;
    }

    /** Train: count how often each word appears in spam vs ham */
    public function fit(array $texts, array $labels): void
    {
        foreach ($texts as $i => $text) {
            $label = $labels[$i];
            foreach ($this->tokenize($text) as $tok) {
                $this->wordCounts[$label][$tok] = ($this->wordCounts[$label][$tok] ?? 0) + 1;
                $this->classTotalWords[$label]++;
                $this->vocabulary[$tok] = true;
            }
        }
    }

    /**
     * Predict labels for a list of texts.
     * Uses a forced 50/50 class prior (like class_prior=[0.5, 0.5] in the
     * Python version) so an imbalanced Inbox/Spam ratio doesn't bias results,
     * plus Laplace (+1) smoothing so unseen words don't zero out a probability.
     */
    public function predict(array $texts): array
    {
        $vocabSize = max(count($this->vocabulary), 1);
        $priorLogProb = log(0.5);
        $preds = [];

        foreach ($texts as $text) {
            $tokens = $this->tokenize($text);
            $scores = [];

            foreach ([0, 1] as $class) {
                $logProb = $priorLogProb;
                $totalWords = $this->classTotalWords[$class];
                foreach ($tokens as $tok) {
                    $count = $this->wordCounts[$class][$tok] ?? 0;
                    $prob = ($count + 1) / ($totalWords + $vocabSize);
                    $logProb += log($prob);
                }
                $scores[$class] = $logProb;
            }

            $preds[] = $scores[1] > $scores[0] ? 1 : 0;
        }

        return $preds;
    }

    /** Serialize trained state so it can be stashed in $_SESSION */
    public function toArray(): array
    {
        return [
            'wordCounts' => $this->wordCounts,
            'classTotalWords' => $this->classTotalWords,
            'vocabulary' => $this->vocabulary,
        ];
    }

    /** Rebuild a trained model from session data */
    public static function fromArray(array $data, array $stopwords): NaiveBayes
    {
        $nb = new self($stopwords);
        $nb->wordCounts = $data['wordCounts'];
        $nb->classTotalWords = $data['classTotalWords'];
        $nb->vocabulary = $data['vocabulary'];
        return $nb;
    }
}
