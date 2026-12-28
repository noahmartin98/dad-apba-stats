<?php
// Single-game records: the best individual and team performances in one game.
require __DIR__ . '/stats_lib.php';
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// One card. $items = [[whoHtml, gameHtml, value], ...] (any order). Shows the top 5; a tie past 5th place is named
// in full if it fits in 10 rows, otherwise the card says "N tied at X".
function record_card($title, $items, $fmt) {
    usort($items, function ($a, $b) {
        if ($a[2] == $b[2]) return strcmp(strip_tags($a[0]), strip_tags($b[0]));
        return $b[2] <=> $a[2];
    });
    echo '<div class="leader-card"><h3>' . h($title) . '</h3>';
    if (!$items) {
        echo '<p class="hint">No records yet.</p></div>';
        return;
    }
    $disp = array_map(function ($it) use ($fmt) { return (string)$fmt($it[2]); }, $items);
    $n = count($items);
    $size = array_count_values($disp);
    $shown = min(5, $n);
    $collapsed = null;
    if ($n > 5 && $disp[5] === $disp[4]) {
        $start = array_search($disp[4], $disp, true);
        $end = $start + $size[$disp[4]];
        if ($end <= 10) { $shown = $end; } else { $collapsed = $disp[4]; $shown = $start; }
    }
    $rank = [];
    foreach ($disp as $i => $d) $rank[$i] = ($i > 0 && $d === $disp[$i - 1]) ? $rank[$i - 1] : $i + 1;
    echo '<ol>';
    for ($i = 0; $i < $shown; $i++) {
        echo '<li' . ($rank[$i] === 1 ? ' class="top"' : '') . '><span class="rk">' . ($size[$disp[$i]] > 1 ? 'T-' : '') . $rank[$i] . '</span>'
           . '<span class="who">' . $items[$i][0] . ' <span class="tm">' . $items[$i][1] . '</span></span><span class="val">' . h($disp[$i]) . '</span></li>';
    }
    if ($collapsed !== null) echo '<li class="more">' . $size[$collapsed] . ' tied at ' . h($collapsed) . '</li>';
    echo '</ol></div>';
}

// "2023 WC G2" for a playoff game, "2023 RS" for a regular-season game
function series_label($r) {
    $abbr = ['Wild Card' => 'WC', 'Division Series' => 'DS', 'Championship Series' => 'CS', 'World Series' => 'WS'];
    if (empty($r['round'])) return $r['season'] . ' RS';
    $label = $r['season'] . ' ' . ($abbr[$r['round']] ?? $r['round']);
    if (!empty($r['game_number'])) $label .= ' G' . (int)$r['game_number'];
    return $label;
}

function game_html($r) {
    return '<a href="box_score.php?game_id=' . (int)$r['game_id'] . '">' . h(series_label($r)) . '</a>';
}
function name_html($r) {
    return '<a href="player.php?player_id=' . (int)$r['player_id'] . '">' . h($r['first_name'] . ' ' . $r['last_name']) . '</a> <span class="tabbr">' . h($r['team'] ?? '') . '</span>';
}

