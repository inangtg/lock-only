<?php
session_start();
include __DIR__ . "/service/database.php"; 



if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: login_admin.php");
    exit();
}

if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Fungsi flash message menggunakan session
function set_flash_message($type, $message) {
    $_SESSION['flash'][$type] = $message;
}

function get_flash_message($type) {
    if (isset($_SESSION['flash'][$type])) {
        $msg = $_SESSION['flash'][$type];
        unset($_SESSION['flash'][$type]);
        return $msg;
    }
    return '';
}

// Ambil daftar user
$users = [];
$user_result = $db->query("SELECT id, username FROM users");
while ($row = $user_result->fetch_assoc()) {
    $users[] = $row;
}

// Filter user dengan prepared statement
$filter_user = filter_input(INPUT_GET, 'filter_user', FILTER_SANITIZE_STRING);
$all_rooms = [];

if (!empty($filter_user)) {
    $stmt = $db->prepare("
        SELECT r.id_ruang, r.nama, r.perangkat, r.status, u.username
        FROM rooms r
        LEFT JOIN user_rooms ur ON r.id_ruang = ur.room_id
        LEFT JOIN users u ON ur.user_id = u.id
        WHERE u.username LIKE CONCAT('%', ?, '%')
    ");
    $stmt->bind_param("s", $filter_user);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $all_rooms[] = $row;
    }
    $stmt->close();
} else {
    $sql = "
        SELECT r.id_ruang, r.nama, r.perangkat, r.status, u.username
        FROM rooms r
        LEFT JOIN user_rooms ur ON r.id_ruang = ur.room_id
        LEFT JOIN users u ON ur.user_id = u.id
    ";
    $room_result = $db->query($sql);
    while ($row = $room_result->fetch_assoc()) {
        $all_rooms[] = $row;
    }
}

// Proses assign room ke user
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_room'])) {
    $user_id = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    $room_id = filter_input(INPUT_POST, 'room_id', FILTER_SANITIZE_STRING);

    if ($user_id && $room_id) {
        $stmt = $db->prepare("INSERT IGNORE INTO user_rooms (user_id, room_id) VALUES (?, ?)");
        $stmt->bind_param("is", $user_id, $room_id);
        if ($stmt->execute()) {
            set_flash_message('success', "Relasi berhasil ditambahkan.");
        } else {
            set_flash_message('error', "Gagal menambahkan relasi.");
        }
        $stmt->close();
    } else {
        set_flash_message('error', "User  dan Ruang harus dipilih.");
    }
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// Ambil relasi user_rooms
$relasi = [];
$relasi_query = "
    SELECT ur.user_id, u.username, ur.room_id, r.nama AS nama_ruang
    FROM user_rooms ur
    JOIN users u ON ur.user_id = u.id
    JOIN rooms r ON ur.room_id = r.id_ruang
";
$relasi_result = $db->query($relasi_query);
while ($row = $relasi_result->fetch_assoc()) {
    $relasi[] = $row;
}

// Fungsi generate ID ruang
function generateRoomId($rooms_array) {
    $max_num = 0;
    foreach ($rooms_array as $rooms) {
        if (preg_match('/^RM(\d{3})$/', $rooms['id_ruang'], $matches)) {
            $num = (int)$matches[1];
            if ($num > $max_num) {
                $max_num = $num;
            }
        }
    }
    $next_num = $max_num + 1;
    return 'RM' . str_pad($next_num, 3, '0', STR_PAD_LEFT);
}

// Proses tambah perangkat baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_rooms'])) {
    $user_id = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
    $new_nama_ruang = trim(filter_input(INPUT_POST, 'nama_ruang', FILTER_SANITIZE_STRING));
    $new_perangkat = trim(filter_input(INPUT_POST, 'perangkat', FILTER_SANITIZE_STRING));
    $new_status_ruang = trim(filter_input(INPUT_POST, 'status_ruang', FILTER_SANITIZE_STRING));

    if (!$user_id || empty($new_nama_ruang) || empty($new_perangkat) || empty($new_status_ruang)) {
        set_flash_message('error', "User , nama ruangan, perangkat, dan status harus diisi!");
    } else {
        $new_id_ruang = generateRoomId($all_rooms);

        $stmt = $db->prepare("INSERT INTO rooms (id_ruang, nama, perangkat, status) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("ssss", $new_id_ruang, $new_nama_ruang, $new_perangkat, $new_status_ruang);

        if ($stmt->execute()) {
            $stmt->close();

            $stmt_relasi = $db->prepare("INSERT IGNORE INTO user_rooms (user_id, room_id) VALUES (?, ?)");
            $stmt_relasi->bind_param("is", $user_id, $new_id_ruang);
            $stmt_relasi->execute();
            $stmt_relasi->close();

            set_flash_message('success', "Ruangan '$new_nama_ruang' dengan perangkat '$new_perangkat' berhasil ditambahkan dan direlasikan dengan user!");
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        } else {
            set_flash_message('error', "Gagal menambahkan perangkat ke database.");
        }
    }
}

