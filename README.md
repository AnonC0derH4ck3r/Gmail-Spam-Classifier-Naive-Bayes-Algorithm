# Inbox Scanner — Gmail Spam Classifier (PHP + HTML/CSS/JS)

A web version of the Python Gmail spam classifier. Same idea: connect your
Gmail account, it reads your Inbox (not spam) and Spam folder (spam) as
labeled training data, trains a Naive Bayes model in the browser session,
and lets you check new emails.

## Stack
- **Frontend:** HTML, CSS, vanilla JS (fetch calls to the PHP backend)
- **Backend:** PHP (no frameworks, no Composer needed)
- **Storage:** MySQL/MariaDB via `mysqli` (`includes/Database.php`) — the same local server phpMyAdmin (`http://localhost/phpmyadmin/`) manages. The `inbox_scanner` database and its `emails` table are created automatically the first time the app runs, so there's nothing to set up by hand beyond having the server running.
- **ML:** Multinomial Naive Bayes, written from scratch in PHP (`includes/NaiveBayes.php`) — there's no scikit-learn for PHP, so this reimplements the same word-counting/probability logic manually.
- **Gmail access:** raw cURL calls to the Gmail REST API + Google's OAuth 2.0 endpoints (no google-api-php-client library required).

### Requirements
- The `mysqli` PHP extension (bundled with most PHP installs, including XAMPP/WAMP/MAMP).
- A running local MySQL/MariaDB server — e.g. start MySQL from the XAMPP/WAMP control panel, or `sudo service mysql start` on Linux. You can confirm it's up by visiting `http://localhost/phpmyadmin/`.
- The MySQL user in `includes/config.php` needs permission to `CREATE DATABASE`. The defaults (`root` / no password) match a stock XAMPP/WAMP install.

## One-time setup

### 1. Google Cloud credentials
1. Go to https://console.cloud.google.com/ → create/select a project.
2. **APIs & Services → Library** → enable **Gmail API**.
3. **APIs & Services → OAuth consent screen** (now called "Google Auth Platform") → set up as **External**, add your own email under **Test users** (Audience tab).
4. **APIs & Services → Credentials → Create Credentials → OAuth Client ID** → Application type: **Web application**.
5. Under **Authorized redirect URIs**, add exactly:
   `http://localhost/gmail_spam_classifier/oauth/callback.php`
   (change host/port to match wherever you actually run this)
6. Copy the **Client ID** and **Client Secret**.

### 2. Configure the app
Open `includes/config.php` and fill in your Google credentials:
```php
define('GOOGLE_CLIENT_ID', 'YOUR_CLIENT_ID.apps.googleusercontent.com');
define('GOOGLE_CLIENT_SECRET', 'YOUR_CLIENT_SECRET');
define('GOOGLE_REDIRECT_URI', 'http://localhost/gmail_spam_classifier/oauth/callback.php');
```
The MySQL connection settings are in the same file — the defaults already match a stock XAMPP/WAMP setup, so you usually don't need to touch these unless your setup differs:
```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'inbox_scanner');
define('DB_PORT', 3306);
```

### 3. Make sure MySQL is running
Start MySQL from your XAMPP/WAMP/MAMP control panel (or `sudo service mysql start`), then confirm it's reachable at `http://localhost/phpmyadmin/`. You don't need to create the `inbox_scanner` database yourself — the app creates it (and the `emails` table) automatically the first time it connects. If you'd rather watch it happen, refresh phpMyAdmin after your first scan and you'll see the database and table appear there.

### 4. Run it
No Composer, no npm — just PHP's built-in server:
```bash
php -S localhost:80
```
Then open **http://localhost/spam_classifier/** in your browser.

