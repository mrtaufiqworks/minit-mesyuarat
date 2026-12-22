<?php
require_once __DIR__ . '/lib.php';
require_login_page();
$m = load_meeting($_GET['id'] ?? '');
if (!$m) { header('Location: index.php'); exit; }
$incomplete = count($m['done']) < count($m['bounds']);
?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($m['title']) ?></title><link rel="stylesheet" href="assets/app.css"></head><body>
<header class="top"><div class="wrap row"><a href="index.php">← Senarai</a><b id="hTitle"><?= h($m['title']) ?></b><span id="saveState" class="muted small"></span></div></header>
<div class="wrap">
<?php if ($incomplete): ?><p class="alert warn">Transkrip belum lengkap (<?= count($m['done']) ?>/<?= count($m['bounds']) ?>). <a href="proses.php?id=<?= $m['id'] ?>">Sambung proses →</a></p><?php endif; ?>

<nav class="tabs"><button class="on" data-tab="t1">📄 Transkrip</button><button data-tab="t2">📝 Draf Minit</button></nav>

<!-- ============ TRANSKRIP ============ -->
<section id="t1" class="card">
<div class="toolbar">
<label class="btn sm">🔊 Buka audio untuk semak<input type="file" id="audioFile" accept="audio/*,video/*" hidden></label>
<audio id="player" controls hidden></audio>
<label class="chk" id="followWrap" hidden><input type="checkbox" id="follow" checked> Ikut audio</label>
</div>
<div class="toolbar">
<input type="search" id="q" placeholder="Cari dalam transkrip…">
<button class="btn sm primary" id="saveT">💾 Simpan</button>
<button class="btn sm" id="copyT">Salin semua</button>
<a class="btn sm" href="export.php?id=<?= $m['id'] ?>&what=transkrip&type=doc">⬇ Word</a>
<a class="btn sm" href="export.php?id=<?= $m['id'] ?>&what=transkrip&type=txt">⬇ TXT</a>
</div>
<p class="muted small">Klik masa untuk dengar bahagian itu. Klik teks untuk betulkan. Isi <b>Penutur</b> (cth: Pengerusi) — membantu AI tulis minit dengan tepat. <kbd>Ctrl+S</kbd> untuk simpan.</p>
<datalist id="spList"></datalist>
<div id="segs"></div>
</section>

<!-- ============ DRAF MINIT ============ -->
<section id="t2" class="card" hidden>
<div class="grid2">
<label>Tajuk<input id="f_title"></label>
<label>Tarikh<input type="date" id="f_date"></label>
<label>Masa<input id="f_time" placeholder="cth: 8.30 malam – 10.45 malam"></label>
<label>Tempat<input id="f_venue" placeholder="cth: Bilik Mesyuarat / Google Meet"></label>
<label>Kehadiran <small>(satu nama setiap baris)</small><textarea id="f_attendees" rows="6" placeholder="Tuan Ali bin Abu — Pengerusi&#10;Puan Siti — Setiausaha&#10;…"></textarea></label>
<label>Agenda <small>(pilihan, satu setiap baris)</small><textarea id="f_agenda" rows="6" placeholder="1. Perutusan Pengerusi&#10;2. Pengesahan minit lalu&#10;3. Perkara berbangkit&#10;4. Laporan kewangan&#10;5. Hal-hal lain"></textarea></label>
</div>
<div class="toolbar">
<button class="btn primary" id="gen">✨ Jana Draf Minit (AI)</button>
<span id="genStatus" class="muted small"></span>
</div>
<textarea id="minit" rows="28" placeholder="Draf minit akan muncul di sini. Anda boleh sunting terus."></textarea>
<div class="toolbar">
<button class="btn sm primary" id="saveM">💾 Simpan</button>
<button class="btn sm" id="copyM">Salin</button>
<a class="btn sm" href="export.php?id=<?= $m['id'] ?>&what=minit&type=doc" id="dlDoc">⬇ Word</a>
<a class="btn sm" href="export.php?id=<?= $m['id'] ?>&what=minit&type=txt" id="dlTxt">⬇ TXT</a>
</div>
<p class="muted small">⚠️ Draf AI — sila semak semula, terutama bahagian bertanda <b>[SEMAK]</b>, nama, angka dan keputusan.</p>
</section>
</div>
<script>window.MEETING = <?= json_encode($m, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<script src="assets/lihat.js"></script>
</body></html>
