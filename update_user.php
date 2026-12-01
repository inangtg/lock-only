<?php

include __DIR__ . "/service/database.php";
session_start();

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit();
}

if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = ""; 
$users = []; 
$edit_user_data = null; 




if (isset($_POST['add_user'])) {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);
    $confirm_password = trim($_POST['confirm_password']);

    // Validasi input
    if (empty($username) || empty($password) || empty($confirm_password)) {
        $message = "Username, kata sandi, dan konfirmasi kata sandi tidak boleh kosong.";
    } elseif ($password !== $confirm_password) {
        $message = "Kata sandi dan konfirmasi kata sandi tidak cocok.";
    } else {
        // Cek apakah username sudah ada
        $check_stmt = $db->prepare("SELECT username FROM users WHERE username = ?");
        if ($check_stmt) {
            $check_stmt->bind_param("s", $username);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            if ($check_result->num_rows > 0) {
                $message = "Username **" . htmlspecialchars($username) . "** sudah ada. Mohon gunakan username lain.";
            } else {
                // Hash kata sandi sebelum disimpan!
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                // Masukkan pengguna baru ke database
                $insert_stmt = $db->prepare("INSERT INTO users (username, password) VALUES (?, ?)");
                if ($insert_stmt) {
                    $insert_stmt->bind_param("ss", $username, $hashed_password);
                    if ($insert_stmt->execute()) {
                        $message = "Pengguna **" . htmlspecialchars($username) . "** berhasil ditambahkan!";
                        unset($_POST['username'], $_POST['password'], $_POST['confirm_password']);
                    } else {
                        $message = "Error menambahkan pengguna: " . $insert_stmt->error;
                    }
                    $insert_stmt->close();
                } else {
                    $message = "Error menyiapkan pernyataan penambahan: " . $db->error;
                }
            }
            $check_stmt->close();
        } else {
            $message = "Error menyiapkan pernyataan cek username: " . $db->error;
        }
    }
}

// --- Tangani pengiriman form edit pengguna ---
if (isset($_POST['update_user'])) {
    $original_username = trim($_POST['original_username']);
    $new_username = trim($_POST['new_username']);
    $new_password = trim($_POST['new_password']);
    $confirm_new_password = trim($_POST['confirm_new_password']);

    // Validasi input
    if (empty($original_username) || empty($new_username) || empty($new_password) || empty($confirm_new_password)) {
        $message = "Username baru, kata sandi baru, dan konfirmasi kata sandi baru tidak boleh kosong.";
    } elseif ($new_password !== $confirm_new_password) {
        $message = "Kata sandi baru dan konfirmasi kata sandi baru tidak cocok.";
    } else {
        // Cek apakah username baru sudah ada dan bukan username lama itu sendiri
        if ($new_username !== $original_username) {
            $check_stmt = $db->prepare("SELECT username FROM users WHERE username = ?");
            if ($check_stmt) {
                $check_stmt->bind_param("s", $new_username);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                if ($check_result->num_rows > 0) {
                    $message = "Username **" . htmlspecialchars($new_username) . "** sudah ada. Mohon gunakan username lain.";
                    $check_stmt->close();
                    $edit_user_data = ['username' => $original_username, 'password' => ''];
                    goto end_update_logic;
                }
                $check_stmt->close();
            } else {
                $message = "Error menyiapkan pernyataan cek username: " . $db->error;
                goto end_update_logic;
            }
        }

        // Hash kata sandi baru
        $hashed_new_password = password_hash($new_password, PASSWORD_DEFAULT);

        // Perbarui data pengguna di database
        $update_stmt = $db->prepare("UPDATE users SET username = ?, password = ? WHERE username = ?");
        if ($update_stmt) {
            $update_stmt->bind_param("sss", $new_username, $hashed_new_password, $original_username);
            if ($update_stmt->execute()) {
                $message = "Pengguna **" . htmlspecialchars($new_username) . "** berhasil diperbarui!";
                // Redirect untuk menghilangkan parameter edit dari URL
                header("Location: " . strtok($_SERVER["REQUEST_URI"], '?') . "?message=" . urlencode($message));
                exit();
            } else {
                $message = "Error memperbarui pengguna: " . $update_stmt->error;
            }
            $update_stmt->close();
        } else {
            $message = "Error menyiapkan pernyataan pembaruan: " . $db->error;
        }
    }
    end_update_logic:;
}

