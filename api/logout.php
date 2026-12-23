<?php
require __DIR__ . '/auth.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_ok()) logout_clear();
header('Location: /index.html');