## How to use
1. Click **Connect Gmail to begin** → log in with Google → approve access. Your Gmail address (the part before `@gmail.com`) then shows in the top-right navbar so you always know which account is connected.
2. Click **Scan & train model**:
   - It pulls up to 50 Inbox + 50 Spam emails from Gmail.
   - Each one is **saved to the `inbox_scanner` MySQL database** (visible in phpMyAdmin) — Inbox emails are stored labeled `ham` (Legit), Spam emails labeled `spam`. Re-scanning updates existing rows and adds any new emails; nothing is duplicated (matched by Gmail's message id).
   - The model is then **trained on everything currently in the database**, not just this scan's results — so accuracy tends to improve the more times you scan.
   - Shows accuracy + classification report + the actual/predicted subject lists (red = spam, green = not spam).
3. **Check latest emails** classifies your `LATEST_CHECK_COUNT` (10 by default, tune between 5–10 in `includes/config.php`) most recent inbox messages live, showing a SPAM/NOT SPAM badge next to each one.
   - It's **automatically enabled** as soon as the database holds enough balanced training data — at least `MIN_TRAINING_TOTAL` (50) emails total, with the smaller class making up at least `MIN_TRAINING_RATIO` (40%) of it (e.g. 25:25, or reasonably close like 22:28). You don't need to click "Scan & train model" yourself first — if a previous session already built up enough data, a brand-new login can use it immediately. Both constants live at the top of `includes/Trainer.php`.
   - If no model is cached in your session yet, it trains one on the spot from what's already in the database before classifying.
   - Each click is followed by a **5-second cooldown** (the button shows a countdown and stays disabled) to avoid hammering the Gmail API with rapid repeat clicks.
   - Each checked email is also saved to the database (as `ham`/Legit, since it's from the Inbox) along with the model's prediction.
4. **Check custom** opens a popup where you can type in your own **From**, **To**, **Subject**, and **Body** — no real email or Gmail call involved — and classifies it with the same trained model. It's gated behind the same balanced-data requirement as "Check latest emails," since it also needs a trained model. Custom entries are **not** saved to the database (there's no real folder to treat as ground truth for them, so storing them would pollute the training data).

## Folder structure
```
index.php                    → main dashboard page
assets/style.css              → dark console-style UI, modal, red/green semantics
assets/script.js               → fetch() calls to the PHP API + DOM rendering + modal logic
oauth/start.php                → redirects to Google's login screen
oauth/callback.php             → exchanges auth code for access/refresh tokens, caches the connected email
oauth/logout.php               → clears the session
api/train.php                  → fetches emails, stores them in the DB, trains on DB contents, returns JSON
api/classify.php                → classifies the latest LATEST_CHECK_COUNT inbox emails (self-trains from DB if needed), stores them too
api/classify_custom.php         → classifies a hand-entered From/To/Subject/Body email — no Gmail call, not persisted
includes/config.php            → your Google + MySQL credentials, LATEST_CHECK_COUNT
includes/Database.php          → mysqli storage layer — auto-creates the DB + table
includes/NaiveBayes.php        → the ML model, written from scratch
includes/Trainer.php           → shared training helpers + the "is there enough balanced data yet" check
includes/gmail_api.php         → Gmail REST API + OAuth token helpers, incl. fetching the connected email address
includes/Utils.php             → stopwords list, train/test split, metrics
```

## Data model
Every scanned email is stored in a single `emails` table inside the `inbox_scanner` database (browsable via phpMyAdmin):

| column          | meaning                                                             |
|------------------|----------------------------------------------------------------------|
| `gmail_id`       | Gmail's message id (unique — used to avoid re-inserting duplicates) |
| `subject` / `sender` / `body` | the email content                                       |
| `label`          | `ham` (Legit, from Inbox) or `spam` (from Spam folder) — the ground-truth training label |
| `source_folder`  | which Gmail folder it was pulled from (`INBOX` / `SPAM`)             |
| `predicted`      | the model's live prediction, filled in for emails checked via "Check latest emails" |
| `fetched_at`     | timestamp of when it was first stored                                |

## Known limitations (same as the Python version)
- Model quality depends on how many real spam emails are in your Spam folder — very few examples means weak predictions.
- Learns to imitate Gmail's own spam filter (folder = label), not to catch things Gmail already misses.
- The database lives on your local MySQL server — drop the `inbox_scanner` database in phpMyAdmin (or `DROP DATABASE inbox_scanner;`) if you want to reset stored history and start fresh.
