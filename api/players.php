<?php
// $conn is a PDO connection created in database-connect.php
require_once __DIR__ . '/navbar.php';
require __DIR__ . '/database-connect.php';

$players = [];
$error = null;

try {
    $stmt = $conn->query('SELECT player_id, first_name, last_name FROM player ORDER BY last_name, first_name');
    $players = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Players</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
<?php site_nav(); ?>
  <main>
    <h1>Players</h1>
    <?php if (is_logged_in()): ?><p class="sub"><a href="add_player.php">+ Add players</a></p><?php endif; ?>

    <?php if ($error): ?>
      <div id="status">Could not load players: <?= htmlspecialchars($error) ?></div>
    <?php else: ?>
      <div class="toolbar">
        <div id="status"><?= count($players) ?> players</div>
        <input type="search" class="table-search" placeholder="Search players…" aria-label="Search players" autocomplete="off">
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>ID</th>
              <th>First name</th>
              <th>Last name</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($players as $p): ?>
              <tr>
                <td><?= htmlspecialchars($p['player_id']) ?></td>
                <td><a href="player.php?player_id=<?= (int)$p['player_id'] ?>"><?= htmlspecialchars($p['first_name']) ?></a></td>
                <td><a href="player.php?player_id=<?= (int)$p['player_id'] ?>"><?= htmlspecialchars($p['last_name']) ?></a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </main>
  <script src="/sort.js"></script>
</body>
</html>
