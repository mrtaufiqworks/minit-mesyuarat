<?php
require_once __DIR__ . '/lib.php';
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (APP_PASSWORD !== '' && hash_equals(APP_PASSWORD, (string)($_POST['pw'] ?? ''))) {
        session_regenerate_id(true);
        $_SESSION['minit_ok'] = 1;
        header('Location: index.php'); exit;
    }
    sleep(1);
    $err = 'Kata laluan salah.';
}
if (isset($_GET['keluar'])) { $_SESSION = []; session_destroy(); header('Location: login.php'); exit; }
?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Log Masuk — Minit</title><link rel="stylesheet" href="assets/app.css"></head><body>
<div class="wrap narrow"><div class="card">
<h1>Sistem Minit Mesyuarat</h1>
<?php if ($err): ?><p class="alert err"><?= h($err) ?></p><?php endif; ?>
<form method="post"><label>Kata laluan<input type="password" name="pw" autofocus required></label>
<button class="btn primary">Masuk</button></form>
</div></div></body></html>
