<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respondJson($statusCode, $payload)
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respondJson(405, ['ok' => false, 'error' => 'method_not_allowed']);
}

$expectedApiKey = getenv('ESP32_API_KEY');
if ($expectedApiKey === false || strlen($expectedApiKey) < 32) {
    respondJson(503, ['ok' => false, 'error' => 'api_key_not_configured']);
}

$providedApiKey = isset($_SERVER['HTTP_X_API_KEY']) ? $_SERVER['HTTP_X_API_KEY'] : '';
if (!is_string($providedApiKey) || !hash_equals($expectedApiKey, $providedApiKey)) {
    respondJson(401, ['ok' => false, 'error' => 'unauthorized']);
}

$contentType = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
if (stripos($contentType, 'application/json') !== 0) {
    respondJson(415, ['ok' => false, 'error' => 'content_type_must_be_json']);
}

$requestBody = file_get_contents('php://input');
if ($requestBody === false || strlen($requestBody) > 2048) {
    respondJson(400, ['ok' => false, 'error' => 'invalid_request_body']);
}

$payload = json_decode($requestBody, true);
if (json_last_error() !== JSON_ERROR_NONE || !is_array($payload)) {
    respondJson(400, ['ok' => false, 'error' => 'invalid_json']);
}

$roomId = isset($payload['id_ruang']) && is_string($payload['id_ruang'])
    ? trim($payload['id_ruang'])
    : '';

// suhu dan kelembapan OPSIONAL: jika tidak dikirim, nilai lama di database dipertahankan.
// Jika dikirim, nilainya tetap harus valid.
$hasTemperature = array_key_exists('suhu', $payload) && $payload['suhu'] !== null;
$hasHumidity = array_key_exists('kelembapan', $payload) && $payload['kelembapan'] !== null;

$temperature = $hasTemperature && is_numeric($payload['suhu'])
    ? (float) $payload['suhu']
    : null;
$humidity = $hasHumidity && is_numeric($payload['kelembapan'])
    ? (float) $payload['kelembapan']
    : null;
$brightness = isset($payload['kecerahan'])
    ? filter_var($payload['kecerahan'], FILTER_VALIDATE_INT)
    : false;

if (!preg_match('/^[A-Za-z0-9_-]{1,20}$/', $roomId)) {
    respondJson(400, ['ok' => false, 'error' => 'invalid_id_ruang']);
}

if ($hasTemperature && ($temperature === null || !is_finite($temperature) || $temperature < -40 || $temperature > 125)) {
    respondJson(400, ['ok' => false, 'error' => 'invalid_suhu']);
}

if ($hasHumidity && ($humidity === null || !is_finite($humidity) || $humidity < 0 || $humidity > 100)) {
    respondJson(400, ['ok' => false, 'error' => 'invalid_kelembapan']);
}

if ($brightness === false || $brightness < 0 || $brightness > 1023) {
    respondJson(400, ['ok' => false, 'error' => 'invalid_kecerahan']);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    require __DIR__ . '/database.php';

    // COALESCE: parameter NULL (tidak dikirim) -> kolom tetap memakai nilai lamanya.
    $stmt = $db->prepare(
        'UPDATE rooms SET suhu = COALESCE(?, suhu), kelembapan = COALESCE(?, kelembapan), kecerahan = ? WHERE id_ruang = ?'
    );
    $stmt->bind_param('ddis', $temperature, $humidity, $brightness, $roomId);
    $stmt->execute();
    $updatedRows = $stmt->affected_rows;
    $stmt->close();

    if ($updatedRows === 0) {
        $check = $db->prepare('SELECT id_ruang FROM rooms WHERE id_ruang = ? LIMIT 1');
        $check->bind_param('s', $roomId);
        $check->execute();
        $check->bind_result($existingRoomId);
        $roomExists = $check->fetch();
        $check->close();

        if (!$roomExists) {
            $db->close();
            respondJson(404, ['ok' => false, 'error' => 'room_not_found']);
        }
    }

    $db->close();
} catch (mysqli_sql_exception $exception) {
    error_log('ESP32 sensor update failed: ' . $exception->getMessage());
    respondJson(500, ['ok' => false, 'error' => 'database_error']);
}

respondJson(200, [
    'ok' => true,
    'id_ruang' => $roomId,
    'suhu' => $temperature,
    'kelembapan' => $humidity,
    'kecerahan' => $brightness,
]);