let M = window.MEETING;
const $ = id => document.getElementById(id);
let dirty = false;
const esc = s => String(s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const fmt = sec => { sec = Math.floor(sec); const h = Math.floor(sec/3600), m = Math.floor(sec%3600/60), s = sec%60;
  return (h ? h + ':' + String(m).padStart(2,'0') : String(m).padStart(2,'0')) + ':' + String(s).padStart(2,'0'); };
const sleep = ms => new Promise(r => setTimeout(r, ms));

async function api(url, body) {
  const r = await fetch(url, { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify(body) });
  const j = await r.json().catch(() => ({ error: 'Respons server tidak sah (' + r.status + ')' }));
  j._status = r.status;
  return j;
}
function setState(t) { $('saveState').textContent = t; }
function markDirty() { if (!dirty) { dirty = true; setState('● Belum disimpan'); } }
window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

// ---------- Tabs ----------
document.querySelectorAll('.tabs button').forEach(b => b.onclick = () => {
  document.querySelectorAll('.tabs button').forEach(x => x.classList.toggle('on', x === b));
  ['t1','t2'].forEach(t => $(t).hidden = t !== b.dataset.tab);
});

// ---------- Transkrip ----------
function renderSegs() {
  const box = $('segs');
  if (!M.segments.length) { box.innerHTML = '<p class="muted">Tiada transkrip lagi.</p>'; return; }
  box.innerHTML = M.segments.map((s, i) =>
    `<div class="seg" data-i="${i}" data-s="${s.s}" data-e="${s.e}" data-c="${s.c}">
      <button class="ts" title="Dengar">${fmt(s.s)}</button>
      <input class="sp" list="spList" placeholder="Penutur" value="${esc(s.sp || '')}">
      <div class="tx" contenteditable="plaintext-only" spellcheck="false">${esc(s.t)}</div>
    </div>`).join('');
  refreshSpeakers();
}
function collectSegs() {
  return [...document.querySelectorAll('.seg')].map(d => ({
    s: +d.dataset.s, e: +d.dataset.e, c: +d.dataset.c,
    sp: d.querySelector('.sp').value.trim(), t: d.querySelector('.tx').innerText.replace(/\s+/g, ' ').trim()
  }));
}
function refreshSpeakers() {
  const set = new Set(['Pengerusi','Setiausaha','Naib Setiausaha','Bendahari','AJK']);
  document.querySelectorAll('.sp').forEach(i => i.value.trim() && set.add(i.value.trim()));
  (M.attendees || '').split('\n').map(x => x.split(/[—–-]/)[0].trim()).filter(Boolean).forEach(x => set.add(x));
  $('spList').innerHTML = [...set].map(x => `<option value="${esc(x)}">`).join('');
}
$('segs').addEventListener('input', markDirty);
$('segs').addEventListener('change', e => { if (e.target.classList.contains('sp')) refreshSpeakers(); });
$('segs').addEventListener('click', e => {
  if (!e.target.classList.contains('ts')) return;
  const p = $('player');
  if (!p.src) { alert('Klik "Buka audio untuk semak" dan pilih fail rakaman yang sama dahulu.'); return; }
  p.currentTime = +e.target.closest('.seg').dataset.s; p.play();
});
// Tab/Enter dalam kotak penutur → isi penutur sama untuk baris seterusnya (Shift+Enter)
$('segs').addEventListener('keydown', e => {
  if (e.target.classList.contains('sp') && e.key === 'Enter') {
    e.preventDefault();
    const next = e.target.closest('.seg').nextElementSibling;
    if (next) { const inp = next.querySelector('.sp'); if (e.shiftKey && !inp.value) { inp.value = e.target.value; markDirty(); } inp.focus(); }
  }
});

async function saveTranscript() {
  setState('Menyimpan…');
  const j = await api('api/meeting.php', { action:'update', id:M.id, segments: collectSegs() });
  if (j.ok) { M = j.meeting; dirty = false; setState('✓ Disimpan ' + new Date().toLocaleTimeString('ms-MY')); }
  else { setState('Gagal simpan'); alert(j.error || 'Gagal simpan'); }
}
$('saveT').onclick = saveTranscript;
document.addEventListener('keydown', e => {
  if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
    e.preventDefault();
    $('t1').hidden ? saveMinit() : saveTranscript();
  }
});
$('copyT').onclick = async () => {
  const txt = collectSegs().map(s => `[${fmt(s.s)}] ${s.sp ? s.sp + ': ' : ''}${s.t}`).join('\n');
  await navigator.clipboard.writeText(txt); $('copyT').textContent = '✓ Disalin'; setTimeout(() => $('copyT').textContent = 'Salin semua', 1500);
};
$('q').addEventListener('input', e => {
  const q = e.target.value.toLowerCase().trim();
  document.querySelectorAll('.seg').forEach(d => d.hidden = q && !(d.querySelector('.tx').innerText + ' ' + d.querySelector('.sp').value).toLowerCase().includes(q));
});