// Proses hapus data
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_room'])) {
    if (
        !isset($_POST['csrf_token']) ||
        !is_string($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        http_response_code(403);
        exit("Permintaan tidak valid. Muat ulang halaman.");
    }

    $id_to_delete = trim((string)$_POST['delete_room']);

    $stmt = $db->prepare("DELETE FROM rooms WHERE id_ruang = ?");
    $stmt->bind_param("s", $id_to_delete);

    if ($stmt->execute()) {
        set_flash_message('success', "Ruangan dengan ID '$id_to_delete' berhasil dihapus!");
    } else {
        set_flash_message('error', "Gagal menghapus ruangan dengan ID '$id_to_delete'.");
    }
    $stmt->close();

    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// Proses edit data (ambil data untuk form edit)
$rooms_to_edit = null;
if (isset($_GET['action'], $_GET['id']) && $_GET['action'] === 'edit') {
    $id_to_edit = trim($_GET['id']);
    foreach ($all_rooms as $room) {
        if ($room['id_ruang'] === $id_to_edit) {
            $rooms_to_edit = $room;
            break;
        }
    }
    if (!$rooms_to_edit) {
        set_flash_message('error', "Ruangan dengan ID '$id_to_edit' tidak ditemukan untuk diedit.");
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }
}

// Proses update data
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_rooms'])) {
    $updated_id_ruang = trim($_POST['current_id_ruang']);
    $updated_nama_ruang = trim(filter_input(INPUT_POST, 'nama_ruang_edit', FILTER_SANITIZE_STRING));
    $updated_perangkat = trim(filter_input(INPUT_POST, 'perangkat_edit', FILTER_SANITIZE_STRING));
    $updated_status_ruang = trim(filter_input(INPUT_POST, 'status_ruang_edit', FILTER_SANITIZE_STRING));

    if (empty($updated_nama_ruang) || empty($updated_perangkat) || empty($updated_status_ruang)) {
        set_flash_message('error', "Nama ruang, perangkat, dan status tidak boleh kosong!");
    } else {
        $stmt_update = $db->prepare("UPDATE rooms SET nama = ?, perangkat = ?, status = ? WHERE id_ruang = ?");
        if ($stmt_update) {
            $stmt_update->bind_param("ssss", $updated_nama_ruang, $updated_perangkat, $updated_status_ruang, $updated_id_ruang);
            if ($stmt_update->execute()) {
                set_flash_message('success', "Perangkat '$updated_nama_ruang' berhasil diperbarui!");
            } else {
                set_flash_message('error', "Gagal memperbarui perangkat di database: " . $stmt_update->error);
            }
            $stmt_update->close();
        } else {
            set_flash_message('error', "Gagal menyiapkan query update: " . $db->error);
        }
    }
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}


$error_message = get_flash_message('error');
$success_message = get_flash_message('success');
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>eSWe Smart</title>
    
    <link rel="stylesheet" href="az.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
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
    
  
        <?php
        if (isset($error_message) && !empty($error_message)) {
            echo "<div class='error-message'>$error_message</div>";
        }
        if (isset($success_message) && !empty($success_message)) {
            echo "<div class='success-message'>$success_message</div>";
        }
        ?>
<div class="container">
    <h2>Tambah Perangkat Baru</h2>
    <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
        <!-- Pilih User -->
        <label for="username">Pilih User:</label>
        <select name="user_id" required>
    <option value="">-- Pilih User --</option>
    <?php foreach ($users as $user): ?>
        <option value="<?php echo $user['id']; ?>">
            <?php echo htmlspecialchars($user['username']); ?>
        </option>
    <?php endforeach; ?>
</select>


        <!-- Nama Ruang -->
        <label for="nama_ruang">Nama Ruang:</label>
        <input type="text" id="nama_ruang" name="nama_ruang" required value="<?php echo isset($new_nama_ruang) ? htmlspecialchars($new_nama_ruang) : ''; ?>">

  
        <label for="perangkat">Jenis Perangkat:</label>
        <select id="jenis_perangkat" name="perangkat" required>
        <option value="">-- Pilih perangkat --</option>
        <option value="Lampu" <?php echo (isset($new_perangkat) && $new_perangkat =='Lampu') ? 'selected' : '' ;?> >Lampu</option>
        <option value="Kipas" <?php echo (isset($new_perangkat) && $new_perangkat =='Kipas') ? 'selected' : '' ;?> >Kipas Angin</option>
        <option value="Pelembab" <?php echo (isset($new_perangkat) && $new_perangkat =='Pelembab') ? 'selected' : '' ;?> >Pelembab udara</option>
        </select>
        <!-- Status Ruang -->
        <label for="status_ruang">Status:</label>
        <select id="status_ruang" name="status_ruang" required>
            <option value="">-- Pilih Status --</option>
            <option value="Hidup" <?php echo (isset($new_status_ruang) && $new_status_ruang == 'Hidup') ? 'selected' : ''; ?>>Hidup</option>
            <option value="Mati" <?php echo (isset($new_status_ruang) && $new_status_ruang == 'Mati') ? 'selected' : ''; ?>>Mati</option>
            <option value="Offline" <?php echo (isset($new_status_ruang) && $new_status_ruang == 'Offline') ? 'selected' : ''; ?>>Offline</option>
        </select>

        <button type="submit" name="add_rooms">Tambah Perangkat</button>
    </form>
