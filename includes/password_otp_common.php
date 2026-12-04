<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
function otpEsc($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function otpCsrf(): string {
    if (empty($_SESSION['otp_csrf'])) $_SESSION['otp_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['otp_csrf'];
}
function otpGmailRequest(string $url, string $body, array $headers): array {
    $ch = curl_init($url);
    $response = '';
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => $headers, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 20, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_WRITEFUNCTION => static function($ch, string $chunk) use (&$response): int {
            if (strlen($response) + strlen($chunk) > 65536) return 0;
            $response .= $chunk;
            return strlen($chunk);
        },
    ]);
    $ok = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($ok === false || $status < 200 || $status >= 300) {
        throw new RuntimeException('OTP mail service unavailable (HTTP '.$status.')');
    }
    return json_decode($response, true, 512, JSON_THROW_ON_ERROR);
}
function otpSend(string $email, string $name, string $code): void {
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $email) || !preg_match('/^[0-9]{6}$/D', $code)) {
        throw new InvalidArgumentException('Invalid OTP message');
    }
    $params = [
        'grant_type' => 'refresh_token',
        'client_id' => getenv('GMAIL_CLIENT_ID'),
        'client_secret' => getenv('GMAIL_CLIENT_SECRET'),
        'refresh_token' => getenv('GMAIL_REFRESH_TOKEN'),
    ];
    foreach ($params as $value) {
        if (!$value) throw new RuntimeException('OTP Gmail authorization missing');
    }
    $token = otpGmailRequest('https://oauth2.googleapis.com/token', http_build_query($params), ['Content-Type: application/x-www-form-urlencoded']);
    if (empty($token['access_token'])) throw new RuntimeException('OTP mail authorization unavailable');
    $message = implode("\r\n", [
        'From: VR Pathlabs <vrpathlabs.official@gmail.com>',
        'To: '.$email,
        'Subject: Your VR Pathlabs password reset OTP',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 7bit',
        '',
        'Your VR Pathlabs password reset OTP is: '.$code,
        '',
        'It expires in 5 minutes. Never share this code.',
        'If you did not request this, ignore this email.',
    ]);
    $raw = rtrim(strtr(base64_encode($message), '+/', '-_'), '=');
    $sent = otpGmailRequest('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', json_encode(['raw' => $raw], JSON_THROW_ON_ERROR), [
        'Authorization: Bearer '.$token['access_token'], 'Content-Type: application/json',
    ]);
    if (empty($sent['id'])) throw new RuntimeException('OTP send not confirmed');
}
