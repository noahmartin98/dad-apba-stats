<?php
// Manage which players are on each team's roster for a season.
require __DIR__ . '/auth.php';
require_login();
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$season = (int)($_REQUEST['season'] ?? 0);
if ($season < 1900 || $season > 2100) $season = (int)($conn->query('SELECT MAX(season) FROM game')->fetchColumn() ?: 2023);
$teamId = (int)($_REQUEST['team_id'] ?? 0);
$teams = $conn->query('SELECT team_id, name, abbr FROM team ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
$teamById = [];
foreach ($teams as $t) $teamById[(int)$t['team_id']] = $t;
if ($teamId && !isset($teamById[$teamId])) $teamId = 0;

$error = null;
$msg = trim($_GET['msg'] ?? '');
try { $conn->query('SELECT 1 FROM roster LIMIT 1'); }
catch (PDOException $e) { $error = 'The roster table is missing. Run roster.sql in Workbench first.'; }

if (!$error && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $error = 'Your login expired. Reload the page and try again.';
    } elseif (!$teamId) {
        $error = 'Pick a team first.';
    } else {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        $action = $_POST['action'] ?? '';
        try {
            if (!$ids) {
                $msg = 'Nothing was selected.';
            } elseif ($action === 'add') {
                $st = $conn->prepare('INSERT IGNORE INTO roster (season, player_id, team_id) VALUES (?, ?, ?)');
                $conn->beginTransaction();
                foreach ($ids as $pid) $st->execute([$season, $pid, $teamId]);
                $conn->commit();
                $msg = 'Added ' . count($ids) . ' player' . (count($ids) === 1 ? '' : 's') . '.';
            } elseif ($action === 'remove') {
                $st = $conn->prepare('DELETE FROM roster WHERE season = ? AND team_id = ? AND player_id = ?');
                $conn->beginTransaction();
                foreach ($ids as $pid) $st->execute([$season, $teamId, $pid]);
                $conn->commit();
                $msg = 'Removed ' . count($ids) . ' player' . (count($ids) === 1 ? '' : 's') . '.';
            }
            header('Location: roster.php?season=' . $season . '&team_id=' . $teamId . '&msg=' . urlencode($msg)); exit;
        } catch (PDOException $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            $error = 'Could not save: ' . $e->getMessage();
        }
    }
}

$counts = []; $free = []; $onRoster = [];
if (!$error) {
    $st = $conn->prepare('SELECT team_id, COUNT(*) FROM roster WHERE season = ? GROUP BY team_id');
    $st->execute([$season]);
    foreach ($st->fetchAll(PDO::FETCH_NUM) as $r) $counts[(int)$r[0]] = (int)$r[1];

    $st = $conn->prepare('SELECT player_id, first_name, last_name FROM player
                          WHERE player_id NOT IN (SELECT player_id FROM roster WHERE season = ?)
                          ORDER BY last_name, first_name');
    $st->execute([$season]);
    $free = $st->fetchAll(PDO::FETCH_ASSOC);

    if ($teamId) {
        $st = $conn->prepare('SELECT p.player_id, p.first_name, p.last_name FROM roster r
                              JOIN player p ON p.player_id = r.player_id
                              WHERE r.season = ? AND r.team_id = ? ORDER BY p.last_name, p.first_name');
        $st->execute([$season, $teamId]);
        $onRoster = $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Rosters</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
<main class="entry" style="max-width:900px">
  <h1>Rosters</h1>
  <div class="sub" style="color:var(--muted);margin-bottom:20px"><a href="/index.html">Home</a> · <a href="enter_game.php">Enter a game</a> · <a href="add_player.php">Add players</a> · <a href="add_team.php">Add a team</a> · <?= logout_form() ?></div>

  <?php if ($error): ?><div class="errors"><?= h($error) ?></div><?php endif; ?>
  <?php if ($msg !== '' && !$error): ?><div id="status"><?= h($msg) ?></div><?php endif; ?>

  <?php if (!$error || $teams): ?>
  <form method="get" class="fields" style="align-items:flex-end">
    <label>Season <input type="text" name="season" value="<?= (int)$season ?>" size="5"></label>
    <label>Team <select name="team_id" onchange="this.form.submit()">
      <option value="">— all teams —</option>
      <?php foreach ($teams as $t): ?><option value="<?= (int)$t['team_id'] ?>"<?= (int)$t['team_id'] === $teamId ? ' selected' : '' ?>><?= h($t['name']) ?></option><?php endforeach; ?>
    </select></label>
    <button class="btn small" type="submit">Show</button>
  </form>
  <?php endif; ?>

  <?php if (!$error && !$teamId): ?>
    <h2><?= (int)$season ?> rosters</h2>
    <div class="table-wrap"><table>
      <thead><tr><th>Team</th><th>Players on roster</th></tr></thead>
      <tbody>
        <?php foreach ($teams as $t): ?><tr><td><a href="roster.php?season=<?= (int)$season ?>&team_id=<?= (int)$t['team_id'] ?>"><?= h($t['name']) ?></a></td><td><?= (int)($counts[(int)$t['team_id']] ?? 0) ?></td></tr><?php endforeach; ?>
        <?php if (!$teams): ?><tr><td colspan="2">No teams yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <p class="hint"><?= count($free) ?> player<?= count($free) === 1 ? ' is' : 's are' ?> not on any <?= (int)$season ?> roster yet. Pick a team to assign them.</p>
  <?php endif; ?>

  <?php if (!$error && $teamId): ?>
    <h2><?= h($teamById[$teamId]['name']) ?> · <?= (int)$season ?> roster (<?= count($onRoster) ?>)</h2>
    <?php if ($onRoster): ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="season" value="<?= (int)$season ?>"><input type="hidden" name="team_id" value="<?= $teamId ?>">
      <div class="checks"><?php foreach ($onRoster as $p): ?><label><input type="checkbox" name="ids[]" value="<?= (int)$p['player_id'] ?>"> <?= h($p['last_name'] . ', ' . $p['first_name']) ?></label><?php endforeach; ?></div>
      <p><button class="btn small" type="submit" name="action" value="remove">Remove selected from this roster</button></p>
    </form>
    <?php else: ?><p class="hint">No players on this roster yet.</p><?php endif; ?>

    <h2>Add players (<?= count($free) ?> not on any <?= (int)$season ?> roster)</h2>
    <?php if ($free): ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="season" value="<?= (int)$season ?>"><input type="hidden" name="team_id" value="<?= $teamId ?>">
      <p><input type="text" id="filter" placeholder="Filter by name…" size="24"></p>
      <div class="checks" id="free"><?php foreach ($free as $p): ?><label><input type="checkbox" name="ids[]" value="<?= (int)$p['player_id'] ?>"> <?= h($p['last_name'] . ', ' . $p['first_name']) ?></label><?php endforeach; ?></div>
      <p><button class="btn" type="submit" name="action" value="add">Add selected to <?= h($teamById[$teamId]['name']) ?></button></p>
    </form>
    <?php else: ?><p class="hint">Every player is already on a roster. To move someone, remove him from his current team first.</p><?php endif; ?>
  <?php endif; ?>
</main>
<script>
  var f = document.getElementById('filter');
  if (f) f.addEventListener('input', function () {
    var q = f.value.toLowerCase();
    document.querySelectorAll('#free label').forEach(function (l) { l.style.display = l.textContent.toLowerCase().indexOf(q) > -1 ? '' : 'none'; });
  });
</script>
</body>
</html>
