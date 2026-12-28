<?php
// One shared top menu for every page. Admin links only appear when logged in.
require_once __DIR__ . '/auth.php';

function site_nav($active = '') {
    $page = $active !== '' ? $active : basename($_SERVER['SCRIPT_NAME']);
    // pages that live under a menu item
    $under = ['player.php' => 'players.php', 'team.php' => 'teams.php', 'box_score.php' => 'games.php'];
    $cur = $under[$page] ?? $page;
    $links = ['team_stats.php' => 'Team stats', 'leaders.php' => 'Leaders', 'records.php' => 'Records', 'league_batting.php' => 'Batting',
              'league_pitching.php' => 'Pitching', 'games.php' => 'Games', 'bracket.php' => 'Bracket'];
    $league = ['players.php' => 'Players', 'teams.php' => 'Teams', 'series.php' => 'Series'];
    $admin = ['add_player.php' => 'Add players', 'add_team.php' => 'Add team', 'roster.php' => 'Rosters'];

    $item = function ($href, $label, $extra = '') use ($cur) {
        return '<a href="' . $href . '" class="' . trim($extra . ($href === $cur ? ' active' : '')) . '">' . htmlspecialchars($label) . '</a>';
    };
    // A menu that opens when you hover over it (or click it, on a touch screen)
    $dropdown = function ($label, $items, $cls = '') use ($item, $cur) {
        $html = '<div class="nav-dd ' . $cls . '"><button type="button" class="nav-dd-btn' . (array_key_exists($cur, $items) ? ' active' : '') . '">'
              . htmlspecialchars($label) . '</button><div class="nav-dd-menu">';
        foreach ($items as $href => $text) $html .= $item($href, $text);
        return $html . '</div></div>';
    };

    echo '<nav class="topnav"><div class="topnav-inner"><a class="brand" href="/index.html">Baseball Database</a>'
       . '<button type="button" class="nav-toggle" aria-label="Menu" aria-expanded="false" '
       . 'onclick="var n=this.closest(\'.topnav\');n.classList.toggle(\'open\');this.setAttribute(\'aria-expanded\',n.classList.contains(\'open\'))">&#9776;</button>'
       . '<div class="nav-links">';
    foreach ($links as $href => $label) echo $item($href, $label);
    echo $dropdown('League', $league);
    if (is_logged_in()) {
        echo $item('enter_game.php', 'Enter game', 'push admin-link');
        echo $dropdown('Admin', $admin, 'admin right');
        echo '<span class="nav-logout">' . logout_form() . '</span>';
    } else {
        echo '<a class="push admin-link" href="login.php">Log in</a>';
    }
    echo '</div></div></nav>'
       . '<script>document.addEventListener("click",function(e){var b=e.target.closest(".nav-dd-btn");'
       . 'document.querySelectorAll(".nav-dd.open").forEach(function(d){if(!b||b.parentNode!==d)d.classList.remove("open")});'
       . 'if(b)b.parentNode.classList.toggle("open")})</script>';
}
