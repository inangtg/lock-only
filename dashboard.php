<?php

session_start();
include __DIR__ . "/service/database.php";


if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit();
}

$success_message = '';
$error_message = '';


if (isset($_GET['msg'])) {
    $success_message = htmlspecialchars($_GET['msg']);
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $current_password = trim($_POST['current_password']);
    $new_password = trim($_POST['new_password']);
    $confirm_password = trim($_POST['confirm_password']);
    $admin_username = $_SESSION["admin_username"];

    // Ambil hash password lama dari database
    $stmt = $db->prepare("SELECT password FROM admins WHERE username = ?");
    $stmt->bind_param("s", $admin_username);
    $stmt->execute();
    $result = $stmt->get_result();
    $admin_data = $result->fetch_assoc();
    $stmt->close();

    // Validasi sandi
    if (password_verify($current_password, $admin_data['password'])) {
        if ($new_password === $confirm_password) {
            if (strlen($new_password) >= 6) {
                $new_hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $update_stmt = $db->prepare("UPDATE admins SET password = ? WHERE username = ?");
                $update_stmt->bind_param("ss", $new_hashed_password, $admin_username);
                if ($update_stmt->execute()) {
                    $success_message = "Sandi berhasil diubah!";
                } else {
                    $error_message = "Gagal mengubah sandi: " . $db->error;
                }
                $update_stmt->close();
            } else {
                $error_message = "Sandi baru minimal 6 karakter.";
            }
        } else {
            $error_message = "Sandi baru dan konfirmasi sandi tidak cocok.";
        }
    } else {
        $error_message = "Sandi lama salah.";
    }
}


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_devices'])) {
    $sql = "DELETE FROM rooms";
    if ($db->query($sql) === TRUE) {
        $success_message = "Semua data perangkat berhasil direset!";
    } else {
        $error_message = "Gagal mereset data perangkat: " . $db->error;
    }
}

// --- PROSES RESET USER (MENGHAPUS SEMUA PENGGUNA) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_users'])) {
    $sql = "DELETE FROM users";
    if ($db->query($sql) === TRUE) {
        $success_message = "Semua data pengguna berhasil direset!";
    } else {
        $error_message = "Gagal mereset data pengguna: " . $db->error;
    }
}
$db->close();


