<?php
// Playoff series snapshots.
//   series.php                       -> every series (pick a season)
//   series.php?season=2023&round=Wild+Card&t1=3&t2=7   -> all games in one series
require __DIR__ . '/stats_lib.php';
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$roundOrder = ['Wild Card' => 1, 'Division Series' => 2, 'Championship Series' => 3, 'World Series' => 4];
$need = ['Wild Card' => 2, 'Division Series' => 3, 'Championship Series' => 4, 'World Series' => 4];   // wins to take the series

// Turns a list of games into series (one per season, round, and pair of teams)
function group_series($rows) {
    $series = [];
    foreach ($rows as $g) {
        $a = (int)$g['atid']; $h = (int)$g['htid'];
        $key = $g['season'] . '|' . $g['round'] . '|' . min($a, $h) . '-' . max($a, $h);
        if (!isset($series[$key])) {
            // the home team of the first game is the higher seed, so he is listed first
            $series[$key] = ['season' => (int)$g['season'], 'round' => $g['round'], 'first' => $h, 'second' => $a, 'wins' => [$h => 0, $a => 0], 'games' => []];
        }
        if ($g['ar'] > $g['hr_']) $series[$key]['wins'][$a]++; elseif ($g['hr_'] > $g['ar']) $series[$key]['wins'][$h]++;
        $series[$key]['games'][] = $g;
    }
    return $series;
}
function series_status($s, $teams, $need) {
    $f = $s['first']; $o = $s['second']; $wf = $s['wins'][$f]; $wo = $s['wins'][$o];
    $n = $need[$s['round']] ?? 99;
    $ab = function ($id) use ($teams) { return $teams[$id]['abbr'] ?? '?'; };
    if ($wf >= $n || $wo >= $n) {
        $w = $wf >= $n ? $f : $o; $l = $w === $f ? $o : $f;
        return [$ab($w) . ' def. ' . $ab($l) . ' ' . max($wf, $wo) . '-' . min($wf, $wo), true];
    }
    if ($wf === $wo) return ['Tied ' . $wf . '-' . $wo, false];
    $lead = $wf > $wo ? $f : $o;
    return [$ab($lead) . ' lead ' . max($wf, $wo) . '-' . min($wf, $wo), false];
}
function series_url($s) {
    return 'series.php?season=' . $s['season'] . '&round=' . urlencode($s['round']) . '&t1=' . min($s['first'], $s['second']) . '&t2=' . max($s['first'], $s['second']);
}

$gameSql = "SELECT g.game_id, g.season, g.round, g.game_number, g.extras,
        a.team_id AS atid, a.runs AS ar, h.team_id AS htid, h.runs AS hr_
    FROM game g
    JOIN team_statline a ON a.game_id = g.game_id AND a.home_away = 'A'
    JOIN team_statline h ON h.game_id = g.game_id AND h.home_away = 'H'";

