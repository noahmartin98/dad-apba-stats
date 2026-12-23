<?php
require __DIR__ . '/auth.php';
require_login();
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function too_long($s, $n) { return !preg_match('/^.{0,' . $n . '}$/us', $s); }   // character count, no mbstring needed
function clean($v) { return trim(preg_replace('/\s+/u', ' ', str_replace("\xC2\xA0", ' ', (string)$v))); }

$in = $_POST;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = clean($in['name'] ?? '');
    $abbr = strtoupper(clean($in['abbr'] ?? ''));
    try {
        if (!csrf_ok()) {
            $error = 'Your login expired. Reload the page and try again.';
        } elseif ($name === '' || $abbr === '') {
            $error = 'Enter both a team name and an abbreviation.';
        } elseif (too_long($name, 50)) {
            $error = 'The team name can be at most 50 characters.';
        } elseif (!preg_match('/^[A-Z0-9]{1,5}$/', $abbr)) {
            $error = 'The abbreviation must be 1 to 5 letters or numbers.';
        } else {
            $st = $conn->prepare('SELECT name, abbr FROM team WHERE name = ? OR abbr = ? LIMIT 1');
            $st->execute([$name, $abbr]);
            if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                $error = "That team (or abbreviation) is already taken: {$row['name']} ({$row['abbr']}).";
            } else {
                $conn->prepare('INSERT INTO team (name, abbr) VALUES (?, ?)')->execute([$name, $abbr]);
                header('Location: add_team.php?added=' . rawurlencode("$name ($abbr)"));
                exit;
            }
        }
    } catch (PDOException $e) {
        $error = 'Could not save: ' . $e->getMessage();
    }
}
$added = trim($_GET['added'] ?? '');
$teams = $conn->query('SELECT team_id, name, abbr FROM team ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Add a team</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
<main class="entry" style="max-width:640px">
  <h1>Add a team</h1>
  <div class="sub" style="color:var(--muted);margin-bottom:20px"><a href="/index.html">Home</a> · <a href="enter_game.php">Enter a game</a> · <a href="add_player.php">Add players</a> · <a href="roster.php">Rosters</a> · <?= logout_form() ?></div>

  <?php if ($added !== '' && !$error): ?><div id="status">Added <strong><?= h($added) ?></strong>. Add another below.</div><?php endif; ?>
  <?php if ($error): ?><div class="errors"><?= h($error) ?></div><?php endif; ?>

  <form method="post" autocomplete="off">
    <div class="fields">
      <label>Team name <input type="text" name="name" value="<?= h($in['name'] ?? '') ?>" maxlength="50" size="28" placeholder="Philadelphia Phillies" required autofocus></label>
      <label>Abbreviation <input type="text" name="abbr" value="<?= h($in['abbr'] ?? '') ?>" maxlength="5" size="6" placeholder="PHI" required></label>
    </div>
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <p style="margin-top:16px"><button type="submit" class="btn">Add team</button></p>
  </form>

  <h2>Teams (<?= count($teams) ?>)</h2>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Team</th><th>Abbr</th></tr></thead>
      <tbody>
        <?php foreach ($teams as $t): ?><tr><td><?= h($t['name']) ?></td><td><?= h($t['abbr']) ?></td></tr><?php endforeach; ?>
        <?php if (!$teams): ?><tr><td colspan="2">No teams yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</main>
</body>
</html>