page_start('Single-game records', 'Single-game records');
try {
    $seasons = seasons($conn);
    $season = 0;
    $pick = (string)($_GET['season'] ?? 'all');
    if (preg_match('/^\d+$/', $pick) && in_array((int)$pick, array_map('intval', $seasons), true)) $season = (int)$pick;
    season_form($seasons, $season);
    $where = $season ? ' AND g.season = ?' : '';
    $params = $season ? [$season] : [];
    $joins = "JOIN game g ON g.game_id = X.game_id";
    $int = function ($v) { return (string)(int)$v; };

    // ---------- Batting ----------
    $st = $conn->prepare("SELECT b.player_id, b.hits, b.doubles, b.triples, b.home_runs, b.rbi, b.runs, b.walks, b.stolen_bases,
            p.first_name, p.last_name, g.game_id, g.game_date, g.season, g.round, g.game_number, pt.abbr AS team
        FROM batting_statline b JOIN player p ON p.player_id = b.player_id JOIN team pt ON pt.team_id = b.team_id " . str_replace('X.', 'b.', $joins) . " WHERE 1=1$where");
    $st->execute($params);
    $bat = $st->fetchAll(PDO::FETCH_ASSOC);
    $batCards = [
        'Hits' => fn($r) => (int)$r['hits'], 'Home runs' => fn($r) => (int)$r['home_runs'], 'RBI' => fn($r) => (int)$r['rbi'],
        'Runs' => fn($r) => (int)$r['runs'], 'Doubles' => fn($r) => (int)$r['doubles'], 'Triples' => fn($r) => (int)$r['triples'],
        'Total bases' => fn($r) => (int)$r['hits'] + (int)$r['doubles'] + 2 * (int)$r['triples'] + 3 * (int)$r['home_runs'],
        'Walks' => fn($r) => (int)$r['walks'], 'Stolen bases' => fn($r) => (int)$r['stolen_bases'],
    ];
    echo '<h2>Batting</h2><div class="leaders records">';
    foreach ($batCards as $title => $fn) {
        $items = [];
        foreach ($bat as $r) { $v = $fn($r); if ($v > 0) $items[] = [name_html($r), game_html($r), $v]; }
        record_card($title, $items, $int);
    }
    echo '</div>';

    // ---------- Pitching ----------
    $st = $conn->prepare("SELECT ps.player_id, ps.strikeouts, ps.outs_recorded, p.first_name, p.last_name,
            g.game_id, g.game_date, g.season, g.round, g.game_number, pt.abbr AS team
        FROM pitching_statline ps JOIN player p ON p.player_id = ps.player_id JOIN team pt ON pt.team_id = ps.team_id " . str_replace('X.', 'ps.', $joins) . " WHERE 1=1$where");
    $st->execute($params);
    $pit = $st->fetchAll(PDO::FETCH_ASSOC);
    echo '<h2>Pitching</h2><div class="leaders records">';
    foreach (['Strikeouts' => ['strikeouts', $int], 'Innings pitched' => ['outs_recorded', function ($v) { return fmt_ip($v); }]] as $title => [$col, $fmt]) {
        $items = [];
        foreach ($pit as $r) if ((int)$r[$col] > 0) $items[] = [name_html($r), game_html($r), (int)$r[$col]];
        record_card($title, $items, $fmt);
    }
    echo '</div>';

    // ---------- Teams and games ----------
    $st = $conn->prepare("SELECT g.game_id, g.game_date, g.season, g.round, g.game_number, g.extras,
            a.runs AS ar, a.hits AS ah, ta.abbr AS aa, ta.team_id AS atid,
            h.runs AS hr_, h.hits AS hh, th.abbr AS hab, th.team_id AS htid
        FROM game g
        JOIN team_statline a ON a.game_id = g.game_id AND a.home_away = 'A' JOIN team ta ON ta.team_id = a.team_id
        JOIN team_statline h ON h.game_id = g.game_id AND h.home_away = 'H' JOIN team th ON th.team_id = h.team_id
        WHERE 1=1$where");
    $st->execute($params);
    $games = $st->fetchAll(PDO::FETCH_ASSOC);
    $tl = function ($id, $abbr) { return '<a href="team.php?team_id=' . (int)$id . '">' . h($abbr) . '</a>'; };
    $runs = $hits = $margin = $combined = $longest = [];
    foreach ($games as $g) {
        $gameLink = game_html($g);
        $runs[]   = [$tl($g['atid'], $g['aa']), $gameLink, (int)$g['ar']];
        $runs[]   = [$tl($g['htid'], $g['hab']), $gameLink, (int)$g['hr_']];
        $hits[]   = [$tl($g['atid'], $g['aa']), $gameLink, (int)$g['ah']];
        $hits[]   = [$tl($g['htid'], $g['hab']), $gameLink, (int)$g['hh']];
        $d = (int)$g['ar'] - (int)$g['hr_'];
        if ($d > 0) $margin[] = [$tl($g['atid'], $g['aa']), $gameLink, $d];
        if ($d < 0) $margin[] = [$tl($g['htid'], $g['hab']), $gameLink, -$d];
        $score = h($g['aa'] . ' ' . $g['ar'] . ', ' . $g['hab'] . ' ' . $g['hr_']);
        $dateLink = '<a href="box_score.php?game_id=' . (int)$g['game_id'] . '">' . h(series_label($g)) . '</a>';
        $combined[] = [$score, $dateLink, (int)$g['ar'] + (int)$g['hr_']];
        if ((int)$g['extras'] > 9) $longest[] = [$score, $dateLink, (int)$g['extras']];
    }
    echo '<h2>Teams and games</h2><div class="leaders records">';
    record_card('Most runs by a team', $runs, $int);
    record_card('Most hits by a team', $hits, $int);
    record_card('Biggest margin of victory', $margin, $int);
    record_card('Most combined runs', $combined, $int);
    record_card('Longest game (innings)', $longest, $int);
    echo '</div><p class="sub">Click a date to open that game’s box score.</p>';
} catch (PDOException $e) {
    echo '<div id="status">Could not load records: ' . h($e->getMessage()) . '</div>';
}
page_end();
