<?php
// Login helpers. The login is a signed cookie, so nothing is stored on the server
// (works on any host). Changing the password hash in admin-config.php logs everyone out.
const AUTH_COOKIE = 'apba_auth';
const AUTH_DAYS   = 30;     // how long he stays logged in on one browser

header('X-Frame-Options: DENY');
header('Cache-Control: no-store');

function auth_key() {
    $cfg  = is_file(__DIR__ . '/admin-config.php') ? require __DIR__ . '/admin-config.php' : [];
    $hash = $cfg['password_hash'] ?? '';
    return $hash === '' ? null : hash('sha256', 'apba-auth|' . $hash, true);
}
function auth_https() {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}
function auth_cookie_opts($expires) {
    return ['expires' => $expires, 'path' => '/', 'secure' => auth_https(), 'httponly' => true, 'samesite' => 'Lax'];
}
function is_logged_in() {
    $k = auth_key();
    if (!$k) return false;
    $parts = explode('.', $_COOKIE[AUTH_COOKIE] ?? '', 2);
    if (count($parts) !== 2 || !preg_match('/^\d+$/', $parts[0]) || (int)$parts[0] < time()) return false;
    return hash_equals(hash_hmac('sha256', 'auth|' . $parts[0], $k), $parts[1]);
}
function login_set() {
    $exp = time() + AUTH_DAYS * 86400;
    $val = $exp . '.' . hash_hmac('sha256', 'auth|' . $exp, auth_key());
    setcookie(AUTH_COOKIE, $val, auth_cookie_opts($exp));
    $_COOKIE[AUTH_COOKIE] = $val;
}
function logout_clear() { setcookie(AUTH_COOKIE, '', auth_cookie_opts(time() - 3600)); unset($_COOKIE[AUTH_COOKIE]); }
function require_login() {
    if (!is_logged_in()) { header('Location: login.php?next=' . urlencode(basename($_SERVER['SCRIPT_NAME']))); exit; }
}
// Hidden form token tied to the login cookie, so another website can't submit forms for him
function csrf_token() { $k = auth_key(); return $k ? hash_hmac('sha256', 'csrf|' . ($_COOKIE[AUTH_COOKIE] ?? ''), $k) : ''; }
function csrf_ok() { $e = csrf_token(); return $e !== '' && hash_equals($e, (string)($_POST['csrf'] ?? '')); }
function logout_form() {
    return '<form method="post" action="logout.php" style="display:inline"><input type="hidden" name="csrf" value="' . csrf_token()
         . '"><button class="linkbtn" type="submit">Log out</button></form>';
}
