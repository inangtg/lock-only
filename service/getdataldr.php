<?php
session_start();
header('Content-Type: application/json');

include "database.php";


if (!isset($_SESSION['user_username'])) {
    echo json_encode([]);
    exit;
}
$username = $_SESSION['user_username'];


$sql = "
    SELECT r.nama AS nama_ruang, 
           r.kecerahan AS intensitas_cahaya, 
           r.timestamp AS timestamp
    FROM rooms r
    JOIN user_rooms ur ON r.id_ruang = ur.room_id
    JOIN users u ON ur.user_id = u.id
    WHERE u.username = ?
    ORDER BY r.timestamp DESC, r.nama ASC
";

$stmt = $db->prepare($sql);
$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();

$data = [];
while ($row = $result->fetch_assoc()) {
    $data[] = $row;
}

echo json_encode($data);

$stmt->close();

?>
