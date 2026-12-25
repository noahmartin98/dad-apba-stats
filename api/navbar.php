<?php
// One shared top menu for every page. Admin links only appear when logged in.
require_once __DIR__ . '/auth.php';

function site_nav($active = '') {
    $page = $active !== '' ? $active : basename($_SERVER['SCRIPT_NAME']);
    // pages that live under a menu item
    $under = ['player.php' => 'players.php', 'team.php' => 'teams.php', 'box_score.php' => 'games.php'];
    $cur = $under[$page] ?? $page;
    $links = ['players.php' => 'Players', 'teams.php' => 'Teams', 'team_stats.php' => 'Team stats', 'leaders.php' => 'Leaders', 'league_batting.php' => 'Batting',
              'league_pitching.php' => 'Pitching', 'games.php' => 'Games', 'bracket.php' => 'Bracket'];
    $admin = ['enter_game.php' => 'Enter game', 'add_player.php' => 'Add players', 'add_team.php' => 'Add team', 'roster.php' => 'Rosters'];

    $item = function ($href, $label, $extra = '') use ($cur) {
        return '<a href="' . $href . '" class="' . trim($extra . ($href === $cur ? ' active' : '')) . '">' . htmlspecialchars($label) . '</a>';
    };
    echo '<nav class="topnav"><div class="topnav-inner"><a class="brand" href="/index.html">Baseball Database</a>'
       . '<button type="button" class="nav-toggle" aria-label="Menu" aria-expanded="false" '
       . 'onclick="var n=this.closest(\'.topnav\');n.classList.toggle(\'open\');this.setAttribute(\'aria-expanded\',n.classList.contains(\'open\'))">&#9776;</button>'
       . '<div class="nav-links">';
    foreach ($links as $href => $label) echo $item($href, $label);
    if (is_logged_in()) {
        echo '<span class="nav-sep"></span>';
        foreach ($admin as $href => $label) echo $item($href, $label, 'admin-link');
        echo '<span class="push">' . logout_form() . '</span>';
    } else {
        echo '<a class="push admin-link" href="login.php">Log in</a>';
    }
    echo '</div></div></nav>';
}
