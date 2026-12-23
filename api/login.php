<?php
require __DIR__ . '/auth.php';
$cfg  = is_file(__DIR__ . '/admin-config.php') ? require __DIR__ . '/admin-config.php' : [];
$hash = $cfg['password_hash'] ?? '';
$next = basename($_GET['next'] ?? $_POST['next'] ?? '');
if (!in_array($next, ['enter_game.php', 'add_player.php', 'add_team.php'], true)) $next = 'enter_game.php';
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($hash === '') {
        $error = 'No password has been set up yet (see admin-config.php).';
    } elseif (password_verify($_POST['password'] ?? '', $hash)) {
        login_set();
        header('Location: ' . $next); exit;
    } else {
        $error = 'Wrong password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Log in</title>
  <link rel="stylesheet" href="/style.css">
</head>
<body>
  <main style="max-width:420px">
    <h1>Log in</h1>
    <p class="sub"><a href="/index.html">Home</a></p>
    <?php if ($error): ?><div class="errors"><?= htmlspecialchars($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="next" value="<?= htmlspecialchars($next) ?>">
      <input type="password" name="password" placeholder="Password" autocomplete="current-password" autofocus required>
      <button class="btn" type="submit">Log in</button>
    </form>
    <p class="sub" style="margin-top:14px">You'll stay logged in on this browser for <?= AUTH_DAYS ?> days.</p>
  </main>
</body>
</html>
