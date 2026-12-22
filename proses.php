<?php
require_once __DIR__ . '/lib.php';
require_login_page();
$m = load_meeting($_GET['id'] ?? '');
if (!$m) { header('Location: index.php'); exit; }
?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Proses — <?= h($m['title']) ?></title><link rel="stylesheet" href="assets/app.css"></head><body>
<header class="top"><div class="wrap row"><a href="index.php">← Senarai</a><b><?= h($m['title']) ?></b><span></span></div></header>
<div class="wrap">
<div class="card">
<h2>Transkrip rakaman</h2>
<p class="muted">Tarikh: <?= h(date('d/m/Y', strtotime($m['date']))) ?>
<?php if ($m['filename']): ?> · Fail asal: <b><?= h($m['filename']) ?></b><?php endif; ?></p>
<?php if ($m['done']): ?>
<p class="alert warn">Proses sebelum ini terhenti di <?= count($m['done']) ?>/<?= count($m['bounds']) ?> bahagian. Pilih <b>fail yang sama</b> untuk sambung — bahagian yang dah siap tak akan diulang.</p>
<?php endif; ?>
<label class="drop" id="drop">
<input type="file" id="file" accept="audio/*,video/*,.mp3,.m4a,.wav,.aac,.ogg,.opus,.webm,.flac,.amr,.wma,.mp4,.m4v,.mov,.mkv,.avi,.wmv,.3gp,.ts,.mts,.mpg">
<span id="dropText">🎙️ Klik atau seret fail rakaman ke sini<br><small>Audio: MP3, M4A, WAV, AAC, OGG, AMR, WMA · Video: MP4, MOV, MKV, AVI, WMV, 3GP (Zoom/Meet/telefon OK)</small></span>
</label>
<button class="btn primary big" id="start" disabled>Mula transkrip</button>

<div id="prog" hidden>
<div class="bar"><div id="barFill"></div></div>
<p id="status" class="status"></p>
<ol id="log" class="log"></ol>
</div>
<p class="muted small">💡 Jangan tutup tab ini semasa proses. Audio diproses dalam browser dan dihantar ke Groq Whisper sebahagian demi sebahagian (±6 minit setiap satu). Kalau terhenti, buka semula halaman ini dan pilih fail sama untuk sambung.</p>
</div>
</div>
<script>window.MEETING = <?= json_encode($m, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<script src="assets/proses.js"></script>
</body></html>
