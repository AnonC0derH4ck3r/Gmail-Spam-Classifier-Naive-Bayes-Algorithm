const scanBtn = document.getElementById('scanBtn');
const checkBtn = document.getElementById('checkBtn');
const customBtn = document.getElementById('customBtn');
const app = document.getElementById('app');
const errorBox = document.getElementById('errorBox');
const datasetStatus = document.getElementById('datasetStatus');

const customModalOverlay = document.getElementById('customModalOverlay');
const customModalClose = document.getElementById('customModalClose');
const customForm = document.getElementById('customForm');
const customSubmitBtn = document.getElementById('customSubmitBtn');
const customResult = document.getElementById('customResult');
const customError = document.getElementById('customError');

const CHECK_COOLDOWN_SECONDS = 5;
const CHECK_BTN_DEFAULT_LABEL = 'Check latest emails';

function showError(msg) {
    errorBox.textContent = msg;
    errorBox.classList.remove('hidden');
}

function clearError() {
    errorBox.classList.add('hidden');
    errorBox.textContent = '';
}

function renderFeed(containerId, countId, entries) {
    const container = document.getElementById(containerId);
    const countEl = document.getElementById(countId);
    countEl.textContent = `(${entries.length})`;
    container.innerHTML = '';

    if (entries.length === 0) {
        container.innerHTML = '<p class="feed-empty">No emails in this group.</p>';
        return;
    }

    entries.forEach(e => {
        const div = document.createElement('div');
        div.className = 'feed-entry';
        div.innerHTML = `<span class="fe-subject">${escapeHtml(e.subject)}</span><span class="fe-sender">${escapeHtml(e.sender)}</span>`;
        container.appendChild(div);
    });
}

/** Renders the list of results from "Check latest emails" (one row per email, each with its own SPAM/NOT SPAM badge). */
function renderLatestList(results) {
    const container = document.getElementById('latestList');
    container.innerHTML = '';

    if (!results || results.length === 0) {
        container.innerHTML = '<p class="feed-empty">No emails found in Inbox.</p>';
        return;
    }

    results.forEach(r => {
        const row = document.createElement('div');
        row.className = 'latest-item';
        const badgeClass = r.prediction === 'SPAM' ? 'badge-spam' : 'badge-ham';
        row.innerHTML = `
            <div>
                <p class="latest-subject">${escapeHtml(r.subject)}</p>
                <p class="latest-sender">${escapeHtml(r.sender)}</p>
            </div>
            <span class="badge ${badgeClass}">${escapeHtml(r.prediction)}</span>
        `;
        container.appendChild(row);
    });
}

function escapeHtml(str) {
    const div = document.createElement('div');
    div.textContent = str ?? '';
    return div.innerHTML;
}

/** Updates the small "X legit / Y spam saved" note under the action buttons. */
function updateDatasetStatus(hamCount, spamCount, ready) {
    if (!datasetStatus) return;
    datasetStatus.textContent = ready
        ? `${hamCount} legit / ${spamCount} spam saved in the database so far — that's enough balanced data to check emails right away.`
        : `${hamCount} legit / ${spamCount} spam saved in the database so far — keep scanning to unlock automatic checks.`;
}

/**
 * Locks the Check button for a fixed cooldown window (rather than the
 * instant it's clicked) so the Gmail API isn't hammered by rapid clicks.
 * Runs regardless of whether the request succeeded, failed, or errored.
 */
function startCheckCooldown() {
    checkBtn.disabled = true;
    let secondsLeft = CHECK_COOLDOWN_SECONDS;
    checkBtn.textContent = `Wait ${secondsLeft}s…`;

    const tick = setInterval(() => {
        secondsLeft -= 1;
        if (secondsLeft > 0) {
            checkBtn.textContent = `Wait ${secondsLeft}s…`;
        } else {
            clearInterval(tick);
            checkBtn.disabled = false;
            checkBtn.textContent = CHECK_BTN_DEFAULT_LABEL;
        }
    }, 1000);
}

