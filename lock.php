<?php
session_start();
include __DIR__ . "/service/database.php"; // pastikan file ini mengembalikan $db (mysqli)

if (!isset($_SESSION["is_logged_in"]) || $_SESSION["is_logged_in"] !== true || !isset($_SESSION["user_id"])) {
    header("location: login.php");
    exit();
}

if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$error_message = '';
$success_message = '';
$current_user = $_SESSION['user_username'] ?? '';
$current_user_id = (int)$_SESSION['user_id'];

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    (
        isset($_POST['save_temp_threshold']) ||
        isset($_POST['save_ldr_threshold']) ||
        isset($_POST['save_schedule'])
    ) &&
    (
        !isset($_SESSION['csrf_token'], $_POST['csrf_token']) ||
        !is_string($_SESSION['csrf_token']) ||
        !is_string($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    )
) {
    http_response_code(403);
    exit("Permintaan tidak valid. Muat ulang halaman.");
}

function isRoomOwnedByUser(mysqli $db, int $userId, string $roomId): bool
{
    $stmt = $db->prepare("SELECT 1 FROM user_rooms WHERE user_id = ? AND room_id = ? LIMIT 1");
    $stmt->bind_param("is", $userId, $roomId);
    $stmt->execute();
    $is_owned = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $is_owned;
}

// -----------------------------
// Ambil daftar rooms + devices untuk user saat ini (satu query)
// -----------------------------
$room_names = [];
$devices = [];

$sql = "
    SELECT r.id_ruang, r.nama, COALESCE(r.perangkat, '-') AS perangkat,
           COALESCE(r.ip_address_control, '') AS ip_address_control,
           COALESCE(r.ldrthreshold, 0) AS ldrthreshold,
           COALESCE(r.tempthreshold, 0) AS tempthreshold,
           r.on_time, r.off_time
    FROM rooms r
    INNER JOIN user_rooms ur ON r.id_ruang = ur.room_id
    INNER JOIN users u ON ur.user_id = u.id
    WHERE u.username = ?
    ORDER BY r.nama ASC
";
$stmt = $db->prepare($sql);
$stmt->bind_param("s", $current_user);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $room_names[] = $row['nama'];
    $devices[] = [
        'id_ruang' => $row['id_ruang'],
        'nama' => $row['nama'],
        'perangkat' => $row['perangkat'],
        'ip_address_control' => $row['ip_address_control'],
        'ldrthreshold' => (int)$row['ldrthreshold'],
        'tempthreshold' => (float)$row['tempthreshold'],
        'on_time' => $row['on_time'],
        'off_time' => $row['off_time'],
    ];
}
$stmt->close();

$first_room = !empty($room_names) ? $room_names[0] : '';
$room_ids = array_column($devices, 'id_ruang');
// ambil threshold default dari devices jika ada first_room
$ldr_threshold = 0;
$temp_threshold = 0;
if (!empty($first_room)) {
    foreach ($devices as $d) {
        if ($d['nama'] === $first_room) {
            $ldr_threshold = $d['ldrthreshold'];
            $temp_threshold = $d['tempthreshold'];
            break;
        }
    }
}

