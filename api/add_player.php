<?php
require __DIR__ . '/auth.php';
require_login();
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function too_long($s, $n) { return !preg_match('/^.{0,' . $n . '}$/us', $s); }   // character count, no mbstring needed
function clean($v) { return trim(preg_replace('/\s+/u', ' ', str_replace("\xC2\xA0", ' ', (string)$v))); }

// "First Last", "Last, First", or two tab-separated columns (copied from a spreadsheet)
function parse_line($raw) {
    if (strpos($raw, "\t") !== false) {
        $p = explode("\t", $raw);
        $first = clean($p[0]); $last = clean(implode(' ', array_slice($p, 1)));
    } elseif (strpos($raw, ',') !== false) {
        $p = explode(',', $raw, 2);
        $last = clean($p[0]); $first = clean($p[1]);
    } else {
        $c = clean($raw); $sp = strpos($c, ' ');
        if ($sp === false) return null;
        $first = substr($c, 0, $sp); $last = substr($c, $sp + 1);
    }
    return ($first !== '' && $last !== '') ? [$first, $last] : null;
}

$in = $_POST;
$error = null;
$teams = $conn->query('SELECT team_id, name FROM team ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
$rTeam = 0; $rSeason = 2023; $rName = '';
$added = $skipped = [];
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!csrf_ok()) {
            $error = 'Your login expired. Reload the page and try again.';
        } else {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)($in['names'] ?? ''))), 'strlen'));
            $rTeam = (int)($in['roster_team'] ?? 0);
            $rSeason = (int)($in['roster_season'] ?? 0);
            foreach ($teams as $t) if ((int)$t['team_id'] === $rTeam) $rName = $t['name'];
            if ($rTeam && ($rName === '' || $rSeason < 1900 || $rSeason > 2100)) {
                $error = 'Pick a valid team and season for the roster.';
            } elseif (!$lines) {
                $error = 'Enter at least one name.';
            } elseif (count($lines) > 200) {
                $error = 'Please add 200 players or fewer at a time.';
            } else {
                $parsed = []; $bad = [];
                foreach ($lines as $ln) {
                    $p = parse_line($ln);
                    if (!$p || too_long($p[0], 50) || too_long($p[1], 50)) $bad[] = $ln; else $parsed[] = $p;
                }
                if ($bad) {
                    $error = 'Nothing was added. These lines need a first and last name (up to 50 characters each): ' . implode('; ', $bad);
                } else {
                    $force = !empty($in['force']);
                    $seen = [];
                    $conn->beginTransaction();
                    $chk = $conn->prepare('SELECT COUNT(*) FROM player WHERE first_name = ? AND last_name = ?');
                    $ins = $conn->prepare('INSERT INTO player (first_name, last_name) VALUES (?, ?)');
                    foreach ($parsed as [$f, $l]) {
                        $key = strtolower("$f|$l");
                        if (isset($seen[$key])) { $skipped[] = "$f $l (listed twice)"; continue; }
                        $seen[$key] = 1;
                        $chk->execute([$f, $l]);
                        if ($chk->fetchColumn() > 0 && !$force) { $skipped[] = "$f $l (already in the database)"; continue; }
                        $ins->execute([$f, $l]);
                        if ($rTeam) {
                            $conn->prepare('INSERT IGNORE INTO roster (season, player_id, team_id) VALUES (?, ?, ?)')
                                 ->execute([$rSeason, (int)$conn->lastInsertId(), $rTeam]);
                        }
                        $added[] = "$f $l";
                    }
                    $conn->commit();
                    $done = true;
                }
            }
        }
    } catch (PDOException $e) {
        if ($conn->inTransaction()) $conn->rollBack();
        $error = 'Could not save, nothing was added: ' . $e->getMessage();
        $added = $skipped = []; $done = false;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Add players</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
<main class="entry" style="max-width:720px">
  <h1>Add players</h1>
  <div class="sub" style="color:var(--muted);margin-bottom:20px"><a href="/index.html">Home</a> · <a href="enter_game.php">Enter a game</a> · <a href="add_team.php">Add a team</a> · <a href="roster.php">Rosters</a> · <a href="players.php">All players</a> · <?= logout_form() ?></div>

  <?php if ($error): ?><div class="errors"><?= h($error) ?></div><?php endif; ?>
  <?php if ($done): ?>
    <div id="status">
      <?php if ($added): ?>Added <strong><?= count($added) ?></strong> player<?= count($added) === 1 ? '' : 's' ?>: <?= h(implode(', ', $added)) ?>.
      <?php else: ?>No new players were added.<?php endif; ?>
      <?php if ($added && $rTeam): ?><br>They were also added to the <?= h($rName) ?> <?= (int)$rSeason ?> roster.<?php endif; ?>
      <?php if ($skipped): ?><br>Skipped <?= count($skipped) ?>: <?= h(implode(', ', $skipped)) ?>.<?php endif; ?>
    </div>
  <?php endif; ?>

  <form method="post" autocomplete="off">
    <label style="display:block">One player per line
      <textarea name="names" rows="10" required style="width:100%;margin-top:6px;padding:10px;font:inherit;border:1px solid var(--border);border-radius:8px;background:var(--surface);color:var(--text);box-sizing:border-box" placeholder="Bryce Harper&#10;Kyle Schwarber&#10;Realmuto, J.T."><?= h($done ? '' : ($in['names'] ?? '')) ?></textarea>
    </label>
    <p class="hint">Write each name as <em>First Last</em> or <em>Last, First</em>. You can also paste two columns (first name, last name) straight from a spreadsheet. Names already in the database are skipped.</p>
    <div class="fields">
      <label>Also add them to the roster of (optional)
        <select name="roster_team"><option value="">— no team —</option>
          <?php foreach ($teams as $t): ?><option value="<?= (int)$t['team_id'] ?>"<?= (int)($in['roster_team'] ?? 0) === (int)$t['team_id'] ? ' selected' : '' ?>><?= h($t['name']) ?></option><?php endforeach; ?>
        </select></label>
      <label>Season <input type="text" name="roster_season" value="<?= h($in['roster_season'] ?? '2023') ?>" size="5"></label>
    </div>
    <p><label style="flex-direction:row;align-items:center;gap:8px"><input type="checkbox" name="force" value="1"> Add a name even if a player with the same name already exists (a different person)</label></p>
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <p style="margin-top:16px"><button type="submit" class="btn">Add players</button></p>
  </form>
</main>
</body>
</html>