try {
    $teams = [];
    foreach ($conn->query('SELECT team_id, name, abbr FROM team')->fetchAll(PDO::FETCH_ASSOC) as $t) $teams[(int)$t['team_id']] = $t;
    $tlink = function ($id) use ($teams) {
        return isset($teams[$id]) ? '<a href="team.php?team_id=' . (int)$id . '">' . h($teams[$id]['abbr']) . '</a>' : '?';
    };

    $round = (string)($_GET['round'] ?? '');
    $t1 = (int)($_GET['t1'] ?? 0); $t2 = (int)($_GET['t2'] ?? 0); $sSeason = (int)($_GET['season'] ?? 0);

    // ================= One series =================
    if (isset($roundOrder[$round]) && $t1 && $t2 && $t1 !== $t2 && $sSeason && isset($teams[$t1], $teams[$t2])) {
        $st = $conn->prepare($gameSql . " WHERE g.season = ? AND g.round = ?
            AND ((a.team_id = ? AND h.team_id = ?) OR (a.team_id = ? AND h.team_id = ?))
            ORDER BY g.game_number, g.game_id");
        $st->execute([$sSeason, $round, $t1, $t2, $t2, $t1]);
        $series = array_values(group_series($st->fetchAll(PDO::FETCH_ASSOC)));
        if (!$series) {
            page_start('Series', 'Series');
            echo '<div id="status">No games found for that series. <a href="series.php">See all series</a></div>';
            page_end(); exit;
        }
        $s = $series[0];
        $f = $s['first']; $o = $s['second'];
        [$status, $done] = series_status($s, $teams, $need);
        page_start($teams[$f]['abbr'] . ' vs ' . $teams[$o]['abbr'], $round . ' · ' . $sSeason);
        echo '<p class="sub"><a href="series.php?season=' . $sSeason . '">← All series</a></p>';

        $wf = $s['wins'][$f]; $wo = $s['wins'][$o];
        $n = $need[$round];
        echo '<header class="game-hero"><div class="hero-meta">' . h($round) . ' · ' . $sSeason . ' · ' . (2 * $n - 1) . ' game series</div><div class="hero-main">'
           . '<div class="hero-team away' . ($wf >= $n ? ' win' : '') . '"><a href="team.php?team_id=' . (int)$f . '">' . h($teams[$f]['name']) . '</a></div>'
           . '<div class="hero-score"><div class="hero-nums"><span class="' . ($wf >= $n ? 'win' : '') . '">' . $wf . '</span><span class="dash">–</span>'
           . '<span class="' . ($wo >= $n ? 'win' : '') . '">' . $wo . '</span></div>'
           . '<div class="hero-final">' . ($done ? 'Series final' : 'In progress') . '</div></div>'
           . '<div class="hero-team home' . ($wo >= $n ? ' win' : '') . '"><a href="team.php?team_id=' . (int)$o . '">' . h($teams[$o]['name']) . '</a></div>'
           . '</div></header>';

        // Winning, losing, and saving pitchers for these games
        $ids = array_map(function ($g) { return (int)$g['game_id']; }, $s['games']);
        $st = $conn->prepare('SELECT ps.game_id, ps.win, ps.loss, ps.save_credit, p.player_id, p.first_name, p.last_name
            FROM pitching_statline ps JOIN player p ON p.player_id = ps.player_id
            WHERE ps.game_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') AND (ps.win = 1 OR ps.loss = 1 OR ps.save_credit = 1)');
        $st->execute($ids);
        $dec = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $link = '<a href="player.php?player_id=' . (int)$r['player_id'] . '">' . h($r['first_name'] . ' ' . $r['last_name']) . '</a>';
            if ($r['win']) $dec[$r['game_id']]['W'][] = $link;
            if ($r['loss']) $dec[$r['game_id']]['L'][] = $link;
            if ($r['save_credit']) $dec[$r['game_id']]['SV'][] = $link;
        }

        echo '<h2>Games</h2><div class="table-wrap"><table class="box series-games"><thead><tr><th>Game</th><th>Score</th><th></th><th>W</th><th>L</th><th>SV</th></tr></thead><tbody>';
        foreach ($s['games'] as $i => $g) {
            $ab = $teams[(int)$g['atid']]['abbr']; $hb = $teams[(int)$g['htid']]['abbr'];
            $label = 'Game ' . ((int)$g['game_number'] ?: $i + 1);
            echo '<tr><td><a href="box_score.php?game_id=' . (int)$g['game_id'] . '">' . h($label) . '</a></td>'
               . '<td><span class="' . ($g['ar'] > $g['hr_'] ? 'w' : '') . '">' . h($ab) . ' ' . (int)$g['ar'] . '</span> @ '
               . '<span class="' . ($g['hr_'] > $g['ar'] ? 'w' : '') . '">' . h($hb) . ' ' . (int)$g['hr_'] . '</span></td>'
               . '<td>' . ((int)$g['extras'] > 9 ? 'F/' . (int)$g['extras'] : '') . '</td>';
            foreach (['W', 'L', 'SV'] as $k) echo '<td>' . implode(', ', $dec[$g['game_id']][$k] ?? []) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
        echo '<p class="sub" style="margin-top:12px">' . h($status) . ' · click a game to open its box score.</p>';
        page_end(); exit;
    }

    // ================= All series =================
    page_start('Series', 'Playoff series');
    $seasons = $conn->query('SELECT DISTINCT season FROM game WHERE round IS NOT NULL ORDER BY season DESC')->fetchAll(PDO::FETCH_COLUMN);
    if (!$seasons) { echo '<div id="status">No playoff games have been entered yet.</div>'; page_end(); exit; }
    $pick = (string)($_GET['season'] ?? '');
    $season = $pick === 'all' ? 0 : (in_array((int)$pick, array_map('intval', $seasons), true) ? (int)$pick : (int)$seasons[0]);
    season_form($seasons, $season);

    $st = $conn->prepare($gameSql . " WHERE g.round IS NOT NULL" . ($season ? ' AND g.season = ?' : '') . " ORDER BY g.season DESC, g.game_number, g.game_id");
    $st->execute($season ? [$season] : []);
    $all = group_series($st->fetchAll(PDO::FETCH_ASSOC));
    uasort($all, function ($x, $y) use ($roundOrder) {
        return [$y['season'], $roundOrder[$x['round']]] <=> [$x['season'], $roundOrder[$y['round']]];
    });
    $groups = [];
    foreach ($all as $s) $groups[$s['season'] . ' · ' . $s['round']][] = $s;

    echo '<div id="status">' . count($all) . ' series</div>';
    foreach ($groups as $heading => $list) {
        echo '<h2>' . h($season ? explode(' · ', $heading)[1] : $heading) . '</h2>';
        $rows = [];
        foreach ($list as $s) {
            $f = $s['first']; $o = $s['second']; $wf = $s['wins'][$f]; $wo = $s['wins'][$o];
            $n = $need[$s['round']] ?? 99;
            $ab = function ($id) use ($teams) { return $teams[$id]['abbr'] ?? '?'; };
            if ($wf >= $n || $wo >= $n) {
                $w = $wf >= $n ? $f : $o; $l = $w === $f ? $o : $f;
                $result = $ab($w) . ' def. ' . $ab($l);
            } else {
                $result = 'In progress · ' . ($wf === $wo ? 'tied' : $ab($wf > $wo ? $f : $o) . ' leads');
            }
            $rows[] = ['<a href="' . h(series_url($s)) . '">' . h($teams[$f]['name'] ?? '?') . ' vs ' . h($teams[$o]['name'] ?? '?') . '</a>',
                       [$result, max($wf, $wo) . '-' . min($wf, $wo)]];
        }
        stat_table('Series', ['Result', 'Score'], $rows);
    }
} catch (PDOException $e) {
    echo '<div id="status">Could not load series: ' . h($e->getMessage()) . '</div>';
}
page_end();