// -----------------------------
// Tangani POST untuk menyimpan threshold atau schedule
// -----------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Simpan threshold suhu
    if (isset($_POST['save_temp_threshold'])) {
        $room_id = trim($_POST['room_id'] ?? '');
        $tempthreshold = floatval($_POST['tempthreshold'] ?? 0);

        if ($room_id === '') {
            $error_message = "Nama ruang wajib dipilih.";
        } elseif (!isRoomOwnedByUser($db, $current_user_id, $room_id)) {
            http_response_code(403);
            exit("Akses ke ruang ditolak.");
        } else {
            $stmt = $db->prepare("
                UPDATE rooms
                SET tempthreshold = ?
                WHERE id_ruang = ?
                  AND EXISTS (
                      SELECT 1 FROM user_rooms
                      WHERE user_rooms.room_id = rooms.id_ruang
                        AND user_rooms.user_id = ?
                  )
            ");
            $stmt->bind_param("dsi", $tempthreshold, $room_id, $current_user_id);
            if ($stmt->execute()) {
                $success_message = "Threshold suhu berhasil disimpan.";
            } else {
                $error_message = "Gagal menyimpan threshold suhu: " . $stmt->error;
            }
            $stmt->close();
        }
        header("Location: " . $_SERVER['PHP_SELF'] . "?msg=" . urlencode($success_message) . "&err=" . urlencode($error_message));
        exit();
    }

    // Simpan threshold LDR
    if (isset($_POST['save_ldr_threshold'])) {
        $room_id = trim($_POST['room_id'] ?? '');
        $ldrthreshold = intval($_POST['ldrthreshold'] ?? 0);

        if ($room_id === '') {
            $error_message = "Nama ruang wajib dipilih.";
        } elseif (!isRoomOwnedByUser($db, $current_user_id, $room_id)) {
            http_response_code(403);
            exit("Akses ke ruang ditolak.");
        } else {
            $stmt = $db->prepare("
                UPDATE rooms
                SET ldrthreshold = ?
                WHERE id_ruang = ?
                  AND EXISTS (
                      SELECT 1 FROM user_rooms
                      WHERE user_rooms.room_id = rooms.id_ruang
                        AND user_rooms.user_id = ?
                  )
            ");
            $stmt->bind_param("isi", $ldrthreshold, $room_id, $current_user_id);
            if ($stmt->execute()) {
                $success_message = "Threshold intensitas cahaya berhasil disimpan.";
            } else {
                $error_message = "Gagal menyimpan threshold intensitas cahaya: " . $stmt->error;
            }
            $stmt->close();
        }
        header("Location: " . $_SERVER['PHP_SELF'] . "?msg=" . urlencode($success_message) . "&err=" . urlencode($error_message));
        exit();
    }

    // Simpan schedule (on/off)
    if (isset($_POST['save_schedule'])) {
        $room_id = trim($_POST['room_id'] ?? '');
        $on_time = trim($_POST['onTime'] ?? '');
        $off_time = trim($_POST['offTime'] ?? '');

        if (
            $room_id === '' ||
            !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $on_time) ||
            !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $off_time)
        ) {
            $error_message = "Semua kolom harus diisi!";
        } elseif (!isRoomOwnedByUser($db, $current_user_id, $room_id)) {
            http_response_code(403);
            exit("Akses ke ruang ditolak.");
        } else {
            $stmt = $db->prepare("
                UPDATE rooms
                SET on_time = ?, off_time = ?
                WHERE id_ruang = ?
                  AND EXISTS (
                      SELECT 1 FROM user_rooms
                      WHERE user_rooms.room_id = rooms.id_ruang
                        AND user_rooms.user_id = ?
                  )
            ");
            $stmt->bind_param("sssi", $on_time, $off_time, $room_id, $current_user_id);
            if ($stmt->execute()) {
                $success_message = "Jadwal berhasil disimpan.";
            } else {
                $error_message = "Gagal menyimpan jadwal: " . $stmt->error;
            }
            $stmt->close();
        }

        header("Location: " . $_SERVER['PHP_SELF'] . "?msg=" . urlencode($success_message) . "&err=" . urlencode($error_message));
        exit();
    }
}

// Pesan dari query string (redirects)
if (isset($_GET['msg'])) {
    $success_message = htmlspecialchars($_GET['msg']);
}
if (isset($_GET['err'])) {
    $error_message = htmlspecialchars($_GET['err']);
}

// Ambil daftar jadwal (sederhana) untuk user — gunakan devices data jika ingin
$schedules = [];
$sql_sched = "
    SELECT r.id_ruang, r.nama, r.perangkat, r.on_time, r.off_time
    FROM rooms r
    INNER JOIN user_rooms ur ON r.id_ruang = ur.room_id
    INNER JOIN users u ON ur.user_id = u.id
    WHERE u.username = ?
    ORDER BY r.nama ASC
";
$stmt = $db->prepare($sql_sched);
$stmt->bind_param("s", $current_user);
$stmt->execute();
$res_sched = $stmt->get_result();
while ($r = $res_sched->fetch_assoc()) {
    $schedules[] = $r;
}
$stmt->close();

// Ambil data suhu terbaru (limit 10) untuk modal jika dibutuhkan
$suhu_list = [];
$sql_suhu_modal = "
    SELECT r.nama, r.suhu, r.timestamp
    FROM rooms r
    INNER JOIN user_rooms ur ON r.id_ruang = ur.room_id
    INNER JOIN users u ON ur.user_id = u.id
    WHERE u.username = ?
    ORDER BY r.timestamp DESC
    LIMIT 10