// Audio tempatan (tak dimuat naik ke server)
$('audioFile').addEventListener('change', e => {
  const f = e.target.files[0]; if (!f) return;
  const p = $('player'); p.src = URL.createObjectURL(f); p.hidden = false; $('followWrap').hidden = false;
});
let lastActive = null;
$('player').addEventListener('timeupdate', () => {
  const t = $('player').currentTime;
  let found = null;
  for (const d of document.querySelectorAll('.seg')) { if (+d.dataset.s <= t + 0.2) found = d; else break; }
  if (found !== lastActive) {
    lastActive?.classList.remove('active'); found?.classList.add('active'); lastActive = found;
    if (found && $('follow').checked && !found.contains(document.activeElement)) found.scrollIntoView({ block:'center', behavior:'smooth' });
  }
});

// ---------- Draf minit ----------
const F = ['title','date','time','venue','attendees','agenda'];
F.forEach(k => { $('f_' + k).value = M[k] || ''; $('f_' + k).addEventListener('input', markDirty); });
$('minit').value = M.minit || '';
$('minit').addEventListener('input', markDirty);

async function saveMinit(silent) {
  const body = { action:'update', id:M.id, minit: $('minit').value };
  F.forEach(k => body[k] = $('f_' + k).value);
  // simpan juga suntingan transkrip jika ada (supaya AI guna versi terkini)
  if (dirty && document.querySelector('.seg')) body.segments = collectSegs();
  const j = await api('api/meeting.php', body);
  if (j.ok) { M = j.meeting; dirty = false; $('hTitle').textContent = M.title; refreshSpeakers(); if (!silent) setState('✓ Disimpan ' + new Date().toLocaleTimeString('ms-MY')); return true; }
  alert(j.error || 'Gagal simpan'); return false;
}
$('saveM').onclick = () => saveMinit();
$('copyM').onclick = async () => { await navigator.clipboard.writeText($('minit').value); $('copyM').textContent = '✓ Disalin'; setTimeout(() => $('copyM').textContent = 'Salin', 1500); };
['dlDoc','dlTxt'].forEach(id => $(id).addEventListener('click', async e => { if (dirty) { e.preventDefault(); if (await saveMinit(true)) location.href = $(id).href; } }));

async function callAI(body, label) {
  for (let tries = 0; ; ) {
    $('genStatus').textContent = label;
    const j = await api('api/minit.php', body);
    if (j.ok) return j;
    if (j._status === 429 && j.wait) {
      for (let s = j.wait; s > 0; s--) { $('genStatus').textContent = '⏳ Had percuma Groq dicapai, sambung dalam ' + fmt(s) + '…'; await sleep(1000); }
      continue;
    }
    if (++tries >= 3) throw new Error(j.error || 'Ralat AI');
    $('genStatus').textContent = '⚠️ ' + (j.error || 'Ralat') + ' — cuba semula…'; await sleep(5000 * tries);
  }
}
$('gen').onclick = async () => {
  if ($('minit').value.trim() && !confirm('Draf sedia ada akan diganti. Teruskan?')) return;
  const btn = $('gen'); btn.disabled = true;
  try {
    if (!await saveMinit(true)) return;
    const n = M.bounds.length;
    for (let i = 0; i < n; i++) {
      const note = M.notes && M.notes[i];
      if (note && note.tver === M.tver) continue;           // nota masih terkini
      await callAI({ action:'notes', id:M.id, idx:i }, `Membaca transkrip bahagian ${i+1}/${n}…`);
    }
    const j = await callAI({ action:'final', id:M.id }, 'Menulis draf minit penuh…');
    const g = await api('api/meeting.php', { action:'get', id:M.id }); if (g.ok) M = g.meeting;
    $('minit').value = j.minit; dirty = false;
    $('genStatus').textContent = '✓ Draf siap — sila semak.';
  } catch (e) {
    $('genStatus').textContent = '❌ ' + e.message;
  } finally { btn.disabled = false; }
};

renderSegs();
