// ===== Pemprosesan audio dalam browser: decode → mono 16kHz → potong di tempat senyap → hantar ke server =====
const SR = 16000;          // Whisper guna 16kHz
const CHUNK_SEC = 360;     // ±6 minit setiap bahagian (WAV ±11.5MB)
const SEARCH_SEC = 25;     // cari tempat paling senyap dalam 25s sebelum titik potong
const M = window.MEETING;
const $ = id => document.getElementById(id);
let file = null, running = false;

$('file').addEventListener('change', e => pick(e.target.files[0]));
const drop = $('drop');
['dragover','dragenter'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.add('over'); }));
['dragleave','drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.classList.remove('over'); }));
drop.addEventListener('drop', e => pick(e.dataTransfer.files[0]));

function pick(f) {
  if (!f) return;
  file = f;
  $('dropText').innerHTML = '✅ <b>' + esc(f.name) + '</b><br><small>' + (f.size / 1048576).toFixed(1) + ' MB</small>';
  $('start').disabled = false;
}
$('start').addEventListener('click', run);
window.addEventListener('beforeunload', e => { if (running) { e.preventDefault(); e.returnValue = ''; } });

function esc(s) { return String(s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c])); }
function fmt(sec) { sec = Math.floor(sec); const h = Math.floor(sec/3600), m = Math.floor(sec%3600/60), s = sec%60;
  return (h ? h + ':' + String(m).padStart(2,'0') : String(m).padStart(2,'0')) + ':' + String(s).padStart(2,'0'); }
function status(t) { $('status').textContent = t; }
function log(t, cls) { const li = document.createElement('li'); li.innerHTML = t; if (cls) li.className = cls; $('log').appendChild(li); li.scrollIntoView({block:'nearest'}); return li; }
const sleep = ms => new Promise(r => setTimeout(r, ms));

// ---------- Bacaan audio ----------
const VIDEO_EXT = /\.(mp4|m4v|mov|mkv|avi|wmv|flv|3gp|3g2|ts|mts|m2ts|mpg|mpeg|vob)$/i;
const BIG_FILE = 150 * 1048576; // fail > 150MB terus guna ffmpeg (jimat memori)

async function decodeMono16k(f) {
  const isVideo = VIDEO_EXT.test(f.name) || (f.type || '').startsWith('video/');
  if (isVideo || f.size > BIG_FILE) {
    log('🎬 ' + (isVideo ? 'Fail video' : 'Fail besar') + ' dikesan — ekstrak trek audio sahaja guna ffmpeg…');
    return await viaFFmpeg(f);
  }
  try { return await decodeBuffer(await f.arrayBuffer()); }
  catch (e) {
    console.warn('decode biasa gagal, guna ffmpeg', e);
    log('Format tidak disokong terus oleh browser — cuba guna ffmpeg…');
    return await viaFFmpeg(f);
  }
}
async function decodeBuffer(buf) {
  // Cara 1: AudioContext 16kHz — browser resample terus semasa decode (jimat memori)
  try {
    const ctx = new AudioContext({ sampleRate: SR });
    const ab = await ctx.decodeAudioData(buf.slice(0));
    ctx.close();
    return toMono(ab);
  } catch (e) { console.warn('decode 16k gagal, cuba cara 2', e); }
  // Cara 2: decode biasa, kemudian resample guna OfflineAudioContext
  const ctx = new AudioContext();
  const ab = await ctx.decodeAudioData(buf);
  ctx.close();
  const off = new OfflineAudioContext(1, Math.ceil(ab.duration * SR), SR);
  const src = off.createBufferSource(); src.buffer = ab; src.connect(off.destination); src.start();
  return (await off.startRendering()).getChannelData(0);
}

