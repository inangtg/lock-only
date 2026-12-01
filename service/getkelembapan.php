<?php
session_start();
include "database.php";
$username = $_SESSION['user_username'] ?? '';

$sql = "
    SELECT r.nama, r.kelembapan, r.timestamp
    FROM rooms r
    INNER JOIN user_rooms ur ON r.id_ruang = ur.room_id
    INNER JOIN users u ON ur.user_id = u.id
    WHERE u.username = ?
    ORDER BY r.timestamp DESC
    LIMIT 10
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
$db->close();
?>
