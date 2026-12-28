<?php
// Usage: bracket.php[?season=2023]
// 2023 MLB playoff format: 6 teams per league. Seeds 3-6 play a best-of-3 Wild Card Series
// (3v6, 4v5), seeds 1-2 get byes. Division Series (best of 5): 1 v winner of 4/5, 2 v winner of 3/6.
// Championship Series and World Series are best of 7.
require __DIR__ . '/stats_lib.php';
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// One series: the two teams (or null), the games between them, and who has won it
function slot($round, $need, $a, $b, $byRound, &$matched) {
    $s = ['a' => $a, 'b' => $b, 'round' => $round, 'wa' => 0, 'wb' => 0, 'games' => [], 'winner' => null];
    if ($a && $b) {
        $key = min($a['team_id'], $b['team_id']) . '-' . max($a['team_id'], $b['team_id']);
        foreach ($byRound[$round][$key] ?? [] as $g) {
            $aIsFirst = (int)$g['t1'] === (int)$a['team_id'];
            $ra = $aIsFirst ? $g['r1'] : $g['r2'];
            $rb = $aIsFirst ? $g['r2'] : $g['r1'];
            if ($ra !== null && $rb !== null) { if ($ra > $rb) $s['wa']++; elseif ($rb > $ra) $s['wb']++; }
            $s['games'][] = ['game_id' => $g['game_id'], 'title' => $a['abbr'] . ' ' . $ra . ', ' . $b['abbr'] . ' ' . $rb];
            $matched++;
        }
        if ($s['wa'] >= $need) $s['winner'] = $a; elseif ($s['wb'] >= $need) $s['winner'] = $b;
    }
    return $s;
}

function render_card($s, $col, $row, $seedOf) {
    global $season;
    echo '<div class="b-card" style="grid-column:' . $col . ';grid-row:' . $row . ' / span 2">';
    foreach ([['a', 'wa'], ['b', 'wb']] as [$k, $w]) {
        $t = $s[$k];
        $cls = !$t ? 'tbd' : ($s['winner'] ? ($s['winner']['team_id'] === $t['team_id'] ? 'win' : 'lose') : '');
        echo '<div class="b-row ' . $cls . '">';
        if ($t) {
            echo '<span class="b-seed">' . (int)($seedOf[$t['team_id']] ?? 0) . '</span>'
               . '<a class="b-team" href="team.php?team_id=' . (int)$t['team_id'] . '" title="' . h($t['name']) . '">' . h($t['abbr']) . '</a>';
        } else {
            echo '<span class="b-seed"></span><span class="b-team">TBD</span>';
        }
        echo '<span class="b-wins">' . ($t && $s['games'] ? (int)$s[$w] : '') . '</span></div>';
    }
    if ($s['games']) {
        echo '<div class="b-games"><span class="b-gl">G</span>';
        foreach ($s['games'] as $i => $g) echo '<a href="box_score.php?game_id=' . (int)$g['game_id'] . '" title="' . h($g['title']) . '">' . ($i + 1) . '</a>';
        echo '<a class="b-series" href="series.php?season=' . (int)$season . '&amp;round=' . urlencode($s['round'])
           . '&amp;t1=' . min($s['a']['team_id'], $s['b']['team_id']) . '&amp;t2=' . max($s['a']['team_id'], $s['b']['team_id']) . '" title="View the whole series" aria-label="View the whole series">&#8599;</a>';
        echo '</div>';
    }
    echo '</div>';
}