";
$stmt_modal = $db->prepare($sql_suhu_modal);
$stmt_modal->bind_param("s", $current_user);
$stmt_modal->execute();
$res_modal = $stmt_modal->get_result();
while ($row = $res_modal->fetch_assoc()) {
    $suhu_list[] = $row;
}
$stmt_modal->close();

// file LDR terbaru (opsional)
$ldrFilePath = 'data/ldr_terakhir.txt';
$ldrValue = file_exists($ldrFilePath) ? file_get_contents($ldrFilePath) : "N/A";

// timezone
date_default_timezone_set('Asia/Jakarta');
$currentTime = date('H:i:s');
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>eSWe Smart - Dashboard Informasi</title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
  <link rel="stylesheet" href="style/lock.css">
  <style>
    /* Notification kecil (bisa Anda pindah ke CSS file) */
    .notification-popup { position: fixed; right: 20px; bottom: 20px; background:#333; color:#fff; padding:10px 14px; border-radius:8px; z-index:9999; opacity:1; transition:opacity .3s; }
    .notification-popup.hide { opacity:0; }
    /* Modal simple styles (gunakan style/percob.css untuk styling tambahan) */
    .modal { display:none; position:fixed; z-index:1000; left:0; top:0; width:100%; height:100%; overflow:auto; background: rgba(0,0,0,0.4); }
    .modal-content { background:#fff; margin:6% auto; padding:20px; border-radius:8px; width:90%; max-width:600px; }
    .close-modal-btn { cursor:pointer; float:right; font-size:22px; }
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
      <form action="logout_user.php" method="POST" class="logout-form">
        <button type="submit" name="logout">Logout</button>
      </form>
    </div>
  </div>

  <div class="isi">
    <a href="javascript:void(0)" class="close-sidebar-btn" onclick="closeNav()">&times;</a>
    <div class="kon">
      <ul>
        <li><a href="../profile.php"><i class="fa-solid fa-user"></i><br><span><?php echo htmlspecialchars($current_user); ?></span></a></li>
        <li><a href="lock.php"><i class="fa-solid fa-gear"></i><br><span>Setting</span></a></li>
      </ul>
    </div>
  </div>

  <div class="main-content">
    <div class="dashboard-container">
      <h1>Dashboard Informasi</h1>
    </div>
  </div>

  <div class="trace">
    <div class="main">
      <div class="info-card card-time">
        <i class="fas fa-clock icon"></i>
        <h2>Waktu</h2>
        <p class="value"><?php echo $currentTime; ?></p>
      </div>
    </div>

    <div class="main">
      <div class="info-card card-arduino" id="suhuRuanganButton">
        <i class="fas fa-microchip icon"></i>
        <h2>Suhu Ruangan</h2>
        <p class="value">Lihat Detail</p>
      </div>
    </div>

    <div class="main">
      <div class="info-card card-arm" id="suhukelembapanButton">
        <i class="fa-solid fa-temperature-full icon"></i>
        <h2>Suhu Kelembapan</h2>
        <p class="value">Lihat Detail</p>
      </div>
    </div>

    <div class="main">
      <div class="info-card card-ldr" id="intensitasCahayaButton">
        <i class="fas fa-sun icon"></i>
        <h2>Intensitas Cahaya</h2>
        <p class="value" id="ldrSummaryValue">Memuat...</p>
      </div>
    </div>
  </div>

  <div class="main-content">
    <div class="dashboard-container">
      <h1>Kontrol Perangkat Otomatis</h1>
      <p>Atur jadwal perangkat akan menyala dan mati secara otomatis.</p>

      <div class="control-card">
        <h2>Atur Jadwal</h2>

        <?php if (!empty($success_message)): ?>
          <div class="success-message"><?php echo $success_message; ?></div>
        <?php endif; ?>
        <?php if (!empty($error_message)): ?>
          <div class="error-message"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <form method="POST" action="">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
          <div class="form-group">
            <label for="room_id_schedule">Nama Ruang:</label>
            <select id="room_id_schedule" name="room_id" required>
              <option value="">-- Pilih Ruang --</option>
              <?php foreach ($devices as $device): ?>
                <option value="<?php echo htmlspecialchars($device['id_ruang']); ?>"><?php echo htmlspecialchars($device['nama']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label for="onTime">Waktu Nyala:</label>
            <input type="time" id="onTime" name="onTime" required>
          </div>

          <div class="form-group">
            <label for="offTime">Waktu Mati:</label>
            <input type="time" id="offTime" name="offTime" required>
          </div>

          <button type="submit" name="save_schedule">Simpan Jadwal</button>
        </form>
      </div>
    </div>

    <div class="dashboard-container">
      <h2>Daftar Jadwal Perangkat</h2>

      <?php if (empty($schedules)): ?>
        <p>Belum ada jadwal yang disimpan.</p>
      <?php else: ?>
        <div class="table-container">
          <table>
            <thead>
              <tr>
                <th>No</th>
                <th>Ruang</th>
                <th>Perangkat</th>
                <th>Waktu Nyala</th>
                <th>Waktu Mati</th>
                <th>Threshold (LDR / Temp)</th>
              </tr>
            </thead>
            <tbody>
              <?php $counter = 1; ?>
              <?php foreach ($schedules as $schedule): 
                $nama_ruang_sekarang = $schedule['nama'];
                // ambil threshold dari devices array
                $threshold_display = '-';
                foreach ($devices as $d) {
                    if ($d['nama'] === $nama_ruang_sekarang) {
                        $threshold_display = htmlspecialchars($d['ldrthreshold'] . ' / ' . $d['tempthreshold']);
                        break;
                    }
                }
              ?>
                <tr>
                  <td><?php echo $counter++; ?></td>
                  <td><?php echo htmlspecialchars($schedule['nama']); ?></td>
                  <td><?php echo htmlspecialchars($schedule['perangkat']); ?></td>
                  <td><?php echo htmlspecialchars($schedule['on_time'] ?? '-'); ?></td>
                  <td><?php echo htmlspecialchars($schedule['off_time'] ?? '-'); ?></td>
                  <td><?php echo $threshold_display; ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- MODAL Suhu -->
  <div id="suhuModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h2>Data Suhu Ruangan</h2>
        <span class="close-modal-btn" data-target="#suhuModal">&times;</span>
      </div>
      <div class="modal-body">
        <div id="suhuDataContainer">
          <p>Memuat data...</p>
        </div>

        <!-- FORM untuk threshold suhu -->
        <form id="tempThresholdForm" method="POST" action="">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
          <label for="tempThreshold">Atur Threshold Suhu (°C): <span id="tempThresholdValue"><?php echo htmlspecialchars($temp_threshold); ?></span></label><br>
          <input type="range" id="tempThreshold" name="tempthreshold" min="0" max="100" value="<?php echo htmlspecialchars($temp_threshold); ?>" oninput="document.getElementById('tempThresholdValue').innerText = this.value;">
          <label for="room_name_temp">Pilih Ruang:</label>
          <select id="room_name_temp" name="room_id" required>
            <option value="">-- Pilih Ruang --</option>
            <?php foreach ($devices as $device): ?>
              <option value="<?php echo htmlspecialchars($device['id_ruang']); ?>" <?php echo ($device['nama'] === $first_room ? 'selected' : ''); ?>><?php echo htmlspecialchars($device['nama']); ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" name="save_temp_threshold">Simpan Threshold</button>
        </form>
      </div>
    </div>
  </div>


  <div id="kelembapanModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h2>Data Kelembapan</h2>
        <span class="close-modal-btn" data-target="#kelembapanModal">&times;</span>
      </div>
      <div class="modal-body">
        <div id="kelembapanDataContainer"><p>Memuat data...</p></div>
      </div>
    </div>
  </div>

  <!-- MODAL LDR -->
  <div id="ldrModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <h2>Intensitas Cahaya</h2>
        <span class="close-modal-btn" data-target="#ldrModal">&times;</span>
      </div>
      <div class="modal-body">
        <div id="ldrDataContainer"><p>Memuat data...</p></div>

        <!-- FORM LDR -->
        <form id="ldrThresholdForm" method="POST" action="">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8'); ?>">
          <label for="ldrThreshold">Atur Threshold Intensitas Cahaya: <span id="ldrThresholdValue"><?php echo htmlspecialchars($ldr_threshold); ?></span></label><br>
          <input type="range" id="ldrThreshold" name="ldrthreshold" min="0" max="1023" value="<?php echo htmlspecialchars($ldr_threshold); ?>" oninput="document.getElementById('ldrThresholdValue').innerText = this.value;">
          <label for="room_name_ldr">Pilih Ruang:</label>
          <select id="room_name_ldr" name="room_id" required>
            <option value="">-- Pilih Ruang --</option>
            <?php foreach ($devices as $device): ?>
              <option value="<?php echo htmlspecialchars($device['id_ruang']); ?>" <?php echo ($device['nama'] === $first_room ? 'selected' : ''); ?>><?php echo htmlspecialchars($device['nama']); ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" name="save_ldr_threshold">Simpan Threshold</button>
        </form>
      </div>
    </div>
  </div>

  <div class="footer"><p>Hak Cipta &copy; 2025</p></div>

 
  <script>
    window.devices = <?php echo json_encode($devices, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
    window.rooms = <?php echo json_encode($room_ids, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
  </script>

 <script>(function () {
  'use strict';

  const devices = Array.isArray(window.devices) ? window.devices : [];
  const rooms = Array.isArray(window.rooms) ? window.rooms : [];

  function safeJSON(response) {
    return response.text().then(text => {
      try { return JSON.parse(text); }
      catch (e) {
        console.error("safeJSON: respon bukan JSON valid:", text);
        throw new Error("Respon server bukan JSON valid");
      }
    });
  }

  function showNotification(message) {
    const notification = document.createElement('div');
    notification.className = 'notification-popup';
    const text = document.createElement('p');
    text.textContent = message;
    notification.appendChild(text);
    document.body.appendChild(notification);
    setTimeout(() => {
      notification.classList.add('hide');
      notification.addEventListener('transitionend', () => notification.remove());
    }, 5000);
  }

  document.addEventListener('DOMContentLoaded', function () {
    // Delegated change listener
    document.body.addEventListener('change', function (event) {
      const target = event.target;
      if (!target) return;

      if (target.id === 'ldrThreshold' || target.id === 'tempThreshold') {
        const value = target.value;
        const type = target.id === 'ldrThreshold' ? 'ldr' : 'temp';
        devices.forEach(device => {
          if (device && device.ip_address_control) {
            const espURL = `http://${device.ip_address_control}/threshold?${type}=${encodeURIComponent(value)}`;
            fetch(espURL)
              .then(resp => {
                if (!resp.ok) throw new Error('ESP gagal merespons');
                return resp.text();
              })
              .then(txt => {
                console.log(`=> ${device.nama}: ${txt}`);
                showNotification(`📊 Threshold ${type.toUpperCase()} diatur ke ${value} (${device.nama})`);
              })
              .catch(err => {
                console.error(err);
                showNotification(`⚠️ Gagal kirim ke ${device.nama}`);
              });
          }
        });
      }
    });

    // Modal elements
    const suhuModal = document.getElementById('suhuModal');
    const ldrModal = document.getElementById('ldrModal');
    const kelembapanModal = document.getElementById('kelembapanModal');

    // Open buttons
    const suhuBtn = document.getElementById('suhuRuanganButton');
    const ldrBtn = document.getElementById('intensitasCahayaButton');
    const kelembapanBtn = document.getElementById('suhukelembapanButton');

    const suhuDataContainer = document.getElementById('suhuDataContainer');
    const ldrDataContainer = document.getElementById('ldrDataContainer');
    const kelembapanDataContainer = document.getElementById('kelembapanDataContainer');
    const ldrSummaryValue = document.getElementById('ldrSummaryValue');

    function updateLdrReadings() {
      fetch('service/getdataldr.php', { cache: 'no-store' })
        .then(response => {
          if (!response.ok) throw new Error(`HTTP ${response.status}`);
          return safeJSON(response);
        })
        .then(data => {
          if (!Array.isArray(data) || data.length === 0) {
            ldrSummaryValue.textContent = 'Belum tersedia';
            ldrDataContainer.textContent = 'Data intensitas cahaya ruangan belum tersedia.';
            return;
          }

          const latestReading = data[0].intensitas_cahaya;
          ldrSummaryValue.textContent = latestReading === null || latestReading === undefined
            ? 'Belum tersedia'
            : latestReading;

          ldrDataContainer.replaceChildren();
          data.forEach(item => {
            const row = document.createElement('p');
            const roomName = document.createElement('strong');
            roomName.textContent = `${item.nama_ruang}: `;
            row.append(roomName, document.createTextNode(
              item.intensitas_cahaya === null || item.intensitas_cahaya === undefined
                ? 'Belum tersedia'
                : item.intensitas_cahaya
            ));
            ldrDataContainer.appendChild(row);
          });
        })
        .catch(err => {
          console.error('Gagal memperbarui intensitas cahaya:', err);
          ldrSummaryValue.textContent = 'Gagal memuat';
          ldrDataContainer.textContent = `Gagal memuat data: ${err.message}`;
        });
    }

    updateLdrReadings();
    window.setInterval(updateLdrReadings, 5000);

    if (suhuBtn) {
      suhuBtn.addEventListener('click', () => {
        fetch('service/getdata.php').then(safeJSON)
          .then(data => {
            if (!Array.isArray(data) || data.length === 0) {
              suhuDataContainer.innerHTML = '<p>Data suhu ruangan belum tersedia.</p>';
            } else {
              let html = '';
              data.forEach(item => html += `<p><strong>${item.nama}:</strong> ${item.suhu}°C</p>`);
              suhuDataContainer.innerHTML = html;
            }
            suhuModal.style.display = 'block';
          })
          .catch(err => {
            console.error(err);
            suhuDataContainer.innerHTML = `<p class="error-message">Gagal memuat data: ${err.message}</p>`;
            suhuModal.style.display = 'block';
          });
      });
    }

    if (ldrBtn) {
      ldrBtn.addEventListener('click', () => {
        ldrModal.style.display = 'block';
        updateLdrReadings();
      });
    }

    if (kelembapanBtn) {
      kelembapanBtn.addEventListener('click', () => {
        fetch('service/getkelembapan.php').then(safeJSON)
          .then(data => {
            if (!Array.isArray(data) || data.length === 0) {
              kelembapanDataContainer.innerHTML = '<p>Tidak ada data kelembapan.</p>';
            } else {
              let html = '<ul>';
              data.forEach(item => html += `<li>${item.nama} - ${item.kelembapan}</li>`);
              html += '</ul>';
              kelembapanDataContainer.innerHTML = html;
            }
            kelembapanModal.style.display = 'block';
          })
          .catch(err => {
            console.error(err);
            kelembapanDataContainer.innerHTML = '<p>Error mengambil data kelembapan.</p>';
            kelembapanModal.style.display = 'block';
          });
      });
    }

    // Close buttons (data-target attribute)
    document.querySelectorAll('.close-modal-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        const target = btn.getAttribute('data-target');
        if (!target) return;
        const modal = document.querySelector(target);
        if (modal) modal.style.display = 'none';
      });
    });

    // Click outside to close
    window.addEventListener('click', (event) => {
      if (event.target === suhuModal) suhuModal.style.display = 'none';
      if (event.target === ldrModal) ldrModal.style.display = 'none';
      if (event.target === kelembapanModal) kelembapanModal.style.display = 'none';
    });

 
    window.openNav = function () {
      const sidebar = document.querySelector('.isi');
      const main = document.querySelector('.main-content');
      if (sidebar) sidebar.style.width = '250px';
      if (main) main.style.marginLeft = '250px';
    };
    window.closeNav = function () {
      const sidebar = document.querySelector('.isi');
      const main = document.querySelector('.main-content');
      if (sidebar) sidebar.style.width = '0';
      if (main) main.style.marginLeft = '0';
    };


    window.checkSchedules = function (roomIds) {
      if (!Array.isArray(roomIds)) return;
      roomIds.forEach(roomId => {
        fetch(`service/check_schedule.php?id_ruang=${encodeURIComponent(roomId)}`).then(safeJSON)
          .then(data => {
            if (data && data.status === 'success') showNotification(data.message);
          })
          .catch(err => console.error('Error fetching schedule:', err));
      });
    };

    // start schedule check if rooms provided
    if (Array.isArray(rooms) && rooms.length > 0) {
      setInterval(() => window.checkSchedules(rooms), 60000);
      // run once on load
      window.checkSchedules(rooms);
    }

  }); // end DOMContentLoaded
})();
</script>

</body>
</html>
