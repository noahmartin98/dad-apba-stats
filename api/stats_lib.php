<?php
// Shared helpers for the stats pages (player, team, league batting/pitching).

require_once __DIR__ . '/navbar.php';

if (!function_exists('h')) {
    function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}

const BAT_HEAD = ['G','AB','R','H','2B','3B','HR','RBI','SB','BB','SO','AVG','OBP','SLG','OPS'];
const PIT_HEAD = ['G','GS','W','L','SV','IP','H','R','ER','BB','SO','ERA','WHIP'];

// SQL pieces that total a group of batting / pitching lines (b = batting_statline, ps = pitching_statline)
const BAT_SUM = "COUNT(*) AS gp, SUM(b.at_bats) AS ab, SUM(b.runs) AS rn, SUM(b.hits) AS ht, SUM(b.doubles) AS dbl,
    SUM(b.triples) AS tpl, SUM(b.home_runs) AS hr, SUM(b.rbi) AS rbi, SUM(b.stolen_bases) AS sb, SUM(b.walks) AS bb,
    SUM(b.strikeouts) AS so, SUM(b.hit_by_pitch) AS hbp, SUM(b.sac_flies) AS sf";
const PIT_SUM = "COUNT(*) AS gp, SUM(ps.game_started) AS gs, SUM(ps.outs_recorded) AS outs, SUM(ps.win) AS w, SUM(ps.loss) AS l, SUM(ps.save_credit) AS sv,
    SUM(ps.hits) AS ht, SUM(ps.runs) AS rn, SUM(ps.earned_runs) AS er, SUM(ps.walks) AS bb, SUM(ps.strikeouts) AS so";

function rate($num, $den, $places = 3) {
    if (!$den) return '-';
    $v = number_format($num / $den, $places, '.', '');
    return ($places === 3 && $v[0] === '0') ? substr($v, 1) : $v;   // .312 instead of 0.312
}
function fmt_ip($outs) { $outs = (int)$outs; return intdiv($outs, 3) . '.' . ($outs % 3); }

function bat_cells($r) {
    $ab = (int)$r['ab']; $h = (int)$r['ht']; $bb = (int)$r['bb']; $hbp = (int)$r['hbp']; $sf = (int)$r['sf'];
    $d = (int)$r['dbl']; $t = (int)$r['tpl']; $hr = (int)$r['hr'];
    $obpDen = $ab + $bb + $hbp + $sf;
    $tb = $h + $d + 2 * $t + 3 * $hr;
    $ops = ($ab && $obpDen) ? ($h + $bb + $hbp) / $obpDen + $tb / $ab : null;
    return [(int)$r['gp'], $ab, (int)$r['rn'], $h, $d, $t, $hr, (int)$r['rbi'], (int)$r['sb'], $bb, (int)$r['so'],
            rate($h, $ab), rate($h + $bb + $hbp, $obpDen), rate($tb, $ab), $ops === null ? '-' : rate($ops, 1)];
}
function pit_cells($r) {
    $o = (int)$r['outs']; $er = (int)$r['er']; $h = (int)$r['ht']; $bb = (int)$r['bb'];
    return [(int)$r['gp'], (int)$r['gs'], (int)$r['w'], (int)$r['l'], (int)$r['sv'], fmt_ip($o), $h, (int)$r['rn'], $er, $bb, (int)$r['so'],
            rate($er * 27, $o, 2), rate(($bb + $h) * 3, $o, 2)];
}

function game_label($date, $season) { return $date ? date('M j, Y', strtotime($date)) : $season . ' season'; }
function game_result($my, $opp) {
    if ($my === null || $opp === null) return '-';
    return ($my > $opp ? 'W' : ($my < $opp ? 'L' : 'T')) . " $my-$opp";
}
function player_link($r) {
    return '<a href="player.php?player_id=' . (int)$r['player_id'] . '">' . h($r['last_name'] . ', ' . $r['first_name']) . '</a>';
}

// Prints a stats table. $rows = [[firstCellHtml, [cells...]], ...]; $total = [label, [cells...]] or null
function stat_table($first, $heads, $rows, $sortable = false, $total = null, $empty = 'Nothing to show yet.') {
    if (!$rows) { echo '<p class="sub">' . h($empty) . '</p>'; return; }
    echo '<div class="table-wrap"><table class="box' . ($sortable ? ' sortable' : '') . '"><thead><tr><th>' . h($first) . '</th>';
    foreach ($heads as $x) echo '<th>' . h($x) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td>' . $r[0] . '</td>';
        foreach ($r[1] as $c) echo '<td>' . h($c) . '</td>';
        echo '</tr>';
    }
    if ($total) {
        echo '<tr class="tot"><td>' . h($total[0]) . '</td>';
        foreach ($total[1] as $c) echo '<td>' . h($c) . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}

// Search box that filters the table on the page as you type (the filtering code lives in sort.js)
function search_box($placeholder = 'Search…') {
    echo '<input type="search" class="table-search" placeholder="' . h($placeholder) . '" aria-label="' . h($placeholder) . '" autocomplete="off">';
}

// Season filter (defaults to the latest season in the database; "all" = every season)
function seasons($conn) { return $conn->query('SELECT DISTINCT season FROM game ORDER BY season DESC')->fetchAll(PDO::FETCH_COLUMN); }
function pick_season($seasons) {
    $s = $_GET['season'] ?? '';
    if ($s === 'all') return 0;
    if (preg_match('/^\d+$/', $s) && in_array((int)$s, array_map('intval', $seasons), true)) return (int)$s;
    return $seasons ? (int)$seasons[0] : 0;
}
function season_form($seasons, $cur, $keep = []) {
    echo '<form method="get" class="filters">';
    foreach ($keep as $k => $v) echo '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    echo '<label>Season <select name="season" onchange="this.form.submit()"><option value="all"' . ($cur ? '' : ' selected') . '>All seasons</option>';
    foreach ($seasons as $s) echo '<option value="' . (int)$s . '"' . ((int)$s === $cur ? ' selected' : '') . '>' . (int)$s . '</option>';
    echo '</select></label></form>';
}

function page_start($title, $h1, $sub = '') {
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>' . h($title) . '</title><link rel="stylesheet" href="/style.css"></head><body>';
    site_nav();
    echo '<main class="wide"><h1>' . h($h1) . '</h1>' . ($sub ? '<p class="sub">' . h($sub) . '</p>' : '');
}
function page_end() { echo '<script src="/sort.js"></script></main></body></html>'; }
