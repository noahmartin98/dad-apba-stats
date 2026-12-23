<?php
// $conn is a PDO connection created in database-connect.php
require __DIR__ . '/auth.php';
require __DIR__ . '/database-connect.php';
$isAdmin = is_logged_in();

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$games = [];
$error = null;

try {
    $stmt = $conn->query(
        "SELECT g.game_id, g.season, g.round, g.game_number, g.game_date, g.extras,
                ta.name AS away_name, a.team_id AS away_id, a.runs AS away_runs,
                th.name AS home_name, hm.team_id AS home_id, hm.runs AS home_runs
         FROM game g
         LEFT JOIN team_statline a  ON a.game_id  = g.game_id AND a.home_away  = 'A'
         LEFT JOIN team ta          ON ta.team_id = a.team_id
         LEFT JOIN team_statline hm ON hm.game_id = g.game_id AND hm.home_away = 'H'
         LEFT JOIN team th          ON th.team_id = hm.team_id
         ORDER BY g.season DESC, g.game_date DESC, g.game_id DESC"
    );
    $games = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Games</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
  <main>
    <h1>Games</h1>
    <p class="sub"><a href="/index.html">Home</a></p>

    <?php if ($error): ?>
      <div id="status">Could not load games: <?= h($error) ?></div>
    <?php else: ?>
      <div id="status"><?= count($games) ?> games</div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Date</th>
              <th>Away</th>
              <th>Home</th>
              <th>Final</th>
              <th>Notes</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($games as $g): ?>
              <?php
                $notes = [];
                if ($g['round']) $notes[] = $g['round'] . ($g['game_number'] ? ' Game ' . $g['game_number'] : '');
                if ($g['extras']) $notes[] = $g['extras'] . ' innings';
                $hasScore = $g['away_runs'] !== null && $g['home_runs'] !== null;
              ?>
              <tr>
                <td><?= $g['game_date'] ? h(date('M j, Y', strtotime($g['game_date']))) : h($g['season']) ?></td>
                <td><?php if ($g['away_id']): ?><a href="team.php?team_id=<?= (int)$g['away_id'] ?>"><?= h($g['away_name']) ?></a><?php else: ?>?<?php endif; ?></td>
                <td><?php if ($g['home_id']): ?><a href="team.php?team_id=<?= (int)$g['home_id'] ?>"><?= h($g['home_name']) ?></a><?php else: ?>?<?php endif; ?></td>
                <td><?= $hasScore ? h($g['away_runs']) . ' – ' . h($g['home_runs']) : '—' ?></td>
                <td><?= h(implode(' · ', $notes)) ?></td>
                <td><a href="box_score.php?game_id=<?= (int)$g['game_id'] ?>">Box score</a><?php if ($isAdmin): ?> · <a href="enter_game.php?game_id=<?= (int)$g['game_id'] ?>">Edit</a><?php endif; ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </main>
</body>
</html>
