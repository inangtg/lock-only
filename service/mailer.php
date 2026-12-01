<?php

use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/../vendor/autoload.php';

function requiredMailSetting(string $name): string
{
    $value = getenv($name);
    if ($value === false || trim($value) === '') {
        throw new RuntimeException("Missing required environment variable: {$name}");
    }

    return trim($value);
}

function appBaseUrl(): string
{
    $configuredUrl = getenv('APP_BASE_URL');
    if ($configuredUrl !== false && trim($configuredUrl) !== '') {
        $configuredUrl = rtrim(trim($configuredUrl), '/');
        $configuredParts = parse_url($configuredUrl);

        if ($configuredParts === false || !isset($configuredParts['scheme'], $configuredParts['host']) ||
            !in_array(strtolower($configuredParts['scheme']), ['http', 'https'], true)) {
            throw new RuntimeException('APP_BASE_URL must be an absolute HTTP or HTTPS URL.');
        }

        $configuredHost = strtolower($configuredParts['host']);
        $usesLocalHost = in_array($configuredHost, ['localhost', '127.0.0.1', '::1'], true);
        if (!$usesLocalHost) {
            return $configuredUrl;
        }
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off');
    $forwardedProto = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';
    if (!$isHttps && is_string($forwardedProto)) {
        $forwardedProto = strtolower(trim(explode(',', $forwardedProto)[0]));
        $isHttps = $forwardedProto === 'https';
    }

    $scheme = $isHttps ? 'https' : 'http';
    $hostHeader = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $hostParts = parse_url('//' . $hostHeader);
    if ($hostParts === false || !isset($hostParts['host']) || $hostParts['host'] === '') {
        throw new RuntimeException('Could not determine the application host.');
    }

    $host = $hostParts['host'];
    $validHost = filter_var($host, FILTER_VALIDATE_IP);
    if ($validHost === false) {
        $validHost = filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME);
    }
    if ($validHost === false) {
        throw new RuntimeException('The application host header is invalid.');
    }

    $basePath = dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'));
    $basePath = str_replace('\\', '/', $basePath);
    $basePath = $basePath === '/' || $basePath === '.' ? '' : rtrim($basePath, '/');

    $port = isset($hostParts['port']) ? ':' . (int) $hostParts['port'] : '';
    $formattedHost = str_contains($host, ':') ? '[' . $host . ']' : $host;

    return $scheme . '://' . $formattedHost . $port . $basePath;
}

function sendVerificationEmail(string $email, string $username, string $verificationUrl): void
{
    $encryption = strtolower(requiredMailSetting('SMTP_ENCRYPTION'));
    if (!in_array($encryption, ['tls', 'ssl'], true)) {
        throw new RuntimeException('SMTP_ENCRYPTION must be either tls or ssl.');
    }

    $port = filter_var(requiredMailSetting('SMTP_PORT'), FILTER_VALIDATE_INT);
    if ($port === false || $port < 1 || $port > 65535) {
        throw new RuntimeException('SMTP_PORT must be a valid port number.');
    }

    $fromEmail = requiredMailSetting('SMTP_FROM_EMAIL');
    if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('SMTP_FROM_EMAIL must be a valid email address.');
    }

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $smtpHost = requiredMailSetting('SMTP_HOST');
    if (!filter_var($smtpHost, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) &&
        !filter_var($smtpHost, FILTER_VALIDATE_IP)) {
        throw new RuntimeException('SMTP_HOST must be a valid hostname or IP address.');
    }
    $mail->Host = $smtpHost;
    $mail->SMTPAuth = true;
    $mail->Username = requiredMailSetting('SMTP_USERNAME');
    $mail->Password = requiredMailSetting('SMTP_PASSWORD');
    $mail->Port = $port;
    $mail->SMTPSecure = $encryption === 'ssl'
        ? PHPMailer::ENCRYPTION_SMTPS
        : PHPMailer::ENCRYPTION_STARTTLS;
    $mail->CharSet = PHPMailer::CHARSET_UTF8;
    $mail->setFrom($fromEmail, getenv('SMTP_FROM_NAME') ?: 'eSWe Smart');
    $mail->addAddress($email, $username);
    $mail->isHTML(true);
    $mail->Subject = 'Verifikasi email eSWe Smart';

    $safeUsername = htmlspecialchars($username, ENT_QUOTES, 'UTF-8');
    $safeUrl = htmlspecialchars($verificationUrl, ENT_QUOTES, 'UTF-8');
    $mail->Body = "<p>Halo {$safeUsername},</p>"
        . "<p>Klik tautan berikut untuk memverifikasi alamat email Anda:</p>"
        . "<p><a href=\"{$safeUrl}\">Verifikasi email</a></p>"
        . '<p>Tautan ini berlaku selama 24 jam.</p>';
    $mail->AltBody = "Halo {$username},\n\n"
        . "Verifikasi email Anda dengan membuka tautan berikut:\n{$verificationUrl}\n\n"
        . 'Tautan ini berlaku selama 24 jam.';
    $mail->send();
}
