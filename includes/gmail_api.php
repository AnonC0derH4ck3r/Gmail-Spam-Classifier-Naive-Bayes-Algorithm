<?php
/** Low-level authenticated GET to the Gmail REST API */
function gmail_curl_get(string $url, string $accessToken): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$accessToken}"]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ['code' => $httpCode, 'data' => json_decode($response, true) ?? []];
}

function gmail_list_messages(string $accessToken, string $label, int $maxResults = 50): array
{
    $url = "https://gmail.googleapis.com/gmail/v1/users/me/messages?labelIds={$label}&maxResults={$maxResults}";
    return gmail_curl_get($url, $accessToken);
}

function gmail_get_message(string $accessToken, string $id): array
{
    $url = "https://gmail.googleapis.com/gmail/v1/users/me/messages/{$id}?format=full";
    return gmail_curl_get($url, $accessToken);
}

/**
 * The Gmail API's profile endpoint returns the connected account's email
 * address. It's covered by the gmail.readonly scope we already request, so
 * this doesn't need any extra OAuth consent.
 */
function gmail_get_profile(string $accessToken): array
{
    $url = 'https://gmail.googleapis.com/gmail/v1/users/me/profile';
    return gmail_curl_get($url, $accessToken);
}

/**
 * Returns the connected Gmail address, fetching it once from the API and
 * caching it in the session so we don't call the profile endpoint on every
 * page load. Returns null if not connected or the lookup fails.
 */
function get_connected_email(): ?string
{
    if (!empty($_SESSION['gmail_email'])) {
        return $_SESSION['gmail_email'];
    }

    $accessToken = get_valid_access_token();
    if (!$accessToken) {
        return null;
    }

    $profile = gmail_get_profile($accessToken);
    $email = $profile['data']['emailAddress'] ?? null;
    if ($email) {
        $_SESSION['gmail_email'] = $email;
    }

    return $email;
}

/** Recursively pull the plain-text body out of Gmail's (often multi-part) MIME payload */
function extract_body(array $payload): string
{
    if (($payload['mimeType'] ?? '') === 'text/plain' && isset($payload['body']['data'])) {
        $b64 = strtr($payload['body']['data'], '-_', '+/');
        return base64_decode($b64) ?: '';
    }

    foreach ($payload['parts'] ?? [] as $part) {
        $text = extract_body($part);
        if ($text !== '') return $text;
    }

    return '';
}

function get_header(array $headers, string $name, string $default = ''): string
{
    foreach ($headers as $h) {
        if ($h['name'] === $name) return $h['value'];
    }
    return $default;
}

/** Exchange a refresh token for a new access token */
function refresh_access_token(string $refreshToken): array
{
    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'client_id' => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'refresh_token' => $refreshToken,
        'grant_type' => 'refresh_token',
    ]));
    $response = curl_exec($ch);
    curl_close($ch);
    return json_decode($response, true) ?? [];
}

/** Returns a valid (non-expired) access token from the session, refreshing if needed */
function get_valid_access_token(): ?string
{
    if (empty($_SESSION['access_token'])) return null;

    if (time() >= ($_SESSION['token_expires'] ?? 0)) {
        if (!empty($_SESSION['refresh_token'])) {
            $data = refresh_access_token($_SESSION['refresh_token']);
            if (isset($data['access_token'])) {
                $_SESSION['access_token'] = $data['access_token'];
                $_SESSION['token_expires'] = time() + ($data['expires_in'] ?? 3600);
            } else {
                return null; // refresh failed, needs re-login
            }
        } else {
            return null; // expired, no refresh token available
        }
    }

    return $_SESSION['access_token'];
}

/** Fetch emails from a Gmail label and extract subject/sender/body */
function fetch_emails(string $accessToken, string $label, int $maxResults = 50): array
{
    $list = gmail_list_messages($accessToken, $label, $maxResults);
    $emails = [];

    if ($list['code'] !== 200 || empty($list['data']['messages'])) {
        return $emails;
    }

    foreach ($list['data']['messages'] as $msg) {
        $full = gmail_get_message($accessToken, $msg['id']);
        if ($full['code'] !== 200) continue;

        $payload = $full['data']['payload'] ?? [];
        $headers = $payload['headers'] ?? [];
        $subject = get_header($headers, 'Subject', '(no subject)');
        $sender = get_header($headers, 'From', '(unknown sender)');
        $body = extract_body($payload);

        $emails[] = [
            'id' => $msg['id'],
            'subject' => $subject,
            'sender' => $sender,
            'body' => $body,
            'text' => "{$subject} {$body}",
        ];
    }

    return $emails;
}