// --- TANGANI PENGHAPUSAN PENGGUNA DI SINI ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_username'])) {
    if (
        !isset($_POST['csrf_token']) ||
        !is_string($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        http_response_code(403);
        exit("Permintaan tidak valid. Muat ulang halaman.");
    }

    $username_to_delete = trim((string)$_POST['delete_username']);
    if ($username_to_delete === '') {
        http_response_code(400);
        exit("Pengguna tidak valid.");
    }

    // Siapkan pernyataan SQL untuk menghapus pengguna
    $stmt = $db->prepare("DELETE FROM users WHERE username = ?");

    if ($stmt) {
        $stmt->bind_param("s", $username_to_delete);
        if ($stmt->execute()) {
            $message = "Pengguna **" . htmlspecialchars($username_to_delete) . "** berhasil dihapus!";
        } else {
            $message = "Error menghapus pengguna: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $message = "Error menyiapkan pernyataan hapus: " . $db->error;
    }

    // Setelah operasi hapus, redirect untuk membersihkan URL
    // dan menampilkan daftar terbaru.
    header("Location: " . strtok($_SERVER["REQUEST_URI"], '?') . "?message=" . urlencode($message));
    exit();
}
// --- AKHIR TANGANI PENGHAPUSAN PENGGUNA ---


// --- Ambil data pengguna jika dalam mode edit ---
if (isset($_GET['edit_username']) && !empty($_GET['edit_username'])) {
    $username_to_edit = $_GET['edit_username'];
    $stmt = $db->prepare("SELECT username, password FROM users WHERE username = ?");
    if ($stmt) {
        $stmt->bind_param("s", $username_to_edit);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $edit_user_data = $result->fetch_assoc();
            $edit_user_data['password'] = ''; 
        } else {
            $message = "Pengguna yang ingin diedit tidak ditemukan.";
        }
        $stmt->close();
    } else {
        $message = "Error menyiapkan pernyataan ambil data edit: " . $db->error;
    }
}

// --- Ambil semua pengguna dari database untuk ditampilkan di tabel ---
$result = $db->query("SELECT id, username, password FROM users ORDER BY username ASC");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
} else {
    $message .= (empty($message) ? "" : "<br>") . "Error mengambil data pengguna untuk tampilan tabel: " . $db->error;
}

// Menampilkan pesan dari URL setelah redirect
if (isset($_GET['message']) && is_string($_GET['message'])) {
    $message = $_GET['message'];
}


if(isset($_POST['logout'])){
    session_unset();
    session_destroy();
    header("Location: login_admin.php"); 
    exit(); 
}

$db->close(); // Tutup koneksi database
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>eSWe Smart - updateuser</title>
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
  /* Pastikan kontainer utama tidak terlalu sempit */
  width: calc(100% - 160px - 40px);
  margin: 20px auto;
  margin-left: 160px;
    margin-top: 20px;
    margin-bottom: 20px;
}

.table-wrapper {
  overflow-x: auto; /* Penting untuk responsivitas */
}

.container .table-wrapper table {
  width: 100%;
  border-collapse: collapse;
  margin-top: 10px;
  font-family: Arial, sans-serif; /* Gaya font agar lebih mudah dibaca */
}

/* Gaya untuk header tabel */
.container .table-wrapper thead th {
  background-color: #f2f2f2;
  color: #333;
  padding: 12px 15px;
  text-align: left;
  border-bottom: 2px solid #ddd;
}

/* Gaya untuk baris tabel */
.container .table-wrapper tbody tr {
  border-bottom: 1px solid #ddd;
}

.container .table-wrapper tbody tr:nth-of-type(even) {
  background-color: #f9f9f9; /* Warna latar belakang selang-seling */
}

/* Gaya untuk sel tabel */
.container .table-wrapper td {
  padding: 12px 15px;
}

/* Gaya untuk tombol aksi */
.action-buttons a {
  display: inline-block;
  padding: 5px 10px;
  text-decoration: none;
  border-radius: 5px;
  margin: 0 5px;
}

