<?php
session_start();
header('Content-Type: application/json');

if (
    !isset($_SESSION['is_logged_in'], $_SESSION['user_id']) ||
    $_SESSION['is_logged_in'] !== true
) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Autentikasi diperlukan.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Metode permintaan tidak valid.']);
    exit;
}

$room_id = isset($_GET['id_ruang']) && is_string($_GET['id_ruang']) ? $_GET['id_ruang'] : '';
if ($room_id === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'ID ruang wajib diisi.']);
    exit;
}

require_once 'database.php';
$user_id = (int)$_SESSION['user_id'];
$stmt = $db->prepare("
    SELECT r.nama, r.on_time
    FROM rooms r
    INNER JOIN user_rooms ur ON ur.room_id = r.id_ruang
    WHERE r.id_ruang = ? AND ur.user_id = ?
    LIMIT 1
");
$stmt->bind_param('si', $room_id, $user_id);
$stmt->execute();
$room = $stmt->get_result()->fetch_assoc();
$stmt->close();
$db->close();

if (!$room) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Ruang tidak ditemukan.']);
    exit;
}

if (empty($room['on_time'])) {
    echo json_encode(['status' => 'no_schedule']);
    exit;
}

date_default_timezone_set('Asia/Jakarta');
$scheduled_time = strtotime(date('Y-m-d') . ' ' . $room['on_time']);
$seconds_until_schedule = $scheduled_time - time();

if ($seconds_until_schedule > 0 && $seconds_until_schedule <= 300) {
    $minutes_left = (int)ceil($seconds_until_schedule / 60);
    echo json_encode([
        'status' => 'success',
        'message' => "Perangkat di {$room['nama']} akan menyala dalam sekitar {$minutes_left} menit."
    ]);
} else {
    echo json_encode(['status' => 'no_notification']);
}
