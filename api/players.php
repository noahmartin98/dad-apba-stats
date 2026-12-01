<?php
// Assumes this file creates a mysqli connection called $conn
require __DIR__ . '/database-connect.php';

$sql = 'SELECT player_id, first_name, last_name FROM player ORDER BY last_name, first_name';
$result = mysqli_query($conn, $sql);

$players = [];
$error = null;

if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $players[] = $row;
    }
} else {
    $error = mysqli_error($conn);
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
  <main>
    <h1>Players</h1>
    <p class="sub"><a href="/index.html">Home</a></p>

    <?php if ($error): ?>
      <div id="status">Could not load players: <?= htmlspecialchars($error) ?></div>
    <?php else: ?>
      <div id="status"><?= count($players) ?> players</div>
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
                <td><?= htmlspecialchars($p['first_name']) ?></td>
                <td><?= htmlspecialchars($p['last_name']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </main>
</body>
</html>
