<?php
require_once __DIR__ . '/lib.php';
require_login_page();

$DEFAULT_PROMPT = 'Okay, assalamualaikum semua, kita mulakan mesyuarat AJK Koperasi Contoh Berhad. Pengerusi, Setiausaha, Naib Setiausaha, Bendahari. Next item, kita bincang pasal syer, dividen dan simpanan anggota.';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['act'] ?? '') === 'baru') {
    $title = trim($_POST['title'] ?? '') ?: 'Mesyuarat';
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['date'] ?? '') ? $_POST['date'] : date('Y-m-d');
    $lang = in_array($_POST['lang'] ?? '', ['ms', 'en', ''], true) ? $_POST['lang'] : 'ms';
    $m = new_meeting($title, $date, $lang, mb_substr(trim($_POST['prompt'] ?? ''), 0, 600));
    save_meeting($m);
    header('Location: proses.php?id=' . $m['id']); exit;
}
$list = list_meetings();
?><!doctype html><html lang="ms"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Minit Mesyuarat</title><link rel="stylesheet" href="assets/app.css"></head><body>
<header class="top"><div class="wrap row"><b>📝 Transkrip &amp; Minit Mesyuarat</b>
<?php if (APP_PASSWORD !== ''): ?><a href="login.php?keluar=1">Log keluar</a><?php endif; ?></div></header>
<div class="wrap">
<?php if (GROQ_API_KEY === ''): ?>
<p class="alert err">⚠️ <b>GROQ_API_KEY</b> belum diisi dalam <code>config.php</code>. Dapatkan key percuma di console.groq.com/keys.</p>
<?php endif; ?>

<div class="card">
<h2>Mesyuarat baru</h2>
<form method="post" class="grid2">
<input type="hidden" name="act" value="baru">
<label>Tajuk mesyuarat<input name="title" required placeholder="cth: Mesyuarat AJK Kali Ke-5 2026"></label>
<label>Tarikh<input type="date" name="date" value="<?= date('Y-m-d') ?>" required></label>
<label>Bahasa rakaman
<select name="lang">
<option value="ms" selected>Campur Melayu + English (disyorkan)</option>
<option value="en">Kebanyakan English</option>
<option value="">Auto-kesan</option>
</select></label>
<label class="full">Kata kunci / contoh gaya cakap <small>(nama orang, istilah, singkatan — bantu AI eja dengan betul)</small>
<textarea name="prompt" rows="3"><?= h($DEFAULT_PROMPT) ?></textarea></label>
<div class="full"><button class="btn primary">Seterusnya → pilih fail rakaman</button></div>
</form>
</div>

<div class="card">
<h2>Senarai mesyuarat</h2>
<?php if (!$list): ?><p class="muted">Belum ada mesyuarat.</p><?php else: ?>
<table class="tbl"><thead><tr><th>Tarikh</th><th>Tajuk</th><th>Tempoh</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($list as $m):
    $tot = count($m['bounds']); $dn = count($m['done']);
    $complete = $tot > 0 && $dn >= $tot; ?>
<tr>
<td><?= h(date('d/m/Y', strtotime($m['date']))) ?></td>
<td><?= h($m['title']) ?></td>
<td><?= $m['duration'] ? fmt_time($m['duration']) : '-' ?></td>
<td><?php if ($complete): ?><span class="tag ok">Transkrip siap</span><?php elseif ($tot): ?><span class="tag warn"><?= $dn ?>/<?= $tot ?> bahagian</span><?php else: ?><span class="tag">Belum diproses</span><?php endif; ?>
<?php if (!empty($m['minit'])): ?> <span class="tag ok">Ada draf minit</span><?php endif; ?></td>
<td class="act">
<?php if ($complete): ?><a class="btn sm" href="lihat.php?id=<?= $m['id'] ?>">Buka</a>
<?php else: ?><a class="btn sm primary" href="proses.php?id=<?= $m['id'] ?>"><?= $tot ? 'Sambung' : 'Proses' ?></a>
<?php if ($dn): ?><a class="btn sm" href="lihat.php?id=<?= $m['id'] ?>">Lihat</a><?php endif; endif; ?>
<button class="btn sm danger" onclick="padam('<?= $m['id'] ?>', this)">Padam</button></td>
</tr>
<?php endforeach; ?></tbody></table>
<?php endif; ?>
</div>
</div>
<script>
async function padam(id, btn){
  if(!confirm('Padam mesyuarat ini beserta transkrip & minit? Tidak boleh dikembalikan.')) return;
  const r = await fetch('api/meeting.php',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({action:'delete',id})});
  if(r.ok) btn.closest('tr').remove(); else alert('Gagal padam');
}
</script>
</body></html>
