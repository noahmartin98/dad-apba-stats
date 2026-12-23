<?php
// Read-only JSON for "Load a previous lineup".
//   lineup.php?team_id=7             -> that team's earlier games (newest first)
//   lineup.php?team_id=7&game_id=12  -> the starting lineup that team used in that game
require __DIR__ . '/database-connect.php';   // provides $conn (PDO)
header('Content-Type: application/json');
$out = [];
try {
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $tid = (int)($_GET['team_id'] ?? 0);
    $gid = (int)($_GET['game_id'] ?? 0);

    if ($tid && !$gid) {
        $st = $conn->prepare(
            "SELECT g.game_id, g.game_date, g.season, ts.home_away, ts.runs, ot.runs AS opp_runs, t.abbr AS opp
             FROM game g
             JOIN team_statline ts ON ts.game_id = g.game_id AND ts.team_id = ?
             LEFT JOIN team_statline ot ON ot.game_id = g.game_id AND ot.team_id <> ts.team_id
             LEFT JOIN team t ON t.team_id = ot.team_id
             WHERE EXISTS (SELECT 1 FROM batting_statline b WHERE b.game_id = g.game_id AND b.team_id = ts.team_id)
             ORDER BY g.game_id DESC
             LIMIT 100");
        $st->execute([$tid]);
        $out['games'] = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $label = $r['game_date'] ? date('M j, Y', strtotime($r['game_date'])) : $r['season'] . ' season';
            $label .= ($r['home_away'] === 'A' ? ' @ ' : ' vs ') . ($r['opp'] ?? '?');
            if ($r['runs'] !== null && $r['opp_runs'] !== null) {
                $res = $r['runs'] > $r['opp_runs'] ? 'W' : ($r['runs'] < $r['opp_runs'] ? 'L' : 'T');
                $label .= " ($res {$r['runs']}-{$r['opp_runs']})";
            }
            $out['games'][] = ['game_id' => (int)$r['game_id'], 'label' => $label];
        }
    } elseif ($tid && $gid) {
        // One starter per lineup slot: skip pinch hitters/runners, keep the first row entered for each slot
        $st = $conn->prepare(
            "SELECT batting_order, player_id, position FROM batting_statline
             WHERE game_id = ? AND team_id = ? AND batting_order BETWEEN 1 AND 9
               AND (position IS NULL OR position NOT IN ('PH','PR'))
             ORDER BY batting_order, batting_statline_id");
        $st->execute([$gid, $tid]);
        $seen = [];
        $out['lineup'] = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (isset($seen[$r['batting_order']])) continue;
            $seen[$r['batting_order']] = 1;
            $out['lineup'][] = ['order' => (int)$r['batting_order'], 'player_id' => (int)$r['player_id'], 'position' => (string)$r['position']];
        }
    }
} catch (Throwable $e) {
    http_response_code(500);
    $out = ['error' => 'Could not load lineups.'];
}
echo json_encode($out);
