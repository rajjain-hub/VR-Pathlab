<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
function otpEsc($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function otpCsrf(): string {
    if (empty($_SESSION['otp_csrf'])) $_SESSION['otp_csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['otp_csrf'];
}
function otpSend(string $email, string $name, string $code): void {
    $configPath = __DIR__ . '/password_reset_config.php';
    $autoload = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($configPath) || !is_file($autoload)) throw new RuntimeException('SMTP config or PHPMailer missing');
    $cfg = require $configPath;
    require_once $autoload;
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = (string)$cfg['smtp_host'];
    $mail->SMTPAuth = true;
    $mail->Username = (string)$cfg['smtp_username'];
    $mail->Password = (string)$cfg['smtp_app_password'];
    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int)$cfg['smtp_port'];
    $mail->CharSet = 'UTF-8';
    $mail->Timeout = 15;
    $mail->setFrom((string)$cfg['mail_from'], (string)$cfg['mail_from_name']);
    $mail->addAddress($email, $name);
    $mail->Subject = 'Your VR Pathlabs password reset OTP';
    $mail->Body = "Your VR Pathlabs password reset OTP is: {$code}\n\nIt expires in 5 minutes. Never share this code. If you did not request this, ignore this email.";
    $mail->send();
}
