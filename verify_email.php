<?php
include __DIR__ . '/service/database.php';

$message = 'Tautan verifikasi tidak valid atau sudah kedaluwarsa.';
$isVerified = false;
$token = $_GET['token'] ?? '';

if (is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token)) {
    $tokenHash = hash('sha256', $token);

    try {
        $db->begin_transaction();
        $stmt = $db->prepare(
            'SELECT id FROM users WHERE verification_token_hash = ? AND verification_expires_at > UTC_TIMESTAMP() LIMIT 1 FOR UPDATE'
        );
        if ($stmt === false) {
            throw new RuntimeException('Could not prepare verification lookup.');
        }
        $stmt->bind_param('s', $tokenHash);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user !== null) {
            $userId = (int) $user['id'];
            $stmt = $db->prepare(
                'UPDATE users SET email_verified = 1, verification_token_hash = NULL, verification_expires_at = NULL WHERE id = ?'
            );
            if ($stmt === false) {
                throw new RuntimeException('Could not prepare account verification.');
            }
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $stmt->close();
            $db->commit();
            $message = 'Email berhasil diverifikasi. Anda sekarang dapat login.';
            $isVerified = true;
        } else {
            $db->rollback();
        }
    } catch (Throwable $error) {
        $db->rollback();
        error_log('Email verification failed: ' . $error->getMessage());
        $message = 'Verifikasi gagal diproses. Silakan coba lagi nanti.';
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
    <title>Verifikasi Email - eSWe Smart</title>
    <link rel="stylesheet" href="style/liquid-glass.css">
</head>
<body>
    <div class="navbar">
        <h1><a href="index.html" class="brand">eSWe Smart</a></h1>
    </div>
    <div class="main-content">
        <div class="login-container">
            <h2>Verifikasi Email</h2>
            <p style="color: <?= $isVerified ? 'green' : 'red' ?>; text-align: center; font-weight: bold;">
                <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
            </p>
            <p style="text-align: center; margin-top: 15px;"><a href="login.php">Ke halaman login</a></p>
        </div>
    </div>
</body>
</html>
