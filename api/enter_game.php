<?php
require __DIR__ . '/auth.php';
require_login();
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

$players = $conn->query('SELECT player_id, first_name, last_name FROM player ORDER BY last_name, first_name')->fetchAll(PDO::FETCH_ASSOC);
$teamList = $conn->query('SELECT team_id, name FROM team ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);

// Rosters (season -> team -> player ids). If the roster table isn't set up yet, dropdowns just show everyone.
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$allPlayers = array_map(fn($p) => [(int)$p['player_id'], $p['last_name'] . ', ' . $p['first_name']], $players);
$rosterMap = [];
try {
    foreach ($conn->query('SELECT r.season, r.team_id, r.player_id FROM roster r JOIN player p ON p.player_id = r.player_id
                           ORDER BY p.last_name, p.first_name')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rosterMap[(int)$r['season']][(int)$r['team_id']][] = (int)$r['player_id'];
    }
} catch (PDOException $e) { /* no roster table yet */ }
$rounds = ['Wild Card', 'Division Series', 'Championship Series', 'World Series'];
$positions = ['', 'P','C','1B','2B','3B','SS','LF','CF','RF','DH','PH','PR'];
$bcols = ['at_bats'=>'AB','runs'=>'R','hits'=>'H','rbi'=>'RBI','doubles'=>'2B','triples'=>'3B','home_runs'=>'HR','stolen_bases'=>'SB','strikeouts'=>'SO','walks'=>'BB','errors'=>'E'];
$pnum  = ['strikeouts'=>'SO','walks'=>'BB','earned_runs'=>'ER','runs'=>'R','hits'=>'H','hit_by_pitch'=>'HBP','wild_pitches'=>'WP','errors'=>'E'];

$in = $_POST;
$errors = [];

// number 0-99 (blank = 0)
function n($v, $label, &$errors) {
    $v = trim((string)$v);
    if ($v === '') return 0;
    if (!preg_match('/^\d+$/', $v) || (int)$v > 99) { $errors[] = "$label must be a whole number from 0 to 99."; return 0; }
    return (int)$v;
}
function ins($conn, $table, $data) {
    $sql = "INSERT INTO $table (" . implode(',', array_keys($data)) . ') VALUES (' . implode(',', array_fill(0, count($data), '?')) . ')';
    $conn->prepare($sql)->execute(array_values($data));
    return (int)$conn->lastInsertId();
}

// Editing an existing game? (?game_id=N loads it into the form; saving replaces its stats)
$editId = (int)($_GET['game_id'] ?? $_POST['game_id'] ?? 0);
$editGame = null;
if ($editId) {
    $st = $conn->prepare('SELECT * FROM game WHERE game_id = ?');
    $st->execute([$editId]);
    $editGame = $st->fetch(PDO::FETCH_ASSOC);
    if (!$editGame) { http_response_code(404); exit('Game not found.'); }
}
if ($editGame && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $in = ['season' => $editGame['season'], 'game_date' => $editGame['game_date'] ?? '', 'round' => $editGame['round'] ?? '',
           'game_number' => $editGame['game_number'] ?? '', 'game_id' => $editId];
    $st = $conn->prepare('SELECT * FROM team_statline WHERE game_id = ?');
    $st->execute([$editId]);
    $haOfTeam = []; $haOfLine = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $ha = $r['home_away'];
        $haOfTeam[(int)$r['team_id']] = $ha; $haOfLine[(int)$r['team_statline_id']] = $ha;
        $in['team_id'][$ha] = $r['team_id'];
        $in['hits'][$ha] = $r['hits'] ?: '';
        $in['err'][$ha] = $r['errors'] ?: '';
        $in['inn'][$ha] = [];
    }
    $st = $conn->prepare('SELECT ti.* FROM team_inning ti JOIN team_statline ts ON ts.team_statline_id = ti.team_statline_id
                          WHERE ts.game_id = ? ORDER BY ti.inning');
    $st->execute([$editId]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $ha = $haOfLine[(int)$r['team_statline_id']] ?? null;
        if ($ha) $in['inn'][$ha][(int)$r['inning'] - 1] = (string)$r['runs'];
    }
    foreach (['A', 'H'] as $ha) {
        if (empty($in['inn'][$ha])) continue;
        $n = max(array_keys($in['inn'][$ha])) + 1;
        for ($i = 0; $i < $n; $i++) if (!isset($in['inn'][$ha][$i])) $in['inn'][$ha][$i] = '';
        ksort($in['inn'][$ha]);
    }
    $st = $conn->prepare('SELECT * FROM batting_statline WHERE game_id = ? ORDER BY batting_order, batting_statline_id');
    $st->execute([$editId]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $ha = $haOfTeam[(int)$r['team_id']] ?? null;
        if (!$ha) continue;
        $row = ['order' => $r['batting_order'], 'player_id' => $r['player_id'], 'position' => $r['position'] ?? ''];
        foreach ($bcols as $c => $_) $row[$c] = $r[$c] ?: '';
        $in['bat'][$ha][] = $row;
    }
    $st = $conn->prepare('SELECT * FROM pitching_statline WHERE game_id = ? ORDER BY pitching_statline_id');
    $st->execute([$editId]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $ha = $haOfTeam[(int)$r['team_id']] ?? null;
        if (!$ha) continue;
        $row = ['player_id' => $r['player_id'], 'ip' => number_format((float)$r['innings_pitched'], 1, '.', ''),
                'w' => $r['win'], 'l' => $r['loss'], 'sv' => $r['save_credit']];
        foreach ($pnum as $c => $_) $row[$c] = $r[$c] ?: '';
        $in['pit'][$ha][] = $row;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) {
        $errors[] = 'Your login expired. Reload the page and try again.';
    } else {
        $season = (int)($in['season'] ?? 0);
        if ($season < 1900 || $season > 2100) $errors[] = 'Season must be a year.';
        $date = trim($in['game_date'] ?? '');
        if ($date !== '' && !DateTime::createFromFormat('Y-m-d', $date)) $errors[] = 'Date is not valid.';
        $round = trim($in['round'] ?? '');
        if ($round !== '' && !in_array($round, $rounds, true)) $errors[] = 'Pick a valid round.';
        $gnum = trim($in['game_number'] ?? '') === '' ? null : n($in['game_number'], 'Game #', $errors);

        $tid = ['A' => (int)($in['team_id']['A'] ?? 0), 'H' => (int)($in['team_id']['H'] ?? 0)];
        if (!$tid['A'] || !$tid['H']) $errors[] = 'Pick both teams.';
        elseif ($tid['A'] === $tid['H']) $errors[] = 'The teams must be different.';

        // Line score: a blank box counts as 0. The game is as long as the last inning with anything typed (at least 9).
        $vals = []; $last = 9; $any = false;
        foreach (['A', 'H'] as $ha) {
            $vals[$ha] = [];
            foreach (($in['inn'][$ha] ?? []) as $i => $val) {
                $val = trim((string)$val);
                $vals[$ha][$i + 1] = $val === '' ? null : n($val, "Line score ($ha) inning " . ($i + 1), $errors);
                if ($val !== '') { $any = true; $last = max($last, $i + 1); }
            }
        }
        if (!$any) $errors[] = 'Enter the line score.';
        $totalInn = $last;
        $runs = ['A' => [], 'H' => []];
        for ($i = 1; $i <= $totalInn; $i++) $runs['A'][$i] = $vals['A'][$i] ?? 0;
        for ($i = 1; $i < $totalInn; $i++)  $runs['H'][$i] = $vals['H'][$i] ?? 0;
        // Last inning: a blank home box means it didn't bat (X) when it was already ahead, otherwise 0
        $homeLast = $vals['H'][$totalInn] ?? null;
        if ($homeLast !== null) $runs['H'][$totalInn] = $homeLast;
        elseif (array_sum($runs['H']) <= array_sum($runs['A'])) $runs['H'][$totalInn] = 0;

        $team = [];
        foreach (['A', 'H'] as $ha) {
            $team[$ha] = ['runs' => array_sum($runs[$ha]),
                          'hits' => n($in['hits'][$ha] ?? '', "Team hits ($ha)", $errors),
                          'errors' => n($in['err'][$ha] ?? '', "Team errors ($ha)", $errors)];
        }

        // Batting and pitching rows
        $bat = []; $pit = []; $seenB = []; $seenP = [];
        foreach (['A', 'H'] as $ha) {
            foreach (($in['bat'][$ha] ?? []) as $r) {
                $pid = (int)($r['player_id'] ?? 0);
                if (!$pid) continue;
                if (isset($seenB[$pid])) { $errors[] = 'A player is listed twice in the batting lines.'; continue; }
                $seenB[$pid] = 1;
                $ord = (int)($r['order'] ?? 0);
                if ($ord < 1 || $ord > 9) $errors[] = 'Every batter needs a lineup spot (1-9).';
                $pos = $r['position'] ?? '';
                if (!in_array($pos, $positions, true)) { $errors[] = 'Bad position.'; $pos = ''; }
                $row = ['game_id' => 0, 'player_id' => $pid, 'team_id' => $tid[$ha], 'batting_order' => $ord,
                        'position' => $pos === '' ? null : $pos];
                foreach ($bcols as $c => $label) $row[$c] = n($r[$c] ?? '', "Batting $label", $errors);
                $bat[] = $row;
            }
            $starterDone = false;   // the first pitcher listed for a team is the starter
            foreach (($in['pit'][$ha] ?? []) as $r) {
                $pid = (int)($r['player_id'] ?? 0);
                if (!$pid) continue;
                if (isset($seenP[$pid])) { $errors[] = 'A player is listed twice in the pitching lines.'; continue; }
                $seenP[$pid] = 1;
                $gs = $starterDone ? 0 : 1; $starterDone = true;
                $ip = trim((string)($r['ip'] ?? ''));
                if ($ip === '') $ip = '0';
                if ($ip[0] === '.') $ip = '0' . $ip;   // ".2" means 0.2
                if (!preg_match('/^\d{1,2}(\.[012])?$/', $ip)) { $errors[] = "Innings pitched \"$ip\" is not valid (use 6.1 or 6.2, never .3+)."; $ip = '0'; }
                $row = ['game_id' => 0, 'player_id' => $pid, 'team_id' => $tid[$ha],
                        'game_started' => $gs, 'innings_pitched' => $ip, 'win' => isset($r['w']) ? 1 : 0, 'loss' => isset($r['l']) ? 1 : 0, 'save_credit' => isset($r['sv']) ? 1 : 0];
                foreach ($pnum as $c => $label) $row[$c] = n($r[$c] ?? '', "Pitching $label", $errors);
                $pit[] = $row;
            }
        }

        if (!$errors) {
            try {
                $conn->beginTransaction();
                $gameRow = ['season' => $season, 'round' => $round === '' ? null : $round,
                    'game_number' => $gnum, 'game_date' => $date === '' ? null : $date,
                    'extras' => $totalInn > 9 ? $totalInn : null];
                if ($editGame) {
                    // Replace the game's stats: update the game row, clear its old lines, then re-add everything below
                    $gid = $editId;
                    $conn->prepare('UPDATE game SET season = ?, round = ?, game_number = ?, game_date = ?, extras = ? WHERE game_id = ?')
                         ->execute([$gameRow['season'], $gameRow['round'], $gameRow['game_number'], $gameRow['game_date'], $gameRow['extras'], $gid]);
                    $conn->prepare('DELETE FROM team_inning WHERE team_statline_id IN (SELECT team_statline_id FROM team_statline WHERE game_id = ?)')->execute([$gid]);
                    foreach (['batting_statline', 'pitching_statline', 'team_statline'] as $table) {
                        $conn->prepare("DELETE FROM $table WHERE game_id = ?")->execute([$gid]);
                    }
                } else {
                    $gid = ins($conn, 'game', $gameRow);
                }
                foreach (['A', 'H'] as $ha) {
                    $tsid = ins($conn, 'team_statline', ['game_id' => $gid, 'team_id' => $tid[$ha], 'home_away' => $ha,
                        'runs' => $team[$ha]['runs'], 'hits' => $team[$ha]['hits'], 'errors' => $team[$ha]['errors']]);
                    foreach ($runs[$ha] as $inning => $r) ins($conn, 'team_inning', ['team_statline_id' => $tsid, 'inning' => $inning, 'runs' => $r]);
                }
                foreach ($bat as $row) { $row['game_id'] = $gid; ins($conn, 'batting_statline', $row); }
                foreach ($pit as $row) { $row['game_id'] = $gid; ins($conn, 'pitching_statline', $row); }
                $conn->commit();
                header('Location: box_score.php?game_id=' . $gid); exit;
            } catch (Throwable $e) {
                if ($conn->inTransaction()) $conn->rollBack();
                $errors[] = 'Could not save, nothing was written: ' . $e->getMessage();
            }
        }
    }
}

// ---------- form helpers ----------
function sel($name, $items, $idKey, $labelFn, $cur) {
    $o = '<option value="">—</option>';
    foreach ($items as $it) $o .= '<option value="' . (int)$it[$idKey] . '"' . ((int)$cur === (int)$it[$idKey] ? ' selected' : '') . '>' . h($labelFn($it)) . '</option>';
    return '<select name="' . $name . '">' . $o . '</select>';
}
function numIn($name, $val, $extra = '') {
    return '<input type="text" inputmode="numeric" maxlength="2" name="' . $name . '" value="' . h($val) . '" ' . $extra . '>';
}
function batRow($ha, $i, $r, $players, $positions, $bcols) {
    $p = "bat[$ha][$i]";
    $o = '';
    for ($k = 1; $k <= 9; $k++) $o .= '<option value="' . $k . '"' . ((int)($r['order'] ?? 0) === $k ? ' selected' : '') . '>' . $k . '</option>';
    $po = '';
    foreach ($positions as $x) $po .= '<option' . (($r['position'] ?? '') === $x ? ' selected' : '') . '>' . h($x) . '</option>';
    $h = '<tr><td class="drag" draggable="true" title="Drag to reorder"><span>&#10303;</span> <button type="button" class="mv" data-dir="-1">&#9650;</button><button type="button" class="mv" data-dir="1">&#9660;</button></td><td><select name="' . $p . '[order]"><option value="">#</option>' . $o . '</select></td><td>'
       . sel($p . '[player_id]', $players, 'player_id', fn($x) => $x['last_name'] . ', ' . $x['first_name'], $r['player_id'] ?? 0)
       . '</td><td><select name="' . $p . '[position]">' . $po . '</select></td>';
    foreach ($bcols as $c => $_) $h .= '<td>' . numIn($p . "[$c]", $r[$c] ?? '', 'data-b="' . $c . '" data-team="' . $ha . '"') . '</td>';
    return $h . '</tr>';
}
function pitRow($ha, $i, $r, $players, $pnum) {
    $p = "pit[$ha][$i]";
    $h = '<tr><td>' . sel($p . '[player_id]', $players, 'player_id', fn($x) => $x['last_name'] . ', ' . $x['first_name'], $r['player_id'] ?? 0) . '</td>';
    $ipCell = '<td><input type="text" name="' . $p . '[ip]" value="' . h($r['ip'] ?? '') . '" size="4" maxlength="4" placeholder="6.2"></td>';
    foreach ($pnum as $c => $_) {
        $h .= '<td>' . numIn($p . "[$c]", $r[$c] ?? '') . '</td>';
        if ($c === 'walks') $h .= $ipCell;   // book order: SO, BB, IP, ER, R, H ...
    }
    foreach (['w', 'l', 'sv'] as $f) $h .= '<td><input type="checkbox" name="' . $p . "[$f]\" value=\"1\"" . (!empty($r[$f]) ? ' checked' : '') . '></td>';
    return $h . '</tr>';
}

$nInn = max(9, count($in['inn']['A'] ?? []), count($in['inn']['H'] ?? []));
$defaults = fn($ha, $key, $n) => !empty($in[$key][$ha]) ? $in[$key][$ha] : array_fill(0, $n, []);
for ($d = 0, $seed = []; $d < 9; $d++) $seed[] = ['order' => $d + 1];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Enter a game</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
<main class="wide entry">
  <h1><?= $editGame ? 'Edit game #' . $editId : 'Enter a game' ?></h1>
  <div class="sub" style="color:var(--muted);margin-bottom:20px"><a href="/index.html">Home</a> · <a href="games.php">All games</a> · <a href="add_player.php">Add a player</a> · <a href="add_team.php">Add a team</a> · <a href="roster.php">Rosters</a> · <?= logout_form() ?></div>
  <?php if ($editGame): ?><p class="hint">Saving replaces this game's stats with what's below. <a href="box_score.php?game_id=<?= $editId ?>">View the box score</a></p><?php endif; ?>

  <?php if ($errors): ?><div class="errors"><strong>Nothing was saved yet:</strong><ul><?php foreach (array_unique($errors) as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

  <form method="post" autocomplete="off" id="game-form">
    <?php if ($editGame): ?><input type="hidden" name="game_id" value="<?= $editId ?>"><?php endif; ?>
    <h2>Game</h2>
    <div class="fields">
      <label>Season <input type="text" name="season" value="<?= h($in['season'] ?? '2023') ?>" size="5"></label>
      <label>Date <input type="date" name="game_date" value="<?= h($in['game_date'] ?? '') ?>"></label>
      <label>Round <select name="round"><option value="">—</option><?php foreach ($rounds as $r): ?><option<?= ($in['round'] ?? '') === $r ? ' selected' : '' ?>><?= h($r) ?></option><?php endforeach; ?></select></label>
      <label>Game # <input type="text" name="game_number" value="<?= h($in['game_number'] ?? '') ?>" size="3" placeholder="playoffs only"></label>
      <label>Away <?= sel('team_id[A]', $teamList, 'team_id', fn($t) => $t['name'], $in['team_id']['A'] ?? 0) ?></label>
      <label>Home <?= sel('team_id[H]', $teamList, 'team_id', fn($t) => $t['name'], $in['team_id']['H'] ?? 0) ?></label>
    </div>

    <h2>Line score</h2>
    <p class="hint">Leave scoreless innings blank (they count as 0). If the home team is ahead and doesn't bat in the last inning, leave that box blank too and it shows as an X. Extra innings are worked out for you.</p>
    <div class="table-wrap"><table class="box" id="ls">
      <thead><tr><th></th><?php for ($i = 1; $i <= $nInn; $i++): ?><th><?= $i ?></th><?php endfor; ?><th class="rcell">R</th><th>H</th><th>E</th></tr></thead>
      <tbody>
      <?php foreach (['A' => 'Away', 'H' => 'Home'] as $ha => $label): ?>
        <tr data-team="<?= $ha ?>"><td><strong><?= $label ?></strong></td>
          <?php for ($i = 0; $i < $nInn; $i++): ?><td><?= numIn("inn[$ha][]", $in['inn'][$ha][$i] ?? '', 'data-inn="' . $ha . '"') ?></td><?php endfor; ?>
          <td class="rcell"><strong id="tr-<?= $ha ?>">0</strong></td>
          <td><?= numIn("hits[$ha]", $in['hits'][$ha] ?? '', 'id="th-' . $ha . '"') ?></td>
          <td><?= numIn("err[$ha]", $in['err'][$ha] ?? '', 'id="te-' . $ha . '"') ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <p><button type="button" class="btn small" id="add-inning">+ Add inning</button>
       <span class="hint">Team hits and errors fill in from the player lines; you can type over them.</span></p>

    <?php foreach (['A' => 'Away team', 'H' => 'Home team'] as $ha => $label): ?>
      <div class="section-head">
        <h2><?= $label ?> batting</h2>
        <select class="lineup-pick" data-team="<?= $ha ?>"><option value="">Load a previous lineup…</option></select>
        <label class="hint" style="flex-direction:row;align-items:center;gap:6px"><input type="checkbox" id="all-<?= $ha ?>"> Show all players</label>
        <span class="hint" id="rhint-<?= $ha ?>"></span>
      </div>
      <div class="table-wrap"><table class="box">
        <thead><tr><th></th><th>Order</th><th>Player</th><th>Pos</th><?php foreach ($bcols as $l): ?><th><?= $l ?></th><?php endforeach; ?></tr></thead>
        <tbody id="bat-<?= $ha ?>"><?php foreach ($defaults($ha, 'bat', 9) as $i => $r) echo batRow($ha, $i, $i < 9 && empty($in['bat'][$ha]) ? $seed[$i] : $r, $players, $positions, $bcols); ?></tbody>
      </table></div>
      <p><button type="button" class="btn small" data-add="bat-<?= $ha ?>">+ Add batter (substitute)</button>
         <span class="hint">A substitute gets the same lineup spot as the player he replaced.</span></p>

      <h2><?= $label ?> pitching</h2>
      <div class="table-wrap"><table class="box">
        <thead><tr><th>Pitcher</th><?php foreach ($pnum as $c => $l): ?><th><?= $l ?></th><?php if ($c === 'walks'): ?><th>IP</th><?php endif; ?><?php endforeach; ?><th>W</th><th>L</th><th>SV</th></tr></thead>
        <tbody id="pit-<?= $ha ?>"><?php foreach ($defaults($ha, 'pit', 3) as $i => $r) echo pitRow($ha, $i, $r, $players, $pnum); ?></tbody>
      </table></div>
      <p><button type="button" class="btn small" data-add="pit-<?= $ha ?>">+ Add pitcher</button> <span class="hint">The first pitcher listed is the starter.</span></p>

      <template id="tpl-bat-<?= $ha ?>"><?= batRow($ha, '__I__', [], $players, $positions, $bcols) ?></template>
      <template id="tpl-pit-<?= $ha ?>"><?= pitRow($ha, '__I__', [], $players, $pnum) ?></template>
    <?php endforeach; ?>

    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <p style="margin-top:16px"><button type="submit" class="btn"><?= $editGame ? 'Save changes' : 'Save game' ?></button></p>
  </form>
  <?php if ($editGame): ?>
  <form method="post" action="delete_game.php" style="margin-top:32px"
        onsubmit="return confirm('Delete this game and all of its stats? This cannot be undone.');">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <input type="hidden" name="game_id" value="<?= $editId ?>">
    <button type="submit" class="btn small danger">Delete this game</button>
  </form>
  <?php endif; ?>
</main>

<script>
(function () {
  var uid = 100;
  // Add batter / pitcher rows from the hidden templates
  document.querySelectorAll('[data-add]').forEach(function (b) {
    b.addEventListener('click', function () {
      var id = b.dataset.add, html = document.getElementById('tpl-' + id).innerHTML.split('__I__').join(uid++);
      document.getElementById(id).insertAdjacentHTML('beforeend', html);
      applyRoster(id.slice(-1));
    });
  });
  // Add an inning column to both line-score rows
  document.getElementById('add-inning').addEventListener('click', function () {
    var ls = document.getElementById('ls'), n = ls.querySelectorAll('thead th').length - 4 + 1;
    var th = document.createElement('th'); th.textContent = n;
    var head = ls.querySelector('thead tr'); head.insertBefore(th, head.querySelector('.rcell'));
    ls.querySelectorAll('tbody tr').forEach(function (tr) {
      var td = document.createElement('td'), t = tr.dataset.team;
      td.innerHTML = '<input type="text" inputmode="numeric" maxlength="2" name="inn[' + t + '][]" data-inn="' + t + '">';
      tr.insertBefore(td, tr.querySelector('.rcell'));
    });
  });
  // Roster: each team's player dropdowns show only that team's roster for the season
  var ALL = <?= json_encode($allPlayers, $flags) ?>, ROSTER = <?= json_encode($rosterMap, $flags) ?>, NAME = {};
  ALL.forEach(function (p) { NAME[p[0]] = p[1]; });
  function option(id, label) { var o = document.createElement('option'); o.value = id; o.textContent = label; return o; }
  function applyRoster(t) {
    var season = document.querySelector('input[name="season"]').value.trim();
    var ids = (ROSTER[season] || {})[teamSel(t).value];
    ids = (ids && ids.length) ? ids : null;
    var all = document.getElementById('all-' + t).checked;
    var list = (ids && !all) ? ids : ALL.map(function (p) { return p[0]; });
    document.getElementById('rhint-' + t).textContent = !teamSel(t).value ? '' :
      (ids ? (all ? '' : 'Showing this team’s roster') : 'No roster set for this team and season, so everyone is shown');
    document.querySelectorAll('select[name^="bat[' + t + ']"][name$="[player_id]"], select[name^="pit[' + t + ']"][name$="[player_id]"]').forEach(function (sel) {
      var cur = sel.value ? Number(sel.value) : null, items = list.slice();
      if (cur && items.indexOf(cur) < 0) items.push(cur);      // never drop a player who is already chosen
      sel.innerHTML = '';
      sel.appendChild(option('', '—'));
      items.forEach(function (id) { sel.appendChild(option(id, NAME[id] || id)); });
      sel.value = cur ? String(cur) : '';
    });
  }
  function setPlayer(sel, id) {
    if (!Array.prototype.some.call(sel.options, function (o) { return o.value === String(id); })) sel.appendChild(option(id, NAME[id] || id));
    sel.value = String(id);
  }
  ['A', 'H'].forEach(function (t) {
    teamSel(t).addEventListener('change', function () { applyRoster(t); });
    document.getElementById('all-' + t).addEventListener('change', function () { applyRoster(t); });
    applyRoster(t);
  });
  document.querySelector('input[name="season"]').addEventListener('input', function () { applyRoster('A'); applyRoster('H'); });

  // Load a previous lineup: choose from the team's earlier games (players and positions only, no stats)
  function teamSel(t) { return document.querySelector('select[name="team_id[' + t + ']"]'); }
  function pickSel(t) { return document.querySelector('.lineup-pick[data-team="' + t + '"]'); }
  function fillPicks(t) {
    var pick = pickSel(t), tid = teamSel(t).value;
    pick.innerHTML = '<option value="">' + (tid ? 'Load a previous lineup…' : 'Pick the team to load a lineup') + '</option>';
    if (!tid) return;
    fetch('lineup.php?team_id=' + encodeURIComponent(tid)).then(function (r) { return r.json(); }).then(function (d) {
      (d.games || []).forEach(function (g) {
        var o = document.createElement('option'); o.value = g.game_id; o.textContent = g.label; pick.appendChild(o);
      });
    }).catch(function () {});
  }
  ['A', 'H'].forEach(function (t) {
    teamSel(t).addEventListener('change', function () { fillPicks(t); });
    fillPicks(t);
    pickSel(t).addEventListener('change', function () {
      var pick = this, gid = pick.value, tid = teamSel(t).value, tb = document.getElementById('bat-' + t);
      if (!gid || !tid) return;
      fetch('lineup.php?team_id=' + encodeURIComponent(tid) + '&game_id=' + encodeURIComponent(gid))
        .then(function (r) { return r.json(); }).then(function (d) {
          if (!d.lineup || !d.lineup.length) { alert('No lineup found for that game.'); pick.value = ''; return; }
          var filled = Array.prototype.some.call(tb.querySelectorAll('select[name$="[player_id]"]'), function (s) { return s.value; });
          if (filled && !confirm('Replace the batting rows already filled in?')) { pick.value = ''; return; }
          var tpl = document.getElementById('tpl-bat-' + t).innerHTML;
          tb.innerHTML = '';
          d.lineup.forEach(function (x) {
            tb.insertAdjacentHTML('beforeend', tpl.split('__I__').join(uid++));
            var tr = tb.lastElementChild;
            tr.querySelector('select[name$="[order]"]').value = x.order;
            setPlayer(tr.querySelector('select[name$="[player_id]"]'), x.player_id);
            tr.querySelector('select[name$="[position]"]').value = x.position;
          });
          pick.value = '';
          update();
        }).catch(function () { alert('Could not load the lineup.'); pick.value = ''; });
    });
  });

  // Batting order: drag a row (or use the arrows). A starter moves together with his substitutes.
  var orderSel = 'select[name$="[order]"]';
  function groups(tb) {
    var g = [], cur = null, last = '';
    Array.prototype.forEach.call(tb.rows, function (tr) {
      var o = tr.querySelector(orderSel).value;
      if (cur && o && o === last) cur.push(tr); else { cur = [tr]; g.push(cur); }
      last = o;
    });
    return g;
  }
  function renumber(tb) {
    var n = 0;
    groups(tb).forEach(function (grp) {
      if (!grp[0].querySelector(orderSel).value) return;
      n++;
      if (n <= 9) grp.forEach(function (tr) { tr.querySelector(orderSel).value = n; });
    });
  }
  function moveGroup(tb, grp, target, after) {
    if (grp === target) return;
    var ref = after ? target[target.length - 1].nextSibling : target[0];
    grp.forEach(function (tr) { tb.insertBefore(tr, ref); });
    renumber(tb);
  }
  function findGroup(g, tr) { return g.filter(function (x) { return x.indexOf(tr) > -1; })[0]; }

  document.addEventListener('click', function (e) {
    var b = e.target.closest('.mv'); if (!b) return;
    var tr = b.closest('tr'), tb = tr.parentNode, g = groups(tb), cur = findGroup(g, tr), d = parseInt(b.dataset.dir, 10);
    var next = g[g.indexOf(cur) + d];
    if (next) moveGroup(tb, cur, next, d > 0);
  });
  var dragTr = null;
  document.addEventListener('dragstart', function (e) {
    var h = e.target.closest && e.target.closest('td.drag'); if (!h) return;
    dragTr = h.parentNode;
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/plain', 'row');
    e.dataTransfer.setDragImage(dragTr, 10, 10);
    dragTr.classList.add('dragging');
  });
  document.addEventListener('dragover', function (e) {
    if (dragTr && e.target.closest && e.target.closest('tbody') === dragTr.parentNode) e.preventDefault();
  });
  document.addEventListener('drop', function (e) {
    if (!dragTr) return;
    var over = e.target.closest && e.target.closest('tr'), tb = dragTr.parentNode;
    if (!over || over.parentNode !== tb) return;
    e.preventDefault();
    var g = groups(tb), r = over.getBoundingClientRect();
    moveGroup(tb, findGroup(g, dragTr), findGroup(g, over), e.clientY > r.top + r.height / 2);
  });
  document.addEventListener('dragend', function () { if (dragTr) dragTr.classList.remove('dragging'); dragTr = null; });

  // Live totals: runs from innings, hits/errors from batting (until typed over)
  function sum(sel) { var s = 0; document.querySelectorAll(sel).forEach(function (i) { s += parseInt(i.value, 10) || 0; }); return s; }
  function update() {
    ['A', 'H'].forEach(function (t) {
      document.getElementById('tr-' + t).textContent = sum('[data-inn="' + t + '"]');
      [['th-', 'hits'], ['te-', 'errors']].forEach(function (p) {
        var el = document.getElementById(p[0] + t);
        if (!el.dataset.touched) el.value = sum('[data-b="' + p[1] + '"][data-team="' + t + '"]') || '';
      });
    });
  }
  ['th-A', 'th-H', 'te-A', 'te-H'].forEach(function (id) {
    document.getElementById(id).addEventListener('input', function () { this.dataset.touched = 1; });
  });
  // When editing, a stored team hits/errors value that differs from the player-line total is kept as typed
  [['th-', 'hits'], ['te-', 'errors']].forEach(function (p) {
    ['A', 'H'].forEach(function (t) {
      var el = document.getElementById(p[0] + t), v = el.value.trim();
      if (v !== '' && Number(v) !== sum('[data-b="' + p[1] + '"][data-team="' + t + '"]')) el.dataset.touched = 1;
    });
  });
  // Enter never saves the game. Instead it moves down to the same box in the next row
  // (Shift+Enter moves up). Tab still moves across the row.
  var gameForm = document.getElementById('game-form');
  var CTL = 'input:not([type="hidden"]), select';
  function firstCtl(cell) { return cell ? cell.querySelector(CTL) : null; }
  gameForm.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' || (e.target.tagName !== 'INPUT' && e.target.tagName !== 'SELECT')) return;
    e.preventDefault();
    var dir = e.shiftKey ? -1 : 1, cell = e.target.closest('td'), tr = cell ? cell.parentNode : null, target = null;
    if (tr) {
      var idx = cell.cellIndex, sib = dir > 0 ? tr.nextElementSibling : tr.previousElementSibling;
      while (sib && !firstCtl(sib.cells[idx])) sib = dir > 0 ? sib.nextElementSibling : sib.previousElementSibling;
      target = sib ? firstCtl(sib.cells[idx]) : null;
      if (!target) {   // end of this table: continue at the next (or previous) table
        var tables = Array.prototype.slice.call(gameForm.querySelectorAll('table'));
        var next = tables[tables.indexOf(tr.closest('table')) + dir];
        if (next && next.tBodies[0].rows.length) {
          var rows = next.tBodies[0].rows;
          target = (rows[dir > 0 ? 0 : rows.length - 1]).querySelector(CTL);
        }
      }
    }
    if (!target) {   // game info boxes, or the very end: next box in page order
      var all = Array.prototype.slice.call(gameForm.querySelectorAll('input:not([type="hidden"]):not([type="checkbox"]), select'));
      target = all[all.indexOf(e.target) + dir] || (dir > 0 ? gameForm.querySelector('button[type="submit"]') : null);
    }
    if (target) { target.focus(); if (target.type === 'text') target.select(); }
  });
  document.addEventListener('input', update);
  update();
})();
</script>
</body>
</html>
