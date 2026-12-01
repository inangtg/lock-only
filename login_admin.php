<?php
include __DIR__ . "/service/database.php"; 
session_start();
$loginmsg = "";


if (isset($_SESSION["admin_logged_in"]) && $_SESSION["admin_logged_in"] === true) {
    header("location: admin.php"); 
    exit(); 
}




if (isset($_POST['login'])) {
   
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    // 2. Gunakan Prepared Statements untuk menghindari SQL Injection
    $stmt = $db->prepare("SELECT * FROM admins WHERE username = ?");

    // Periksa apakah prepared statement berhasil dibuat
    if ($stmt === false) {
        $loginmsg = "Error saat menyiapkan query: " . $db->error;
    } else {
        // "s" menunjukkan bahwa kita mengikat satu parameter string (username)
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $data = $result->fetch_assoc();
            $stored_hash = $data["password"];

            // 3. Memverifikasi password yang dimasukkan dengan hash yang tersimpan
            if (password_verify($password, $stored_hash)) {
                // Login admin sukses
                $_SESSION["admin_username"] = $data["username"];
                $_SESSION["admin_logged_in"] = true; // Set ini ke true untuk menandai admin sudah login
                header("location: admin.php"); // Arahkan ke halaman admin setelah login sukses
                exit(); 
            } else {
                // Password tidak cocok
                $loginmsg = "Aduh, password salah, kasihan haha, coba lagi! ";
            }
        } else {
            // Username tidak ditemukan di database
            $loginmsg = "Username admin tidak ditemukan.";
        }
        $stmt->close();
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
    <title>eSWe Smart - Login Admin</title>
    <link rel="stylesheet" href="style/liquid-glass.css">
</head>
<body>
    <div class="navbar">
        <h1><a href="#" class="brand">eSWe Smart</a></h1>
    </div>

    <div class="main-content">
        <div class="login-container">
            <h2>Login Admin</h2>
            <?php if (!empty($loginmsg)): ?>
                <p style="color: red; text-align: center; font-weight: bold;"><?php echo $loginmsg; ?></p>
            <?php endif; ?>
            <form action="login_admin.php" method="POST">
                <div class="input-group">
                    <label for="username">Username</label>
                    <input type="text" name="username" placeholder="Username" required>
                </div>
                <div class="input-group">
                    <label for="password">Password</label>
                    <input type="password" name="password" placeholder="Password" required>
                </div>
                <button type="submit" name="login">Login</button>
            </form>
        </div>
    </div>
</body>
</html>