if (scanBtn) {
    scanBtn.addEventListener('click', async () => {
        clearError();
        scanBtn.disabled = true;
        scanBtn.textContent = 'Scanning inbox…';

        try {
            const res = await fetch('api/train.php');
            const data = await res.json();

            if (data.error) {
                showError(data.error);
                return;
            }

            document.getElementById('statHam').textContent = data.ham_count;
            document.getElementById('statSpam').textContent = data.spam_count;
            document.getElementById('statAccuracy').textContent = `${Math.round(data.accuracy * 100)}%`;

            if (typeof data.new_ham_count === 'number' && typeof data.new_spam_count === 'number') {
                console.log(`Scan added ${data.new_ham_count} inbox / ${data.new_spam_count} spam emails to the database (totals shown above are cumulative).`);
            }

            const ham = data.metrics['0'];
            const spam = data.metrics['1'];
            document.getElementById('hamPrecision').textContent = ham.precision;
            document.getElementById('hamRecall').textContent = ham.recall;
            document.getElementById('hamF1').textContent = ham.f1;
            document.getElementById('hamSupport').textContent = ham.support;
            document.getElementById('spamPrecision').textContent = spam.precision;
            document.getElementById('spamRecall').textContent = spam.recall;
            document.getElementById('spamF1').textContent = spam.f1;
            document.getElementById('spamSupport').textContent = spam.support;

            renderFeed('feedSpam', 'feedSpamCount', data.actual_spam);
            renderFeed('feedHam', 'feedHamCount', data.actual_ham);

            app.classList.remove('hidden');

            // Only unlock the check buttons once the database actually has
            // enough balanced data — a scan alone doesn't guarantee that.
            updateDatasetStatus(data.ham_count, data.spam_count, data.ready);
            if (data.ready) {
                checkBtn.disabled = false;
                checkBtn.textContent = CHECK_BTN_DEFAULT_LABEL;
                if (customBtn) customBtn.disabled = false;
            } else {
                checkBtn.disabled = true;
                if (customBtn) customBtn.disabled = true;
            }
        } catch (err) {
            showError('Something went wrong while scanning: ' + err.message);
        } finally {
            scanBtn.disabled = false;
            scanBtn.textContent = 'Scan & train model';
        }
    });
}

if (checkBtn) {
    checkBtn.addEventListener('click', async () => {
        clearError();
        checkBtn.disabled = true;
        checkBtn.textContent = 'Checking…';

        try {
            const res = await fetch('api/classify.php');
            const data = await res.json();

            if (data.error) {
                showError(data.error);
                return;
            }

            renderLatestList(data.results);

            // Reveal just the latest-email card — it lives outside #app now,
            // so it shows up even if the user never ran "Scan & train model"
            // this session (the model may have trained itself from the DB).
            document.getElementById('latestCard').classList.remove('hidden');

            if (typeof data.db_ham_count === 'number' && typeof data.db_spam_count === 'number') {
                document.getElementById('statHam').textContent = data.db_ham_count;
                document.getElementById('statSpam').textContent = data.db_spam_count;
                updateDatasetStatus(data.db_ham_count, data.db_spam_count, true);
            }
        } catch (err) {
            showError('Something went wrong while checking the latest emails: ' + err.message);
        } finally {
            // Always enforce the cooldown, whether the check succeeded, came
            // back with an error, or failed outright.
            startCheckCooldown();
        }
    });
}

// ------------------------------------------------------------------
// "Check custom" modal — lets the user hand-type From/To/Subject/Body and
// run it through the same trained model, no Gmail call involved.
// ------------------------------------------------------------------
function openCustomModal() {
    if (!customModalOverlay) return;
    customResult.classList.add('hidden');
    customError.classList.add('hidden');
    customModalOverlay.classList.remove('hidden');
    document.getElementById('customSubject').focus();
}

function closeCustomModal() {
    if (!customModalOverlay) return;
    customModalOverlay.classList.add('hidden');
}

if (customBtn) {
    customBtn.addEventListener('click', openCustomModal);
}

if (customModalClose) {
    customModalClose.addEventListener('click', closeCustomModal);
}

if (customModalOverlay) {
    // Clicking the dimmed backdrop (not the modal box itself) closes it
    customModalOverlay.addEventListener('click', (e) => {
        if (e.target === customModalOverlay) closeCustomModal();
    });
}

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && customModalOverlay && !customModalOverlay.classList.contains('hidden')) {
        closeCustomModal();
    }
});

if (customForm) {
    customForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        customError.classList.add('hidden');
        customResult.classList.add('hidden');
        customSubmitBtn.disabled = true;
        customSubmitBtn.textContent = 'Checking…';

        const payload = {
            from: document.getElementById('customFrom').value,
            to: document.getElementById('customTo').value,
            subject: document.getElementById('customSubject').value,
            body: document.getElementById('customBody').value,
        };

        try {
            const res = await fetch('api/classify_custom.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload),
            });
            const data = await res.json();

            if (data.error) {
                customError.textContent = data.error;
                customError.classList.remove('hidden');
                return;
            }

            document.getElementById('customResultSubject').textContent = data.subject || '(no subject)';
            document.getElementById('customResultSender').textContent = data.from || '(no sender given)';
            const badge = document.getElementById('customResultBadge');
            badge.textContent = data.prediction;
            badge.className = 'badge ' + (data.prediction === 'SPAM' ? 'badge-spam' : 'badge-ham');
            customResult.classList.remove('hidden');
        } catch (err) {
            customError.textContent = 'Something went wrong while checking this email: ' + err.message;
            customError.classList.remove('hidden');
        } finally {
            customSubmitBtn.disabled = false;
            customSubmitBtn.textContent = 'Check';
        }
    });
}
