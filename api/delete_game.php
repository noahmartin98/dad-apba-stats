<?php
// Deletes one game and all of its stats (line score, team line, batting, pitching).
require __DIR__ . '/auth.php';
require_login();
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) {
    $gid = (int)($_POST['game_id'] ?? 0);
    if ($gid) {
        try {
            $conn->beginTransaction();
            $conn->prepare('DELETE FROM team_inning WHERE team_statline_id IN (SELECT team_statline_id FROM team_statline WHERE game_id = ?)')->execute([$gid]);
            foreach (['batting_statline', 'pitching_statline', 'team_statline', 'game'] as $table) {
                $conn->prepare("DELETE FROM $table WHERE game_id = ?")->execute([$gid]);
            }
            $conn->commit();
        } catch (PDOException $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            http_response_code(500);
            exit('Could not delete the game: ' . htmlspecialchars($e->getMessage()));
        }
    }
}
header('Location: games.php');
