<?php
// mailer.php - sends real email through Brevo's API when mail_config.php exists.
// send_email() returns true only when Brevo accepted the message, so the site
// knows whether it must fall back to "demo mode" (showing the code on screen).

function mailer_configured() {
    $cfg = @include __DIR__ . '/mail_config.php';
    return is_array($cfg) && !empty($cfg['api_key']) && !empty($cfg['from_email']);
}

function send_email($to, $subject, $text) {
    $cfg = @include __DIR__ . '/mail_config.php';
    if (!is_array($cfg) || empty($cfg['api_key']) || empty($cfg['from_email'])) {
        return false;
    }
    $payload = json_encode([
        'sender'      => ['name' => $cfg['from_name'] ?? 'Campus IT Help Desk', 'email' => $cfg['from_email']],
        'to'          => [['email' => $to]],
        'subject'     => $subject,
        'textContent' => $text,
    ]);
    $headers = ['accept: application/json', 'content-type: application/json', 'api-key: ' . $cfg['api_key']];
    $url = 'https://api.brevo.com/v3/smtp/email';

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
        ]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code >= 200 && $code < 300;
    }

    $ctx = stream_context_create(['http' => [
        'method' => 'POST', 'header' => implode("\r\n", $headers), 'content' => $payload,
        'timeout' => 8, 'ignore_errors' => true,
    ]]);
    @file_get_contents($url, false, $ctx);
    $status = $http_response_header[0] ?? '';
    return (bool)preg_match('~\s2\d\d\s~', $status);
}