.edit-link {
  background-color: #007bff;
  color: white;
}

.delete-link {
  background-color: #dc3545;
  color: white;
}

@media screen and (max-width: 425px) {
    .top-section{
        margin-bottom: 30px;
    }
    .container {
        margin: 10px; 
        padding: 15px; /* Sedikit padding agar ada ruang di dalam kontainer */
        width: auto; /* Menggunakan lebar otomatis, agar menyesuaikan layar */
        margin-left: 10px; /* Menghilangkan margin kiri yang besar */
        margin-right: 10px;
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
        <h2>Daftar Pengguna Saat Ini</h2>
        <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>Username</th>
                    <th>Password</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php $counter = 1; ?>
                <?php if (!empty($users)): ?>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td data-label="No"><?php echo $counter++; ?></td>
                            <td data-label="Username"><?php echo htmlspecialchars($user['username']); ?></td>
                            <td data-label="Password" class="password-cell">
                                <?php echo '********'; ?>
                            </td>
                            <td data-label="Aksi">
                                <div class="action-buttons">
                                    <a href="update_user.php?edit_username=<?php echo urlencode($user['username']); ?>" class="edit-link">Edit</a>                   
                                    <form method="POST" action="update_user.php" onsubmit="return confirm('Apakah Anda yakin ingin menghapus pengguna ini?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                                        <button type="submit" name="delete_username" value="<?php echo htmlspecialchars($user['username']); ?>" class="delete-link">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
            <tr>
                 <td colspan="4" style="text-align: center;">Belum ada pengguna yang terdaftar.</td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>
    </div>
    </div>

    <div class="container" style="margin-bottom: 40px;"> 
        <?php if ($edit_user_data): ?>
            <h2>Edit Pengguna: <?php echo htmlspecialchars($edit_user_data['username']); ?></h2>
            <?php if (!empty($message)): ?>
                <p class="message <?php echo (strpos($message, 'berhasil') !== false) ? 'success' : 'error'; ?>">
                    <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
                </p>
            <?php endif; ?>
            <form action="" method="POST">
                <input type="hidden" name="original_username" value="<?php echo htmlspecialchars($edit_user_data['username']); ?>">

                <label for="new_username">Username Baru:</label>
                <input type="text" id="new_username" name="new_username" value="<?php echo htmlspecialchars($edit_user_data['username']); ?>" placeholder="Masukkan username baru" required>

                <label for="new_password">Kata Sandi Baru:</label>
                <input type="password" id="new_password" name="new_password" placeholder="Biarkan kosong jika tidak ingin mengubah kata sandi" value="">

                <label for="confirm_new_password">Konfirmasi Kata Sandi Baru:</label>
                <input type="password" id="confirm_new_password" name="confirm_new_password" placeholder="Ulangi kata sandi baru" value="">

                <button type="submit" name="update_user">Perbarui Pengguna</button>
                <a href="update_user.php" class="back-link" style="margin-top: 10px;">Batal Edit</a>
            </form>
        <?php else: ?>
            <h2>Tambah Pengguna Baru</h2>
            <?php if (!empty($message)): ?>
                <p class="message <?php echo (strpos($message, 'berhasil') !== false) ? 'success' : 'error'; ?>">
                    <?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?>
                </p>
            <?php endif; ?>
            <form action="" method="POST">
                <label for="username">Username:</label>
                <input type="text" id="username" name="username" placeholder="Masukkan username" required value="<?php echo isset($_POST['username']) ? htmlspecialchars($_POST['username']) : ''; ?>">

                <label for="password">Kata Sandi:</label>
                <input type="password" id="password" name="password" placeholder="Masukkan kata sandi" required value="<?php echo isset($_POST['password']) ? htmlspecialchars($_POST['password']) : ''; ?>">

                <label for="confirm_password">Konfirmasi Kata Sandi:</label>
                <input type="password" id="confirm_password" name="confirm_password" placeholder="Ulangi kata sandi" required value="<?php echo isset($_POST['confirm_password']) ? htmlspecialchars($_POST['confirm_password']) : ''; ?>">

                <button type="submit" name="add_user">Tambah Pengguna</button>
            </form>
        <?php endif; ?>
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