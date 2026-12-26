<?php
require __DIR__ . '/stats_lib.php';
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

page_start('League batting', 'League batting');
try {
    $seasons = seasons($conn);
    $season = pick_season($seasons);
    echo '<div class="toolbar">'; season_form($seasons, $season); search_box('Search players or teams…'); echo '</div>';

    $sql = "SELECT p.player_id, p.first_name, p.last_name,
                   GROUP_CONCAT(DISTINCT t.abbr ORDER BY t.abbr SEPARATOR '/') AS teams, " . BAT_SUM . "
            FROM batting_statline b
            JOIN game g ON g.game_id = b.game_id
            JOIN player p ON p.player_id = b.player_id
            JOIN team t ON t.team_id = b.team_id"
         . ($season ? ' WHERE g.season = ?' : '')
         . " GROUP BY p.player_id, p.first_name, p.last_name
             ORDER BY SUM(b.hits) DESC, p.last_name, p.first_name";
    $st = $conn->prepare($sql);
    $st->execute($season ? [$season] : []);

    $rows = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rows[] = [player_link($r), array_merge([$r['teams']], bat_cells($r))];
    }
    echo '<div id="status">' . count($rows) . ' players · click a column heading to sort</div>';
    stat_table('Player', array_merge(['Team'], BAT_HEAD), $rows, true, null, 'No batting lines have been entered yet.');
} catch (PDOException $e) {
    echo '<div id="status">Could not load stats: ' . h($e->getMessage()) . '</div>';
}
page_end();
