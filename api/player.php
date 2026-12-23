<?php
// Usage: player.php?player_id=44
require __DIR__ . '/stats_lib.php';
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function q($conn, $sql, $id) { $s = $conn->prepare($sql); $s->execute([$id]); return $s->fetchAll(PDO::FETCH_ASSOC); }

$pid = (int)($_GET['player_id'] ?? 0);
try {
    $player = q($conn, 'SELECT player_id, first_name, last_name FROM player WHERE player_id = ?', $pid)[0] ?? null;
    if (!$player) {
        http_response_code(404);
        page_start('Player not found', 'Player not found');
        echo '<div id="status">No such player.</div>';
        page_end(); exit;
    }
    $name = $player['first_name'] . ' ' . $player['last_name'];
    page_start($name, $name);

    // ---------- Batting ----------
    $bySeason = q($conn, "SELECT g.season, t.abbr, " . BAT_SUM . "
        FROM batting_statline b JOIN game g ON g.game_id = b.game_id JOIN team t ON t.team_id = b.team_id
        WHERE b.player_id = ? GROUP BY g.season, t.team_id, t.abbr ORDER BY g.season DESC, t.abbr", $pid);
    echo '<h2>Batting</h2>';
    $rows = [];
    foreach ($bySeason as $r) $rows[] = [h($r['season']), array_merge([$r['abbr']], bat_cells($r))];
    $career = q($conn, 'SELECT ' . BAT_SUM . ' FROM batting_statline b WHERE b.player_id = ?', $pid)[0] ?? null;
    stat_table('Season', array_merge(['Team'], BAT_HEAD), $rows, false,
               $rows ? ['Career', array_merge([''], bat_cells($career))] : null, 'No batting lines yet.');

    // ---------- Pitching ----------
    $pitSeason = q($conn, "SELECT g.season, t.abbr, " . PIT_SUM . "
        FROM pitching_statline ps JOIN game g ON g.game_id = ps.game_id JOIN team t ON t.team_id = ps.team_id
        WHERE ps.player_id = ? GROUP BY g.season, t.team_id, t.abbr ORDER BY g.season DESC, t.abbr", $pid);
    if ($pitSeason) {
        echo '<h2>Pitching</h2>';
        $rows = [];
        foreach ($pitSeason as $r) $rows[] = [h($r['season']), array_merge([$r['abbr']], pit_cells($r))];
        $career = q($conn, 'SELECT ' . PIT_SUM . ' FROM pitching_statline ps WHERE ps.player_id = ?', $pid)[0];
        stat_table('Season', array_merge(['Team'], PIT_HEAD), $rows, false, ['Career', array_merge([''], pit_cells($career))]);
    }

    // ---------- Batting game log ----------
    $log = q($conn, "SELECT b.*, g.game_date, g.season, ts.home_away, ts.runs AS my_runs, ot.runs AS opp_runs, tm.abbr AS opp
        FROM batting_statline b
        JOIN game g ON g.game_id = b.game_id
        LEFT JOIN team_statline ts ON ts.game_id = b.game_id AND ts.team_id = b.team_id
        LEFT JOIN team_statline ot ON ot.game_id = b.game_id AND ot.team_id <> b.team_id
        LEFT JOIN team tm ON tm.team_id = ot.team_id
        WHERE b.player_id = ? ORDER BY g.season DESC, g.game_date DESC, b.game_id DESC", $pid);
    if ($log) {
        echo '<h2>Batting game log</h2>';
        $rows = [];
        foreach ($log as $r) {
            $rows[] = ['<a href="box_score.php?game_id=' . (int)$r['game_id'] . '">' . h(game_label($r['game_date'], $r['season'])) . '</a>',
                [($r['home_away'] === 'A' ? '@ ' : 'vs ') . ($r['opp'] ?? '?'), game_result($r['my_runs'], $r['opp_runs']),
                 ($r['position'] ?? ''),
                 (int)$r['at_bats'], (int)$r['runs'], (int)$r['hits'], (int)$r['doubles'], (int)$r['triples'], (int)$r['home_runs'],
                 (int)$r['rbi'], (int)$r['walks'], (int)$r['strikeouts'], (int)$r['stolen_bases']]];
        }
        stat_table('Date', ['Opp','Result','Pos','AB','R','H','2B','3B','HR','RBI','BB','SO','SB'], $rows);
    }

    // ---------- Pitching game log ----------
    $log = q($conn, "SELECT ps.*, g.game_date, g.season, ts.home_away, ts.runs AS my_runs, ot.runs AS opp_runs, tm.abbr AS opp
        FROM pitching_statline ps
        JOIN game g ON g.game_id = ps.game_id
        LEFT JOIN team_statline ts ON ts.game_id = ps.game_id AND ts.team_id = ps.team_id
        LEFT JOIN team_statline ot ON ot.game_id = ps.game_id AND ot.team_id <> ps.team_id
        LEFT JOIN team tm ON tm.team_id = ot.team_id
        WHERE ps.player_id = ? ORDER BY g.season DESC, g.game_date DESC, ps.game_id DESC", $pid);
    if ($log) {
        echo '<h2>Pitching game log</h2>';
        $rows = [];
        foreach ($log as $r) {
            $dec = ($r['win'] ? 'W' : '') . ($r['loss'] ? 'L' : '') . ($r['save_credit'] ? 'SV' : '');
            $rows[] = ['<a href="box_score.php?game_id=' . (int)$r['game_id'] . '">' . h(game_label($r['game_date'], $r['season'])) . '</a>',
                [($r['home_away'] === 'A' ? '@ ' : 'vs ') . ($r['opp'] ?? '?'), game_result($r['my_runs'], $r['opp_runs']),
                 ($r['game_started'] ? '✓' : ''),
                 ($dec ?: '-'),
                 fmt_ip($r['outs_recorded']), (int)$r['hits'], (int)$r['runs'], (int)$r['earned_runs'], (int)$r['walks'], (int)$r['strikeouts']]];
        }
        stat_table('Date', ['Opp','Result','GS','Dec','IP','H','R','ER','BB','SO'], $rows);
    }
} catch (PDOException $e) {
    echo '<div id="status">Could not load player: ' . h($e->getMessage()) . '</div>';
}
page_end();
