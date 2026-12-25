<?php
// League leaders: top 5 in a handful of batting and pitching categories.
require __DIR__ . '/stats_lib.php';
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
$conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// All players ranked best-first for a category. $val returns a number (or null to skip a player).
function ranked($rows, $val, $lowBest = false, $needPositive = true) {
    $items = [];
    foreach ($rows as $r) {
        $v = $val($r);
        if ($v === null || ($needPositive && $v <= 0)) continue;
        $items[] = [$r, $v];
    }
    usort($items, function ($a, $b) use ($lowBest) {
        if ($a[1] == $b[1]) return strcmp($a[0]['last_name'], $b[0]['last_name']);
        return $lowBest ? ($a[1] <=> $b[1]) : ($b[1] <=> $a[1]);
    });
    return $items;
}
// Shows the top 5. A tie that runs past 5th place is named in full if it fits in 10 rows; otherwise the card says "N tied at X".
function leader_card($title, $items, $fmt, $note = '') {
    echo '<div class="leader-card"><h3>' . h($title) . '</h3>';
    if (!$items) {
        echo '<p class="hint">No qualifying players yet.</p>';
    } else {
        $disp = array_map(function ($it) use ($fmt) { return (string)$fmt($it[1]); }, $items);   // ties are judged on what is displayed
        $n = count($items);
        $size = array_count_values($disp);
        $shown = min(5, $n);
        $collapsed = null;                                   // the tied value that gets summarised, if any
        if ($n > 5 && $disp[5] === $disp[4]) {                // a tie runs past 5th place
            $start = array_search($disp[4], $disp, true);
            $end = $start + $size[$disp[4]];                   // one past the last tied player
            if ($end <= 10) {
                $shown = $end;                                 // the whole tie fits in 10 rows: name everyone
            } else {
                $collapsed = $disp[4];                         // too many to list: just say how many are tied
                $shown = $start;
            }
        }
        $rank = [];
        foreach ($disp as $i => $d) $rank[$i] = ($i > 0 && $d === $disp[$i - 1]) ? $rank[$i - 1] : $i + 1;
        echo '<ol>';
        for ($i = 0; $i < $shown; $i++) {
            $r = $items[$i][0];
            echo '<li' . ($rank[$i] === 1 ? ' class="top"' : '') . '><span class="rk">' . ($size[$disp[$i]] > 1 ? 'T-' : '') . $rank[$i] . '</span>'
               . '<span class="who"><a href="player.php?player_id=' . (int)$r['player_id'] . '">' . h($r['first_name'] . ' ' . $r['last_name']) . '</a>'
               . ' <span class="tm">' . h($r['teams']) . '</span></span><span class="val">' . h($disp[$i]) . '</span></li>';
        }
        if ($collapsed !== null) echo '<li class="more">' . $size[$collapsed] . ' tied at ' . h($collapsed) . '</li>';
        echo '</ol>';
    }
    if ($note) echo '<p class="leader-note">' . h($note) . '</p>';
    echo '</div>';
}