page_start('Playoff bracket', 'Playoff bracket');
try {
    $seasons = $conn->query('SELECT DISTINCT season FROM playoff_seed ORDER BY season DESC')->fetchAll(PDO::FETCH_COLUMN);
    if (!$seasons) {
        echo '<div id="status">No playoff field is set up yet. Run playoff_seed.sql to add the 2023 teams.</div>';
        page_end(); exit;
    }
    $season = in_array((int)($_GET['season'] ?? 0), array_map('intval', $seasons), true) ? (int)$_GET['season'] : (int)$seasons[0];
    if (count($seasons) > 1) {
        echo '<form method="get" class="filters"><label>Season <select name="season" onchange="this.form.submit()">';
        foreach ($seasons as $s) echo '<option' . ((int)$s === $season ? ' selected' : '') . '>' . (int)$s . '</option>';
        echo '</select></label></form>';
    }

    // Seeds
    $st = $conn->prepare('SELECT ps.league, ps.seed, t.team_id, t.name, t.abbr
                          FROM playoff_seed ps JOIN team t ON t.team_id = ps.team_id WHERE ps.season = ?');
    $st->execute([$season]);
    $seeds = ['AL' => [], 'NL' => []]; $seedOf = []; $loaded = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $seeds[$r['league']][(int)$r['seed']] = ['team_id' => (int)$r['team_id'], 'name' => $r['name'], 'abbr' => $r['abbr']];
        $seedOf[(int)$r['team_id']] = (int)$r['seed'];
        $loaded++;
    }

    // Playoff games, one row per game (t1 < t2 keeps each game from showing twice)
    $st = $conn->prepare("SELECT g.game_id, g.round, ts.team_id AS t1, ts.runs AS r1, ot.team_id AS t2, ot.runs AS r2
        FROM game g
        JOIN team_statline ts ON ts.game_id = g.game_id
        JOIN team_statline ot ON ot.game_id = g.game_id AND ot.team_id > ts.team_id
        WHERE g.season = ? AND g.round IS NOT NULL
        ORDER BY g.game_number, g.game_id");
    $st->execute([$season]);
    $allGames = $st->fetchAll(PDO::FETCH_ASSOC);
    $byRound = [];
    foreach ($allGames as $g) $byRound[$g['round']][min($g['t1'], $g['t2']) . '-' . max($g['t1'], $g['t2'])][] = $g;

    // Build each league's bracket, then the World Series
    $matched = 0; $lg = [];
    foreach (['AL', 'NL'] as $L) {
        $s = $seeds[$L];
        $wc1 = slot('Wild Card', 2, $s[3] ?? null, $s[6] ?? null, $byRound, $matched);   // 3 v 6
        $wc2 = slot('Wild Card', 2, $s[4] ?? null, $s[5] ?? null, $byRound, $matched);   // 4 v 5
        $ds1 = slot('Division Series', 3, $s[1] ?? null, $wc2['winner'], $byRound, $matched);
        $ds2 = slot('Division Series', 3, $s[2] ?? null, $wc1['winner'], $byRound, $matched);
        $cs  = slot('Championship Series', 4, $ds1['winner'], $ds2['winner'], $byRound, $matched);
        $lg[$L] = ['wc2' => $wc2, 'wc1' => $wc1, 'ds1' => $ds1, 'ds2' => $ds2, 'cs' => $cs];
    }
    $ws = slot('World Series', 4, $lg['AL']['cs']['winner'], $lg['NL']['cs']['winner'], $byRound, $matched);

    if ($loaded < 12) echo '<div class="errors">Only ' . $loaded . ' of 12 playoff teams were found. Check that the team names in playoff_seed.sql match your team table.</div>';
    if (count($allGames) > $matched) echo '<div class="errors">' . (count($allGames) - $matched) . ' playoff game(s) don\'t fit the bracket. Check the round and teams on those games.</div>';

    // Columns: AL = 1 WC, 2 DS, 3 CS | 4 WS | NL = 5 CS, 6 DS, 7 WC.  Rows 3-6 hold the series.
    echo '<div class="bracket-wrap"><div class="bracket">';
    echo '<div class="b-league" style="grid-column:1 / span 3;grid-row:1">American League</div>';
    echo '<div class="b-league" style="grid-column:5 / span 3;grid-row:1">National League</div>';
    foreach ([1 => 'Wild Card', 2 => 'ALDS', 3 => 'ALCS', 4 => 'World Series',
              5 => 'NLCS', 6 => 'NLDS', 7 => 'Wild Card'] as $c => $label)
        echo '<div class="b-head" style="grid-column:' . $c . ';grid-row:2">' . $label . '</div>';
    foreach (['AL' => [1, 2, 3], 'NL' => [7, 6, 5]] as $L => [$cWc, $cDs, $cCs]) {
        render_card($lg[$L]['wc2'], $cWc, 3, $seedOf);   // 4 v 5 on top
        render_card($lg[$L]['wc1'], $cWc, 5, $seedOf);   // 3 v 6 below
        render_card($lg[$L]['ds1'], $cDs, 3, $seedOf);
        render_card($lg[$L]['ds2'], $cDs, 5, $seedOf);
        render_card($lg[$L]['cs'],  $cCs, 4, $seedOf);
    }
    render_card($ws, 4, 4, $seedOf);
    echo '</div></div>';

    if ($ws['winner']) {
        echo '<div id="status" style="margin-top:16px">' . (int)$season . ' World Series champion: <strong>' . h($ws['winner']['name']) . '</strong></div>';
    } else {
        echo '<div id="status" style="margin-top:16px">Click a G1, G2, … link under a series to open that game\'s box score.</div>';
    }
} catch (PDOException $e) {
    echo '<div id="status">Could not load the bracket: ' . h($e->getMessage()) . '</div>';
}
page_end();
