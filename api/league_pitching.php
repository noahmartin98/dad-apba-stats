<?php
require __DIR__ . '/stats_lib.php';
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

page_start('League pitching', 'League pitching');
try {
    $seasons = seasons($conn);
    $season = pick_season($seasons);
    echo '<div class="toolbar">'; season_form($seasons, $season); search_box('Search pitchers or teams…'); echo '</div>';

    $sql = "SELECT p.player_id, p.first_name, p.last_name,
                   GROUP_CONCAT(DISTINCT t.abbr ORDER BY t.abbr SEPARATOR '/') AS teams, " . PIT_SUM . "
            FROM pitching_statline ps
            JOIN game g ON g.game_id = ps.game_id
            JOIN player p ON p.player_id = ps.player_id
            JOIN team t ON t.team_id = ps.team_id"
         . ($season ? ' WHERE g.season = ?' : '')
         . " GROUP BY p.player_id, p.first_name, p.last_name
             ORDER BY SUM(ps.outs_recorded) DESC, p.last_name, p.first_name";
    $st = $conn->prepare($sql);
    $st->execute($season ? [$season] : []);

    $rows = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rows[] = [player_link($r), array_merge([$r['teams']], pit_cells($r))];
    }
    echo '<div id="status">' . count($rows) . ' pitchers · click a column heading to sort</div>';
    stat_table('Pitcher', array_merge(['Team'], PIT_HEAD), $rows, true, null, 'No pitching lines have been entered yet.');
} catch (PDOException $e) {
    echo '<div id="status">Could not load stats: ' . h($e->getMessage()) . '</div>';
}
page_end();