page_start('League leaders', 'League leaders');
try {
    $seasons = seasons($conn);
    $season = pick_season($seasons);
    season_form($seasons, $season);
    $where = $season ? ' WHERE g.season = ?' : '';
    $params = $season ? [$season] : [];

    // Most games any team has played, to set the minimums for rate stats (AVG, ERA, ...)
    $st = $conn->prepare("SELECT COALESCE(MAX(c), 0) FROM (SELECT COUNT(*) AS c FROM team_statline ts
                          JOIN game g ON g.game_id = ts.game_id$where GROUP BY ts.team_id) x");
    $st->execute($params);
    $maxG = (int)$st->fetchColumn();
    $minAB = max(1, (int)ceil($maxG * 2));        // 2 at-bats per team game
    $minOuts = max(3, (int)ceil($maxG * 1.5));    // half an inning per team game

    $st = $conn->prepare("SELECT p.player_id, p.first_name, p.last_name,
            GROUP_CONCAT(DISTINCT t.abbr ORDER BY t.abbr SEPARATOR '/') AS teams, " . BAT_SUM . "
        FROM batting_statline b JOIN game g ON g.game_id = b.game_id
        JOIN player p ON p.player_id = b.player_id JOIN team t ON t.team_id = b.team_id$where
        GROUP BY p.player_id, p.first_name, p.last_name");
    $st->execute($params);
    $bat = $st->fetchAll(PDO::FETCH_ASSOC);

    $st = $conn->prepare("SELECT p.player_id, p.first_name, p.last_name,
            GROUP_CONCAT(DISTINCT t.abbr ORDER BY t.abbr SEPARATOR '/') AS teams, " . PIT_SUM . "
        FROM pitching_statline ps JOIN game g ON g.game_id = ps.game_id
        JOIN player p ON p.player_id = ps.player_id JOIN team t ON t.team_id = ps.team_id$where
        GROUP BY p.player_id, p.first_name, p.last_name");
    $st->execute($params);
    $pit = $st->fetchAll(PDO::FETCH_ASSOC);

    $int  = function ($v) { return (string)(int)$v; };
    $rate = function ($v) { $s = number_format($v, 3, '.', ''); return $v < 1 ? ltrim($s, '0') : $s; };
    $two  = function ($v) { return number_format($v, 2, '.', ''); };
    $qAB  = function ($r) use ($minAB) { return (int)$r['ab'] >= $minAB; };
    $obp  = function ($r) { $d = (int)$r['ab'] + (int)$r['bb'] + (int)$r['hbp'] + (int)$r['sf']; return $d ? ((int)$r['ht'] + (int)$r['bb'] + (int)$r['hbp']) / $d : null; };
    $slg  = function ($r) { return (int)$r['ab'] ? ((int)$r['ht'] + (int)$r['dbl'] + 2 * (int)$r['tpl'] + 3 * (int)$r['hr']) / (int)$r['ab'] : null; };

    echo '<h2>Batting leaders</h2><div class="leaders">';
    $note = "Min. $minAB AB";
    leader_card('Batting average', ranked($bat, function ($r) use ($qAB) { return $qAB($r) ? (int)$r['ht'] / (int)$r['ab'] : null; }), $rate, $note);
    leader_card('Home runs', ranked($bat, function ($r) { return (int)$r['hr']; }), $int);
    leader_card('RBI', ranked($bat, function ($r) { return (int)$r['rbi']; }), $int);
    leader_card('Hits', ranked($bat, function ($r) { return (int)$r['ht']; }), $int);
    leader_card('Runs', ranked($bat, function ($r) { return (int)$r['rn']; }), $int);
    leader_card('Stolen bases', ranked($bat, function ($r) { return (int)$r['sb']; }), $int);
    leader_card('On-base %', ranked($bat, function ($r) use ($qAB, $obp) { return $qAB($r) ? $obp($r) : null; }), $rate, $note);
    leader_card('OPS', ranked($bat, function ($r) use ($qAB, $obp, $slg) { return $qAB($r) && $obp($r) !== null ? $obp($r) + $slg($r) : null; }), $rate, $note);
    echo '</div><p class="sub"><a href="league_batting.php' . ($season ? '?season=' . $season : '?season=all') . '">See every player’s batting stats →</a></p>';

    echo '<h2>Pitching leaders</h2><div class="leaders">';
    $note = 'Min. ' . fmt_ip($minOuts) . ' IP';
    $qIP = function ($r) use ($minOuts) { return (int)$r['outs'] >= $minOuts; };
    leader_card('Wins', ranked($pit, function ($r) { return (int)$r['w']; }), $int);
    leader_card('Saves', ranked($pit, function ($r) { return (int)$r['sv']; }), $int);
    leader_card('Strikeouts', ranked($pit, function ($r) { return (int)$r['so']; }), $int);
    leader_card('Innings pitched', ranked($pit, function ($r) { return (int)$r['outs']; }), function ($v) { return fmt_ip($v); });
    leader_card('ERA', ranked($pit, function ($r) use ($qIP) { return $qIP($r) ? (int)$r['er'] * 27 / (int)$r['outs'] : null; }, true, false), $two, $note);
    leader_card('WHIP', ranked($pit, function ($r) use ($qIP) { return $qIP($r) ? ((int)$r['bb'] + (int)$r['ht']) * 3 / (int)$r['outs'] : null; }, true, false), $two, $note);
    echo '</div><p class="sub"><a href="league_pitching.php' . ($season ? '?season=' . $season : '?season=all') . '">See every pitcher’s stats →</a></p>';
} catch (PDOException $e) {
    echo '<div id="status">Could not load leaders: ' . h($e->getMessage()) . '</div>';
}
page_end();
