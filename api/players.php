<?php
header('Content-Type: application/json');

// Assumes this file creates a mysqli connection called $conn
require __DIR__ . '/database-connect.php';

$sql = 'SELECT player_id, first_name, last_name FROM player ORDER BY last_name, first_name';
$result = mysqli_query($conn, $sql);

if (!$result) {
    http_response_code(500);
    echo json_encode(['error' => 'Query failed']);
    exit;
}

$players = [];
while ($row = mysqli_fetch_assoc($result)) {
    $players[] = $row;
}

echo json_encode($players, JSON_UNESCAPED_UNICODE);
