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
