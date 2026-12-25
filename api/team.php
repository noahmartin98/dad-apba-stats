<?php
// Usage: team.php?team_id=3[&season=2023]
require __DIR__ . '/stats_lib.php';
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$teamId = (int)($_GET['team_id'] ?? 0);
try {
    $st = $conn->prepare('SELECT team_id, name, abbr FROM team WHERE team_id = ?');
    $st->execute([$teamId]);
    $team = $st->fetch(PDO::FETCH_ASSOC);
    if (!$team) {
        http_response_code(404);
        page_start('Team not found', 'Team not found');
        echo '<div id="status">No such team.</div>';
        page_end(); exit;
    }
    page_start($team['name'], $team['name'] . ' (' . $team['abbr'] . ')');

    $seasons = seasons($conn);
    $season = pick_season($seasons);
    season_form($seasons, $season, ['team_id' => $teamId]);
    if (is_logged_in()) echo '<p class="sub"><a href="roster.php?team_id=' . (int)$teamId . '&amp;season=' . (int)$season . '">Manage this team\'s roster</a></p>';
    $sw = $season ? ' AND g.season = ?' : '';
    $params = $season ? [$teamId, $season] : [$teamId];

    // ---------- Game log + record ----------
    $st = $conn->prepare("SELECT g.game_id, g.game_date, g.season, g.round, g.game_number,
            ts.home_away, ts.runs, ot.runs AS opp_runs, tm.abbr AS opp
        FROM team_statline ts
        JOIN game g ON g.game_id = ts.game_id
        LEFT JOIN team_statline ot ON ot.game_id = ts.game_id AND ot.team_id <> ts.team_id
        LEFT JOIN team tm ON tm.team_id = ot.team_id
        WHERE ts.team_id = ?$sw
        ORDER BY g.season DESC, g.game_date DESC, g.game_id DESC");
    $st->execute($params);
    $games = $st->fetchAll(PDO::FETCH_ASSOC);

    $w = $l = $t = $rs = $ra = 0;
    $rows = [];
    foreach ($games as $r) {
        if ($r['runs'] !== null && $r['opp_runs'] !== null) {
            if ($r['runs'] > $r['opp_runs']) $w++; elseif ($r['runs'] < $r['opp_runs']) $l++; else $t++;
            $rs += (int)$r['runs']; $ra += (int)$r['opp_runs'];
        }
        $notes = trim(($r['round'] ?? '') . ($r['game_number'] ? ' Game ' . $r['game_number'] : ''));
        $rows[] = ['<a href="box_score.php?game_id=' . (int)$r['game_id'] . '">' . h(game_label($r['game_date'], $r['season'])) . '</a>',
                   [($r['home_away'] === 'A' ? '@ ' : 'vs ') . ($r['opp'] ?? '?'), game_result($r['runs'], $r['opp_runs']), $notes]];
    }
    echo '<div id="status">Record: <strong>' . $w . '-' . $l . ($t ? '-' . $t : '') . '</strong> · Runs scored ' . $rs . ' · Runs allowed ' . $ra . '</div>';

    // ---------- Batting ----------
    $st = $conn->prepare("SELECT p.player_id, p.first_name, p.last_name, " . BAT_SUM . "
        FROM batting_statline b JOIN game g ON g.game_id = b.game_id JOIN player p ON p.player_id = b.player_id
        WHERE b.team_id = ?$sw GROUP BY p.player_id, p.first_name, p.last_name
        ORDER BY SUM(b.hits) DESC, p.last_name, p.first_name");
    $st->execute($params);
    $rows2 = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $rows2[] = [player_link($r), bat_cells($r)];
    echo '<h2>Batting</h2>';
    stat_table('Player', BAT_HEAD, $rows2, true, null, 'No batting lines for this team yet.');

    // ---------- Pitching ----------
    $st = $conn->prepare("SELECT p.player_id, p.first_name, p.last_name, " . PIT_SUM . "
        FROM pitching_statline ps JOIN game g ON g.game_id = ps.game_id JOIN player p ON p.player_id = ps.player_id
        WHERE ps.team_id = ?$sw GROUP BY p.player_id, p.first_name, p.last_name
        ORDER BY SUM(ps.outs_recorded) DESC, p.last_name, p.first_name");
    $st->execute($params);
    $rows3 = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $rows3[] = [player_link($r), pit_cells($r)];
    echo '<h2>Pitching</h2>';
    stat_table('Pitcher', PIT_HEAD, $rows3, true, null, 'No pitching lines for this team yet.');

    echo '<h2>Game log</h2>';
    stat_table('Date', ['Opp', 'Result', 'Notes'], $rows, false, null, 'No games for this team yet.');
} catch (PDOException $e) {
    echo '<div id="status">Could not load team: ' . h($e->getMessage()) . '</div>';
}
page_end();