// ---------- ffmpeg (WebAssembly, dalam browser) ----------
let ff = null;
async function getFFmpeg() {
  if (ff) return ff;
  status('Memuatkan enjin ffmpeg (±31MB, kali pertama sahaja)…');
  const base = new URL('assets/ffmpeg/', location.href).href;
  const { FFmpeg } = await import(base + 'index.js');
  ff = new FFmpeg();
  await ff.load({ coreURL: base + 'core/ffmpeg-core.js', wasmURL: base + 'core/ffmpeg-core.wasm' });
  return ff;
}
async function viaFFmpeg(f) {
  const ffm = await getFFmpeg();
  const dir = '/in' + Date.now();
  await ffm.createDir(dir);
  await ffm.mount('WORKERFS', { files: [f] }, dir);  // baca terus dari cakera, tak salin seluruh video ke memori
  const input = dir + '/' + f.name;
  let lastTime = '';
  const onLog = ({ message }) => { const m = /time=(\d+:\d+:\d+)/.exec(message); if (m && m[1] !== lastTime) { lastTime = m[1]; status('ffmpeg: memproses audio… ' + lastTime); } };
  ffm.on('log', onLog);
  try {
    // Cubaan 1: salin trek audio AAC/MP3 tanpa tukar (sangat laju), kemudian browser decode
    status('ffmpeg: mengekstrak trek audio…');
    let rc = await ffm.exec(['-hide_banner', '-i', input, '-map', '0:a:0', '-vn', '-sn', '-dn', '-c:a', 'copy', '-f', 'mp4', '/a.m4a']);
    if (rc === 0) {
      const data = await ffm.readFile('/a.m4a'); await ffm.deleteFile('/a.m4a').catch(() => {});
      try { const out = await decodeBuffer(data.buffer.slice(data.byteOffset, data.byteOffset + data.byteLength)); log('✅ Trek audio diekstrak (' + (data.byteLength / 1048576).toFixed(1) + ' MB)'); return out; }
      catch (e) { console.warn('decode m4a gagal, tukar ke PCM', e); }
    }
    // Cubaan 2: tukar terus ke PCM mono 16kHz (untuk kodek lain: PCM, AMR, WMA, Opus dll)
    status('ffmpeg: menukar audio ke format Whisper… (boleh ambil beberapa minit)');
    rc = await ffm.exec(['-hide_banner', '-i', input, '-map', '0:a:0', '-vn', '-ac', '1', '-ar', String(SR), '-f', 's16le', '-c:a', 'pcm_s16le', '/a.pcm']);
    if (rc !== 0) throw new Error('Tiada trek audio dalam fail ini, atau format tidak dikenali.');
    const pcm = await ffm.readFile('/a.pcm'); await ffm.deleteFile('/a.pcm').catch(() => {});
    const i16 = new Int16Array(pcm.buffer, pcm.byteOffset, pcm.byteLength >> 1);
    const out = new Float32Array(i16.length);
    for (let i = 0; i < i16.length; i++) out[i] = i16[i] / 32768;
    log('✅ Audio ditukar (' + fmt(out.length / SR) + ')');
    return out;
  } finally {
    ffm.off('log', onLog);
    await ffm.unmount(dir).catch(() => {}); await ffm.deleteDir(dir).catch(() => {});
  }
}
function toMono(ab) {
  if (ab.numberOfChannels === 1) return ab.getChannelData(0);
  const n = ab.length, out = new Float32Array(n), k = 1 / ab.numberOfChannels;
  for (let c = 0; c < ab.numberOfChannels; c++) { const d = ab.getChannelData(c); for (let i = 0; i < n; i++) out[i] += d[i] * k; }
  return out;
}
function findQuiet(data, a, b) {
  const win = Math.round(0.3 * SR), step = Math.round(0.05 * SR);
  let best = b, bestE = Infinity;
  for (let i = Math.round(a * SR); i + win <= Math.round(b * SR); i += step) {
    let e = 0; for (let j = i; j < i + win; j += 4) e += data[j] * data[j];
    if (e < bestE) { bestE = e; best = (i + win / 2) / SR; }
  }
  return Math.round(best * 100) / 100;
}
function plan(data) {
  const total = data.length / SR, bounds = [];
  let start = 0;
  while (total - start > CHUNK_SEC + 60) {
    const cut = findQuiet(data, start + CHUNK_SEC - SEARCH_SEC, start + CHUNK_SEC);
    bounds.push([start, cut]); start = cut;
  }
  bounds.push([start, Math.round(total * 100) / 100]);
  return bounds;
}
function wavBlob(data, s, e) {
  const a = Math.round(s * SR), b = Math.min(data.length, Math.round(e * SR)), n = b - a;
  let peak = 0; for (let i = a; i < b; i += 2) { const v = Math.abs(data[i]); if (v > peak) peak = v; }
  const gain = peak > 0 ? Math.min(8, 0.9 / peak) : 1;   // naikkan suara yang perlahan
  const buf = new ArrayBuffer(44 + n * 2), v = new DataView(buf);
  const w = (o, str) => { for (let i = 0; i < str.length; i++) v.setUint8(o + i, str.charCodeAt(i)); };
  w(0,'RIFF'); v.setUint32(4, 36 + n*2, true); w(8,'WAVE'); w(12,'fmt ');
  v.setUint32(16,16,true); v.setUint16(20,1,true); v.setUint16(22,1,true); v.setUint32(24,SR,true);
  v.setUint32(28,SR*2,true); v.setUint16(32,2,true); v.setUint16(34,16,true); w(36,'data'); v.setUint32(40,n*2,true);
  for (let i = 0, o = 44; i < n; i++, o += 2) {
    const x = Math.max(-1, Math.min(1, data[a + i] * gain));
    v.setInt16(o, x < 0 ? x * 0x8000 : x * 0x7FFF, true);
  }
  return new Blob([buf], { type: 'audio/wav' });
}
async function api(body) {
  const r = await fetch('api/meeting.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify(body) });
  const j = await r.json().catch(() => ({ error: 'Respons server tidak sah (' + r.status + ')' }));
  if (!r.ok || j.error) throw new Error(j.error || ('HTTP ' + r.status));
  return j;
}
async function countdown(sec, prefix) {
  for (let s = sec; s > 0; s--) { status(prefix + ' Sambung semula dalam ' + fmt(s) + '…'); await sleep(1000); }
}

async function run() {
  if (!file || running) return;
  running = true; $('start').disabled = true; $('file').disabled = true; $('prog').hidden = false;
  let lock = null; try { lock = await navigator.wakeLock?.request('screen'); } catch (e) {}
  try {
    status('Membaca & menyahkod audio… (fail besar boleh ambil masa 1–2 minit)');
    const t0 = performance.now();
    let data;
    try { data = await decodeMono16k(file); }
    catch (e) { console.error(e); throw new Error('Tak dapat baca fail ini (' + (e.message || e) + '). Guna Chrome/Edge, atau tukar ke MP3 dahulu.'); }
    const duration = data.length / SR;
    log('Audio dibaca: <b>' + fmt(duration) + '</b> (' + ((performance.now() - t0) / 1000).toFixed(0) + 's)');

    const res = await api({ action:'set_plan', id:M.id, duration, bounds: plan(data), filename: file.name });
    const bounds = res.meeting.bounds, done = new Set(res.meeting.done);
    log('Dibahagi kepada <b>' + bounds.length + '</b> bahagian' + (done.size ? ' — ' + done.size + ' sudah siap sebelum ini' : ''));
    const setBar = () => $('barFill').style.width = (100 * done.size / bounds.length) + '%';
    setBar();

    for (let i = 0; i < bounds.length; i++) {
      if (done.has(i)) continue;
      const [s, e] = bounds[i];
      const li = log('Bahagian ' + (i+1) + '/' + bounds.length + ' (' + fmt(s) + '–' + fmt(e) + ') … <i>sedang diproses</i>');
      const blob = wavBlob(data, s, e);
      let tries = 0;
      while (true) {
        status('Menghantar bahagian ' + (i+1) + ' daripada ' + bounds.length + '…');
        const fd = new FormData(); fd.append('id', M.id); fd.append('idx', i); fd.append('audio', blob, 'b' + i + '.wav');
        let j, r;
        try { r = await fetch('api/transcribe.php', { method:'POST', body: fd }); j = await r.json(); }
        catch (err) { j = { error: 'Sambungan terputus / respons tidak sah' }; }
        if (r && r.status === 429 && j.wait) { await countdown(j.wait, '⏳ Had percuma Groq dicapai.'); continue; }
        if (j && j.ok) {
          done.add(i); setBar();
          li.innerHTML = '✅ Bahagian ' + (i+1) + ' (' + fmt(s) + '–' + fmt(e) + ') — ' + j.count + ' ayat<br><small>' + esc(j.preview || '(senyap)') + '…</small>';
          li.className = 'ok';
          break;
        }
        if (++tries >= 3) { li.className = 'err'; li.innerHTML = '❌ Bahagian ' + (i+1) + ': ' + esc(j.error || 'ralat'); throw new Error(j.error || 'Gagal'); }
        await countdown(10 * tries, '⚠️ ' + (j.error || 'Ralat') + '.');
      }
    }
    data = null;
    running = false;
    status('🎉 Siap! Membuka transkrip…');
    setTimeout(() => location.href = 'lihat.php?id=' + M.id, 1200);
  } catch (e) {
    running = false;
    status('Terhenti: ' + e.message + ' — tekan "Mula transkrip" untuk cuba semula (bahagian yang siap tak diulang).');
    $('start').disabled = false; $('file').disabled = false;
  } finally { try { lock && lock.release(); } catch (e) {} }
}
