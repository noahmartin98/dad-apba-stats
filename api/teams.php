<?php
require __DIR__ . '/stats_lib.php';
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

page_start('Teams', 'Teams');
try {
    $teams = $conn->query(
        "SELECT t.team_id, t.name, t.abbr,
                COALESCE(SUM(ts.runs > ot.runs), 0) AS w,
                COALESCE(SUM(ts.runs < ot.runs), 0) AS l,
                COALESCE(SUM(ts.runs = ot.runs), 0) AS tie
         FROM team t
         LEFT JOIN team_statline ts ON ts.team_id = t.team_id
         LEFT JOIN team_statline ot ON ot.game_id = ts.game_id AND ot.team_id <> ts.team_id
         GROUP BY t.team_id, t.name, t.abbr
         ORDER BY t.name")->fetchAll(PDO::FETCH_ASSOC);
    $rows = [];
    foreach ($teams as $t) {
        $rows[] = ['<a href="team.php?team_id=' . (int)$t['team_id'] . '">' . h($t['name']) . '</a>',
                   [$t['abbr'], $t['w'] . '-' . $t['l'] . ($t['tie'] ? '-' . $t['tie'] : '')]];
    }
    echo '<div id="status">' . count($teams) . ' teams · record is across all seasons</div>';
    stat_table('Team', ['Abbr', 'Record'], $rows, true, null, 'No teams yet.');
} catch (PDOException $e) {
    echo '<div id="status">Could not load teams: ' . h($e->getMessage()) . '</div>';
}
page_end();
