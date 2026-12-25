<?php
// Usage: box_score.php?game_id=1
// $conn is a PDO connection created in database-connect.php
require_once __DIR__ . '/navbar.php';
require __DIR__ . '/database-connect.php';

function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function q($conn, $sql, $id) {
    $s = $conn->prepare($sql);
    $s->execute([$id]);
    return $s->fetchAll(PDO::FETCH_ASSOC);
}

$gameId = (int)($_GET['game_id'] ?? 0);
$error = null;
$game = null;
$teams = [];
$maxInning = 9;

$bcols = ['at_bats'=>'AB','runs'=>'R','hits'=>'H','rbi'=>'RBI','doubles'=>'2B','triples'=>'3B',
          'home_runs'=>'HR','stolen_bases'=>'SB','strikeouts'=>'SO','walks'=>'BB','errors'=>'E'];
$pcols = ['innings_pitched'=>'IP','hits'=>'H','runs'=>'R','earned_runs'=>'ER','walks'=>'BB','strikeouts'=>'SO'];   // same order as the player game log

try {
    $game = q($conn, "SELECT * FROM game WHERE game_id = ?", $gameId)[0] ?? null;
    if (!$game) {
        $error = 'Game not found.';
    } else {
        // Team lines, keyed by H / A
        foreach (q($conn, "SELECT ts.*, t.name, t.abbr
                           FROM team_statline ts JOIN team t ON t.team_id = ts.team_id
                           WHERE ts.game_id = ?", $gameId) as $row) {
            $row['innings'] = [];
            $row['batters'] = [];
            $row['pitchers'] = [];
            $teams[$row['home_away']] = $row;
        }
        if (!isset($teams['A'], $teams['H'])) {
            $error = 'This game needs both a home and an away team_statline row.';
        }
    }

    if (!$error) {
        $byStatline = [];
        $byTeam = [];
        foreach ($teams as $ha => $t) {
            $byStatline[$t['team_statline_id']] = $ha;
            $byTeam[$t['team_id']] = $ha;
        }

        // Line score
        foreach (q($conn, "SELECT ti.* FROM team_inning ti
                           JOIN team_statline ts ON ts.team_statline_id = ti.team_statline_id
                           WHERE ts.game_id = ?", $gameId) as $r) {
            $teams[$byStatline[$r['team_statline_id']]]['innings'][(int)$r['inning']] = (int)$r['runs'];
            $maxInning = max($maxInning, (int)$r['inning']);
        }

        // Batting, in lineup order (substitutes share the starter's slot)
        foreach (q($conn, "SELECT b.*, p.first_name, p.last_name
                           FROM batting_statline b JOIN player p ON p.player_id = b.player_id
                           WHERE b.game_id = ?
                           ORDER BY b.batting_order, b.batting_statline_id", $gameId) as $r) {
            if (isset($byTeam[$r['team_id']])) $teams[$byTeam[$r['team_id']]]['batters'][] = $r;
        }

        // Pitching, in the order entered
        foreach (q($conn, "SELECT ps.*, p.first_name, p.last_name
                           FROM pitching_statline ps JOIN player p ON p.player_id = ps.player_id
                           WHERE ps.game_id = ?
                           ORDER BY ps.pitching_statline_id", $gameId) as $r) {
            if (isset($byTeam[$r['team_id']])) $teams[$byTeam[$r['team_id']]]['pitchers'][] = $r;
        }
    }
} catch (PDOException $e) {
    $error = $e->getMessage();
}

$title = 'Box Score';
$sub = '';
if (!$error) {
    $title = $teams['A']['name'] . ' at ' . $teams['H']['name'];
    $sub = $game['game_date'] ? date('F j, Y', strtotime($game['game_date'])) : 'Date not recorded';
    $sub .= ' · ' . $game['season'] . ' season';
    if ($game['round']) $sub .= ' · ' . $game['round'] . ($game['game_number'] ? ' Game ' . $game['game_number'] : '');
    if ($game['extras']) $sub .= ' · ' . $game['extras'] . ' innings';
}

// "Hall 2, Clemens" style note for a stat (names are escaped here, so print the result as-is)
function notes_line($rows, $cols) {
    $parts = [];
    foreach ($cols as $c => $label) {
        $items = [];
        foreach ($rows as $r) {
            $n = (int)($r[$c] ?? 0);
            if ($n > 0) $items[] = h($r['last_name']) . ($n > 1 ? ' ' . $n : '');
        }
        if ($items) $parts[] = '<strong>' . $label . '</strong> ' . implode(', ', $items);
    }
    return implode(' · ', $parts);
}
$decisions = [];
if (!$error) {
    foreach (['win' => 'W', 'loss' => 'L', 'save_credit' => 'SV'] as $col => $label) {
        foreach (['A', 'H'] as $ha) {
            foreach ($teams[$ha]['pitchers'] as $p) if (!empty($p[$col])) $decisions[$label][] = $p;
        }
    }
    // Season record through this game: W-L for the winner and loser, total saves for the closer
    if ($decisions) {
        $recStmt = $conn->prepare('SELECT COALESCE(SUM(ps.win), 0) AS w, COALESCE(SUM(ps.loss), 0) AS l, COALESCE(SUM(ps.save_credit), 0) AS sv
                                   FROM pitching_statline ps JOIN game g ON g.game_id = ps.game_id
                                   WHERE ps.player_id = ? AND g.season = ? AND g.game_id <= ?');
        $recCache = [];
        foreach ($decisions as $label => $rows) {
            foreach ($rows as $i => $p) {
                $pid = (int)$p['player_id'];
                if (!array_key_exists($pid, $recCache)) {
                    try { $recStmt->execute([$pid, $game['season'], $gameId]); $recCache[$pid] = $recStmt->fetch(PDO::FETCH_ASSOC); }
                    catch (PDOException $e) { $recCache[$pid] = null; }
                }
                $r = $recCache[$pid];
                $decisions[$label][$i]['rec'] = !$r ? '' : ($label === 'SV' ? (string)(int)$r['sv'] : (int)$r['w'] . '-' . (int)$r['l']);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($title) ?></title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
<?php site_nav(); ?>
  <main class="wide">
    <?php if (is_logged_in()): ?><p class="sub"><a href="enter_game.php?game_id=<?= (int)$gameId ?>">Edit this game</a></p><?php endif; ?>

    <?php if ($error): ?>
      <h1>Box score</h1>
      <div id="status">Could not load box score: <?= h($error) ?></div>
    <?php else:
      $aw = $teams['A']; $hm = $teams['H'];
      $awWin = (int)$aw['runs'] > (int)$hm['runs']; $hmWin = (int)$hm['runs'] > (int)$aw['runs'];
    ?>

      <header class="game-hero">
        <h1 class="sr-only"><?= h($title) ?></h1>
        <div class="hero-meta"><?= h($sub) ?></div>
        <div class="hero-main">
          <div class="hero-team away<?= $awWin ? ' win' : '' ?>">
            <a href="team.php?team_id=<?= (int)$aw['team_id'] ?>"><?= h($aw['name']) ?></a>
            <span class="hero-role">Away</span>
          </div>
          <div class="hero-score">
            <div class="hero-nums"><span class="<?= $awWin ? 'win' : '' ?>"><?= (int)$aw['runs'] ?></span><span class="dash">–</span><span class="<?= $hmWin ? 'win' : '' ?>"><?= (int)$hm['runs'] ?></span></div>
            <div class="hero-final">Final<?= $game['extras'] ? ' / ' . (int)$game['extras'] : '' ?></div>
          </div>
          <div class="hero-team home<?= $hmWin ? ' win' : '' ?>">
            <a href="team.php?team_id=<?= (int)$hm['team_id'] ?>"><?= h($hm['name']) ?></a>
            <span class="hero-role">Home</span>
          </div>
        </div>
      </header>

      <div class="table-wrap">
        <table class="box linescore">
          <thead>
            <tr>
              <th></th>
              <?php for ($i = 1; $i <= $maxInning; $i++): ?><th><?= $i ?></th><?php endfor; ?>
              <th class="t">R</th><th>H</th><th>E</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach (['A', 'H'] as $ha): $t = $teams[$ha]; ?>
              <tr>
                <td><strong><?= h($t['abbr']) ?></strong></td>
                <?php for ($i = 1; $i <= $maxInning; $i++): ?>
                  <td><?= isset($t['innings'][$i]) ? $t['innings'][$i] : 'X' ?></td>
                <?php endfor; ?>
                <td class="t"><?= (int)$t['runs'] ?></td>
                <td><?= (int)$t['hits'] ?></td>
                <td><?= (int)$t['errors'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($decisions): ?>
        <p class="decisions">
          <?php $bits = [];
          foreach ($decisions as $label => $rows) {
              $names = array_map(function ($p) { return '<a href="player.php?player_id=' . (int)$p['player_id'] . '">' . h($p['first_name'] . ' ' . $p['last_name']) . '</a>' . (($p['rec'] ?? '') !== '' ? ' (' . h($p['rec']) . ')' : ''); }, $rows);
              $bits[] = '<strong>' . $label . '</strong> ' . implode(', ', $names);
          }
          echo implode(' <span class="sep">·</span> ', $bits); ?>
        </p>
      <?php endif; ?>

      <div class="teams">
      <?php foreach (['A', 'H'] as $ha): $t = $teams[$ha]; ?>
        <section class="team">
        <h2 class="team-head"><a href="team.php?team_id=<?= (int)$t['team_id'] ?>"><?= h($t['name']) ?></a></h2>

        <div class="table-wrap">
          <table class="box">
            <thead>
              <tr>
                <th>Batters</th>
                <?php foreach ($bcols as $label): ?><th><?= $label ?></th><?php endforeach; ?>
              </tr>
            </thead>
            <tbody>
              <?php
              $prev = null;
              $tot = array_fill_keys(array_keys($bcols), 0);
              foreach ($t['batters'] as $b):
                  $isSub = $b['batting_order'] > 0 && $b['batting_order'] === $prev;
                  $prev = $b['batting_order'];
                  foreach ($bcols as $c => $_) $tot[$c] += (int)$b[$c];
              ?>
                <tr class="<?= $isSub ? 'subst' : '' ?>">
                  <td><a href="player.php?player_id=<?= (int)$b['player_id'] ?>"><?= h($b['first_name'] . ' ' . $b['last_name']) ?></a><span class="pos"><?= h($b['position']) ?></span></td>
                  <?php foreach ($bcols as $c => $_): ?><td><?= (int)$b[$c] ?></td><?php endforeach; ?>
                </tr>
              <?php endforeach; ?>
              <tr class="tot">
                <td>Totals</td>
                <?php foreach ($bcols as $c => $_): ?><td><?= $tot[$c] ?></td><?php endforeach; ?>
              </tr>
            </tbody>
          </table>
        </div>
        <?php $bn = notes_line($t['batters'], ['rbi' => 'RBI', 'doubles' => '2B', 'triples' => '3B', 'home_runs' => 'HR', 'stolen_bases' => 'SB', 'errors' => 'E']); ?>
        <?php if ($bn): ?><p class="notes"><?= $bn ?></p><?php endif; ?>

        <?php if ($t['pitchers']): ?>
          <div class="table-wrap box-gap">
            <table class="box">
              <thead>
                <tr>
                  <th>Pitchers</th>
                  <th></th>
                  <?php foreach ($pcols as $label): ?><th><?= $label ?></th><?php endforeach; ?>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($t['pitchers'] as $p):
                    $dec = !empty($p['win']) ? 'W' : (!empty($p['loss']) ? 'L' : (!empty($p['save_credit']) ? 'SV' : '')); ?>
                  <tr>
                    <td><a href="player.php?player_id=<?= (int)$p['player_id'] ?>"><?= h($p['first_name'] . ' ' . $p['last_name']) ?></a></td>
                    <td class="dec<?= $dec ? ' dec-' . strtolower($dec) : '' ?>"><?= $dec ?></td>
                    <?php foreach ($pcols as $c => $_): ?>
                      <td><?= $c === 'innings_pitched' ? number_format((float)$p[$c], 1) : (int)$p[$c] ?></td>
                    <?php endforeach; ?>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php $pn = notes_line($t['pitchers'], ['hit_by_pitch' => 'HBP', 'wild_pitches' => 'WP']); ?>
          <?php if ($pn): ?><p class="notes"><?= $pn ?></p><?php endif; ?>
        <?php else: ?>
          <p class="sub">No pitching lines entered.</p>
        <?php endif; ?>
        </section>
      <?php endforeach; ?>
      </div>

    <?php endif; ?>
  </main>
</body>
</html>
