<?php
// League-wide team stats: standings, team batting, team pitching (one row per team).
require __DIR__ . '/stats_lib.php';
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function team_link($r) { return '<a href="team.php?team_id=' . (int)$r['team_id'] . '">' . h($r['name']) . '</a>'; }

page_start('Team stats', 'Team stats');
try {
    $seasons = seasons($conn);
    $season = pick_season($seasons);
    season_form($seasons, $season);
    $where = $season ? ' WHERE g.season = ?' : '';
    $params = $season ? [$season] : [];

    // ---------- Standings ----------
    $st = $conn->prepare("SELECT t.team_id, t.name, COUNT(*) AS gp,
            SUM(ts.runs > ot.runs) AS w, SUM(ts.runs < ot.runs) AS l, SUM(ts.runs = ot.runs) AS tie,
            SUM(ts.runs) AS rs, SUM(ot.runs) AS ra
        FROM team_statline ts
        JOIN game g ON g.game_id = ts.game_id
        JOIN team t ON t.team_id = ts.team_id
        JOIN team_statline ot ON ot.game_id = ts.game_id AND ot.team_id <> ts.team_id$where
        GROUP BY t.team_id, t.name
        ORDER BY SUM(ts.runs > ot.runs) DESC, SUM(ts.runs < ot.runs), t.name");
    $st->execute($params);
    $rows = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $w = (int)$r['w']; $l = (int)$r['l']; $t = (int)$r['tie']; $diff = (int)$r['rs'] - (int)$r['ra'];
        $rows[] = [team_link($r), [(int)$r['gp'], $w, $l, rate($w + $t / 2, $w + $l + $t), (int)$r['rs'], (int)$r['ra'], ($diff > 0 ? '+' : '') . $diff]];
    }
    echo '<div id="status">' . count($rows) . ' teams · click a column heading to sort</div>';
    echo '<h2>Standings</h2>';
    stat_table('Team', ['G', 'W', 'L', 'PCT', 'RS', 'RA', 'DIFF'], $rows, true, null, 'No games have been entered yet.');

    // ---------- Team batting ----------
    $sum = str_replace('COUNT(*) AS gp', 'COUNT(DISTINCT b.game_id) AS gp', BAT_SUM);
    $st = $conn->prepare("SELECT t.team_id, t.name, $sum
        FROM batting_statline b JOIN game g ON g.game_id = b.game_id JOIN team t ON t.team_id = b.team_id$where
        GROUP BY t.team_id, t.name ORDER BY SUM(b.runs) DESC, t.name");
    $st->execute($params);
    $rows = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $rows[] = [team_link($r), bat_cells($r)];
    echo '<h2>Team batting</h2>';
    stat_table('Team', BAT_HEAD, $rows, true, null, 'No batting lines yet.');

    // ---------- Team pitching ----------
    $sum = str_replace('COUNT(*) AS gp', 'COUNT(DISTINCT ps.game_id) AS gp', PIT_SUM);
    $st = $conn->prepare("SELECT t.team_id, t.name, $sum
        FROM pitching_statline ps JOIN game g ON g.game_id = ps.game_id JOIN team t ON t.team_id = ps.team_id$where
        GROUP BY t.team_id, t.name ORDER BY SUM(ps.earned_runs) / NULLIF(SUM(ps.outs_recorded), 0), t.name");
    $st->execute($params);
    $rows = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $rows[] = [team_link($r), pit_cells($r)];
    echo '<h2>Team pitching</h2>';
    stat_table('Team', PIT_HEAD, $rows, true, null, 'No pitching lines yet.');
} catch (PDOException $e) {
    echo '<div id="status">Could not load team stats: ' . h($e->getMessage()) . '</div>';
}
page_end();