</div>

   <?php if ($rooms_to_edit): ?>
    <div class="container">
        <h2>Edit Perangkat: <?php echo htmlspecialchars($rooms_to_edit['nama']); ?> (ID: <?php echo htmlspecialchars($rooms_to_edit['id_ruang']); ?>)</h2>
        <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>">
            <input type="hidden" name="current_id_ruang" value="<?php echo htmlspecialchars($rooms_to_edit['id_ruang']); ?>">

            <label for="nama_ruang_edit">Nama Ruang:</label>
            <input type="text" id="nama_ruang_edit" name="nama_ruang_edit" required value="<?php echo htmlspecialchars($rooms_to_edit['nama']); ?>">

            <label for="perangkat_edit">Nama Perangkat:</label>
            <input type="text" id="perangkat_edit" name="perangkat_edit" required value="<?php echo htmlspecialchars($rooms_to_edit['perangkat']); ?>">

            <label for="status_ruang_edit">Status:</label>
            <select id="status_ruang_edit" name="status_ruang_edit" required>
                <option value="Hidup" <?php echo ($rooms_to_edit['status'] == 'Hidup') ? 'selected' : ''; ?>>Hidup</option>
                <option value="Mati" <?php echo ($rooms_to_edit['status'] == 'Mati') ? 'selected' : ''; ?>>Mati</option>
                <option value="Offline" <?php echo ($rooms_to_edit['status'] == 'Offline') ? 'selected' : ''; ?>>Offline</option>
            </select>

            <button type="submit" name="update_rooms">Perbarui Perangkat</button>
            <div style="text-align: center;">
            <a href="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" class="edit-btn" style="background-color: #6c757d; color: white; padding: 10px 20px; border-radius: 5px; text-decoration: none; margin-top: 1px;">Batal</a>
            </div>
        </form>
    </div>
    <?php endif; ?>
   
  <div class="container">
        <h1>Data status dan Perangkat</h1>
        <form method="GET" action="">
    <label for="filter_user">Cari User:</label>
    <input list="user_list" name="filter_user" id="filter_user"
           value="<?php echo isset($_GET['filter_user']) ? htmlspecialchars($_GET['filter_user']) : ''; ?>"
           placeholder="Ketik atau pilih user..." onchange="this.form.submit()">
    <datalist id="user_list">
        <?php foreach ($users as $user): ?>
            <option value="<?php echo htmlspecialchars($user['username']); ?>">
        <?php endforeach; ?>
    </datalist>
</form>


        <?php if (empty($all_rooms)): ?>
            <p>Belum ada perangkat yang terdaftar.</p>
        <?php else: ?>
            <div class="table-wrapper">
            <table>
    <thead>
        <tr>
            <th>No</th>
            <th>user</th>
            <th>Nama Ruang</th>
            <th>Perangkat</th>
            <th>Status</th>
            <th>Aksi</th>
        </tr>
    </thead>
    <tbody>
        <?php 
        // Variabel counter untuk nomor urut

        $counter = 1;

       
        foreach ($all_rooms as $room): 

        
            $username = htmlspecialchars($room['username']);
            $id_ruang = htmlspecialchars($room['id_ruang']);
            $nama_ruang = htmlspecialchars($room['nama']);
            $perangkat = htmlspecialchars($room['perangkat']);
            $status_ruang = htmlspecialchars($room['status']);
            
            $status_class = '';
            $pesan_aksi = '';

            if ($status_ruang == 'Hidup') {
                $status_class = 'status-hidup';
                $pesan_aksi = "Perangkat di $nama_ruang menyala.";
            } elseif ($status_ruang == 'Mati') {
                $status_class = 'status-mati';
                $pesan_aksi = "Perangkat di $nama_ruang mati. Hemat energi!";
            } elseif ($status_ruang == 'Offline') {
                $status_class = 'status-offline';
                $pesan_aksi = "$nama_ruang sedang tidak terhubung. Perlu diperiksa!";
            } else {
                $status_class = '';
                $pesan_aksi = "Status $nama_ruang tidak dikenal.";
            }
        ?>
        <tr>
            <td data-label="No"><?php echo $counter++; ?></td>
            <td data-label="user"><?php echo $username?></td>
            <td data-label="Nama Ruang"> <?php echo $nama_ruang; ?></td>
            <td data-label="Perangkat"><?php echo $perangkat; ?></td>
            <td data-label="Status"><span class='<?php echo $status_class; ?>'><?php echo $status_ruang; ?></span></td>
            <td data-label="Aksi">
                <div class="action-buttons">
                    <a href="?action=edit&id=<?php echo urlencode($id_ruang); ?>" class="edit-link">Edit</a>
                    <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" onsubmit="return confirm('Apakah Anda yakin ingin menghapus ruangan ini?');">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
                        <button type="submit" name="delete_room" value="<?php echo $id_ruang; ?>" class="delete-link">Hapus</button>
                    </form>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
        <?php endif; ?>
        </div>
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