if(isset($_POST['logout'])){
    session_unset();
    session_destroy();
    header("Location: login_admin.php"); 
    exit(); 
}

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>eSWe smart - Dashboard Admin</title>
    <link rel="stylesheet" href="az.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        .container1 {
            width: calc(100% - 160px - 40px);
            background-color: #ffffff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 0 10px rgb(8, 103, 228);
            max-width: 2560px;
            margin-left: 160px;
            margin-top: calc(75px + 20px); /* tinggi header (75px) + jarak tambahan (20px) */
        }


        .container {
            max-width: 2560px;
            margin: 20px auto;
            margin-left: 160px;
            padding: 20px;
            background: #f8fafc;
            border-radius: 10px;
        }
        .container h1, p {
            color: #000;
        }
        .action-form {
            background: #8ba6df62;
            padding: 15px;
            border-radius: 6px;
            margin-top: 20px;
            border: 1px solid #eee;
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        .action-form button {
            padding: 12px 15px;
            border: none;
            border-radius: 5px;
            color: white;
            cursor: pointer;
            font-size: 16px;
            width: 100%;
        }
        .action-form input[type="password"] {
            width: calc(100% - 22px);
            padding: 10px;
            margin-bottom: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
        }
        .btn-update { background-color: #007bff; }
        .btn-update:hover { background-color: #0056b3; }
        .btn-reset-data {  background-color: #dc3545; }
        .btn-reset-data:hover { background-color: #c82333; }
        .btn-reset-users { background-color: #dc3545; }
        .btn-reset-users:hover { background-color: #c82333; }
        .error-message {
            color: red;
            background-color: #ffebe8;
            padding: 10px;
            border: 1px solid red;
            border-radius: 4px;
        }
        .success-message {
            color: green;
            background-color: #e8ffe8;
            padding: 10px;
            border: 1px solid green;
            border-radius: 4px;
        }

     @media screen and (max-width: 425px) {
    .container {
        margin: 10px;
        margin-left: 10px; 
        padding: 10px;
    }

    .container h1 {
        text-align: center;
        margin-bottom: 20px;
    }
    }
    </style>
    <link rel="stylesheet" href="style/liquid-glass.css">
</head>
<body>
    <div class="top-section">
            <div class="header">
                <div class="left-header">
                    <div class="nav">
                        <button class="open-sidebar-btn" onclick="openNav()">&#9776;</button>
                    </div>
                    <h1>eSWe Smart</h1>
                </div>
                <form action="logout_admin.php" method="POST" class="logout-form">
                <button type="submit" name="logout">Logout</button>
            </form>
            </div>
        </div>

            <div class="isi">
            <a href="javascript:void(0)" class="close-sidebar-btn" onclick="closeNav()">&times;</a>
            <div class="kon">
            <ul>
                <h3>
                    <li>
                    <a href="dashboard.php">
                    <i class="fa-solid fa-house"></i>
                        <br><span>Dashboard</span>
                    </a>
                    </li>
                    <li>
                        <a href="admin.php">
                        <i class="fa-solid fa-server"></i>
                            <br><span>Update Data</span>
                        </a>
                    </li>
                    <li>
                        <a href="update_user.php">
                            <i class="fa-solid fa-user"></i>
                            <br><span>Update User</span>
                        </a>
                    </li>
                </h3>
            </ul>
        </div>
    </div>
            
    <div class="container1">
        <h1>Dashboard Admin</h1>
        <p>Selamat datang, **<?php echo htmlspecialchars($_SESSION["admin_username"]); ?>**.</p>
        
        <?php
        if (!empty($error_message)) {
            echo "<div class='error-message'>" . nl2br($error_message) . "</div>";
        }
        if (!empty($success_message)) {
            echo "<div class='success-message'>" . nl2br($success_message) . "</div>";
        }
        ?>
    </div>

    <div class="container">
        <h2>Ubah Sandi Admin</h2>
        <form class="action-form" method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
            <label for="current_password">Sandi Lama:</label>
            <input type="password" id="current_password" name="current_password" required>
            
            <label for="new_password">Sandi Baru:</label>
            <input type="password" id="new_password" name="new_password" required>
            
            <label for="confirm_password">Konfirmasi Sandi Baru:</label>
            <input type="password" id="confirm_password" name="confirm_password" required>

            <button type="submit" name="change_password" class="btn-update">Ubah Sandi</button>
        </form>
    </div>

    <div class="container">
        <h2>Reset Data Perangkat</h2>
        
        <form class="action-form" method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" onsubmit="return confirm('Apakah Anda yakin ingin mereset SEMUA DATA perangkat? Tindakan ini tidak dapat dibatalkan.');">
            <button type="submit" name="reset_devices" class="btn-reset-data">Reset Semua Data</button>
        </form>
    </div>
    <div class="container">
        <h2>Reset Data pengguna</h2>

         
        <form class="action-form" method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" onsubmit="return confirm('Apakah Anda yakin ingin mereset SEMUA DATA pengguna? Tindakan ini tidak dapat dibatalkan.');">
            <button type="submit" name="reset_users" class="btn-reset-users">Reset Semua Data
    </div>

    <script>
        function openNav() {
            document.querySelector(".isi").style.width = "250px";
            document.querySelector(".main-content").style.marginLeft = "250px";
        }

        function closeNav() {
            document.querySelector(".isi").style.width = "0";
            document.querySelector(".main-content").style.marginLeft = "0";
        }
    </script>
</body>
</html>