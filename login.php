<?php
session_start();
include __DIR__ . "/service/database.php"; 

$loginmsg = "";

if (isset($_SESSION["is_logged_in"]) && $_SESSION["is_logged_in"] === true){
    header("location:lock.php"); 
    exit(); 
}

if(isset($_POST['login'])){

    $username = trim($_POST['username']);
    $password = trim($_POST['password']);
    
    // Pengecekan sederhana agar tidak memproses jika input kosong
    if (empty($username) || empty($password)) {
        $loginmsg = "Username dan password tidak boleh kosong.";
        // Lanjutkan untuk menampilkan formulir lagi
    } else {
        
        // Prepared statement untuk mencegah SQL Injection
        $stmt = $db->prepare("SELECT id, username, password, email, email_verified FROM users WHERE username = ?");

        if ($stmt === false) {
            $loginmsg = "Error saat menyiapkan query: " . $db->error;
        } else {
            
            $stmt->bind_param("s", $username);
            $stmt->execute();
            
            $result = $stmt->get_result();

            if ($result->num_rows > 0) {
                $data = $result->fetch_assoc();
                $stored_hash = $data["password"];

                if (password_verify($password, $stored_hash)) {
                    if ((int) $data["email_verified"] !== 1) {
                        $loginmsg = "Verifikasi email Anda sebelum login.";
                    } else {
                        $_SESSION["user_username"] = $data["username"];
                        $_SESSION["user_id"] = $data["id"];
                        $_SESSION["email"] = $data["email"];
                        $_SESSION["is_logged_in"] = true;

                        header("location:lock.php");
                        exit();
                    }
                } else {
                    $loginmsg = "Aduh, password salah, coba lagi!";
                }
            } else {
                // Username tidak ditemukan di database
                $loginmsg = "Username tidak ditemukan.";
            }
            $stmt->close(); 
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
    <title>Login - eSWe Smart</title>
    <link rel="stylesheet" href="style/liquid-glass.css">
</head>
<body>
    <div class="navbar">
        <h1><a href="index.html" class="brand">eSWe Smart</a></h1>
    </div>

    <div class="main-content">
        <div class="login-container">
            <h2>Login</h2>
            <?php if (!empty($loginmsg)):?>
                <p style="color:red; text-align: center; font-weight: bold;"><?php echo htmlspecialchars($loginmsg, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif;?>
            <form action="login.php" method="POST">
                <div class="input-group">
                    <label for="username">Username</label>
                    <input type="text" name="username" placeholder="Username" required>
                </div>
                <div class="input-group">
                    <label for="password">Password</label>
                    <input type="password" name="password" placeholder="Password" required>
                </div>
                <button type="submit" name ="login" >Login</button>
            </form>
            <p style="text-align: center; margin-top: 15px;">Belum punya akun? <a href="register.php">Daftar di sini</a></p>
        </div>
    </div>
</body>
</html>