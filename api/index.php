<?php
// Get the requested URL path (e.g., /api/users or /api/login)
$requestUri = $_SERVER['REQUEST_URI'];

// Strip out query strings (e.g., ?id=123)
$path = parse_url($requestUri, PHP_URL_PATH);

// Clean up the path: strip trailing slashes so /api/users/ matches /api/users
$path = rtrim($path, '/');

// Route the request to the correct file based on the URL path
// ROUTER: Match both Vercel's internal rewritten paths and direct paths
switch ($path) {
    case '/api/players.php':
    case '/players':
        include __DIR__ . '/players.php';
        break;

    case '/api/add_player.php':
    case '/add_player':
        include __DIR__ . '/add_player.php';
        break;

    case '/api/add_team.php':
    case '/add_team':
        include __DIR__ . '/add_team.php';
        break;

    case '/api/admin-config.php':
    case '/admin-config':
        include __DIR__ . '/admin-config.php';
        break;

    case '/api/auth.php':
    case '/auth':
        include __DIR__ . '/auth.php';
        break;

    case '/api/box_score.php':
    case '/box_score':
        include __DIR__ . '/box_score.php';
        break;

    case '/api/bracket.php':
    case '/bracket':
        include __DIR__ . '/bracket.php';
        break;

    case '/api/database-connect.php':
    case '/database-connect':
        include __DIR__ . '/database-connect.php';
        break;

    case '/api/delete_game.php':
    case '/delete_game':
        include __DIR__ . '/delete_game.php';
        break;

    case '/api/enter_game.php':
    case '/enter_game':
        include __DIR__ . '/enter_game.php';
        break;

    case '/api/games.php':
    case '/games':
        include __DIR__ . '/games.php';
        break;

    case '/api/league_batting.php':
    case '/league_batting':
        include __DIR__ . '/league_batting.php';
        break;

    case '/api/league_pitching.php':
    case '/league_pitching':
        include __DIR__ . '/league_pitching.php';
        break;

    case '/api/lineup.php':
    case '/lineup':
        include __DIR__ . '/lineup.php';
        break;

    case '/api/login.php':
    case '/login':
        include __DIR__ . '/login.php';
        break;

    case '/api/logout.php':
    case '/logout':
        include __DIR__ . '/logout.php';
        break;

    case '/api/player.php':
    case '/player':
        include __DIR__ . '/player.php';
        break;

    case '/api/roster.php':
    case '/roster':
        include __DIR__ . '/roster.php';
        break;

    case '/api/stats_lib.php':
    case '/stats_lib':
        include __DIR__ . '/stats_lib.php';
        break;

    case '/api/team.php':
    case '/team':
        include __DIR__ . '/team.php';
        break;

    case '/api/teams.php':
    case '/teams':
        include __DIR__ . '/teams.php';
        break;

    case '/api/leaders.php':
    case '/leaders':
        include __DIR__ . '/leaders.php';
        break;

    case '/api/navbar.php':
    case '/navbar':
        include __DIR__ . '/navbar.php';
        break;

    case '/api/team_stats.php':
    case '/team_stats':
        include __DIR__ . '/team_stats.php';
        break;

    case '/api/records.php':
    case '/records':
        include __DIR__ . '/records.php';
        break;

    case '/api/series.php':
    case '/series':
        include __DIR__ . '/series.php';
        break;
  

    // Add a case block for each of your other PHP files here...

    default:
        // Debug mode: If it still fails, this tells us exactly what path PHP is seeing!
        http_response_code(404);
        echo json_encode([
            "error" => "Endpoint not found",
            "debug_received_path" => $path
        ]);
        break;
}
