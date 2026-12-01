<?php
include __DIR__ . '/service/database.php';
require_once __DIR__ . '/service/mailer.php';

$registerMessage = '';
$messageIsError = false;

if (isset($_POST['register'])) {
    $usernameInput = $_POST['username'] ?? '';
    $emailInput = $_POST['email'] ?? '';
    $passwordInput = $_POST['password'] ?? '';
    $phoneInput = $_POST['phone'] ?? '';
    $addressInput = $_POST['address'] ?? '';
    $username = is_string($usernameInput) ? trim($usernameInput) : '';
    $email = is_string($emailInput) ? trim($emailInput) : '';
    $password = is_string($passwordInput) ? trim($passwordInput) : '';
    $phone = is_string($phoneInput) ? trim($phoneInput) : '';
    $address = is_string($addressInput) ? trim($addressInput) : '';

    if ($username === '' || $email === '' || $password === '' || $phone === '' || $address === '') {
        $registerMessage = 'Semua kolom wajib diisi.';
        $messageIsError = true;
    } elseif (mb_strlen($username, 'UTF-8') > 20 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        mb_strlen($email, 'UTF-8') > 50 || mb_strlen($phone, 'UTF-8') > 20 ||
        mb_strlen($address, 'UTF-8') > 100 || mb_strlen($password, 'UTF-8') < 8) {
        $registerMessage = 'Periksa kembali data. Password minimal 8 karakter.';
        $messageIsError = true;
    } else {
        $verificationToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $verificationToken);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + 86400);
        $userId = null;
        $shouldSendEmail = false;
        $transactionOpen = false;

        try {
            $db->begin_transaction();
            $transactionOpen = true;

            $stmt = $db->prepare(
                'SELECT id, username, email, email_verified FROM users WHERE username = ? OR email = ? LIMIT 1'
            );
            if ($stmt === false) {
                throw new RuntimeException('Could not prepare account lookup.');
            }
            $stmt->bind_param('ss', $username, $email);
            $stmt->execute();
            $existingUser = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($existingUser !== null) {
                if ((int) $existingUser['email_verified'] === 0 &&
                    $existingUser['username'] === $username &&
                    strcasecmp($existingUser['email'], $email) === 0) {
                    $userId = (int) $existingUser['id'];
                    $stmt = $db->prepare(
                        'UPDATE users SET verification_token_hash = ?, verification_expires_at = ? WHERE id = ?'
                    );
                    if ($stmt === false) {
                        throw new RuntimeException('Could not prepare verification token update.');
                    }
                    $stmt->bind_param('ssi', $tokenHash, $expiresAt, $userId);
                    $stmt->execute();
                    $stmt->close();
                    $shouldSendEmail = true;
                } else {
                    $db->rollback();
                    $transactionOpen = false;
                    $registerMessage = 'Username atau email sudah digunakan.';
                    $messageIsError = true;
                }
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $db->prepare(
                    'INSERT INTO users (username, password, email, nomor_hp, alamat, email_verified, verification_token_hash, verification_expires_at) '
                    . 'VALUES (?, ?, ?, ?, ?, 0, ?, ?)'
                );
                if ($stmt === false) {
                    throw new RuntimeException('Could not prepare account creation.');
                }
                $stmt->bind_param('sssssss', $username, $passwordHash, $email, $phone, $address, $tokenHash, $expiresAt);
                $stmt->execute();
                $userId = (int) $db->insert_id;
                $stmt->close();
                $shouldSendEmail = true;
            }

            if ($shouldSendEmail) {
                $db->commit();
                $transactionOpen = false;
                $verificationUrl = appBaseUrl() . '/verify_email.php?token=' . rawurlencode($verificationToken);
                sendVerificationEmail($email, $username, $verificationUrl);
                $registerMessage = 'Tautan verifikasi telah dikirim. Silakan cek email Anda.';
            }
        } catch (Throwable $error) {
            if ($transactionOpen) {
                $db->rollback();
            }
            error_log('Registration or verification email failed: ' . $error->getMessage());
            $registerMessage = $userId === null
                ? 'Pendaftaran gagal. Silakan coba lagi.'
                : 'Akun tersimpan, tetapi email verifikasi gagal dikirim. Periksa konfigurasi SMTP lalu kirim ulang formulir ini.';
            $messageIsError = true;
        }
    }
}

$db->close();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <link rel="stylesheet" href="akun.css">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar - eSWe Smart</title>
    <link rel="stylesheet" href="style/liquid-glass.css">
</head>
<body>
    <div class="navbar">
        <h1><a href="index.html" class="brand">eSWe Smart</a></h1>
    </div>
    <div class="main-content">
        <div class="login-container">
            <h2>Daftar Akun</h2>
            <?php if ($registerMessage !== ''): ?>
                <p style="color: <?= $messageIsError ? 'red' : 'green' ?>; text-align: center; font-weight: bold;">
                    <?= htmlspecialchars($registerMessage, ENT_QUOTES, 'UTF-8') ?>
                </p>
            <?php endif; ?>
            <form action="register.php" method="POST">
                <div class="input-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" maxlength="20" required>
                </div>
                <div class="input-group">
                    <label for="password">Password (minimal 8 karakter)</label>
                    <input type="password" id="password" name="password" minlength="8" required>
                </div>
                <div class="input-group">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" maxlength="50" required>
                </div>
                <div class="input-group">
                    <label for="phone">Telepon</label>
                    <input type="text" id="phone" name="phone" maxlength="20" required>
                </div>
                <div class="input-group">
                    <label for="address">Alamat</label>
                    <textarea id="address" name="address" maxlength="100" rows="3" required></textarea>
                </div>
                <button type="submit" name="register">Daftar</button>
            </form>
            <p style="text-align: center; margin-top: 15px;">Sudah punya akun? <a href="login.php">Login</a></p>
        </div>
    </div>
</body>
</html>
