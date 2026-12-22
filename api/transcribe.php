<?php
// Terima satu bahagian audio (WAV 16kHz mono) dari browser, hantar ke Groq Whisper, simpan segmen.
require_once __DIR__ . '/../lib.php';
require_login_api();
@set_time_limit(360);

$id = $_POST['id'] ?? '';
$idx = (int)($_POST['idx'] ?? -1);
$m = load_meeting($id);
if (!$m) json_out(['error' => 'Mesyuarat tidak dijumpai'], 404);
if (!isset($m['bounds'][$idx])) json_out(['error' => 'Bahagian tidak sah'], 400);

$f = $_FILES['audio'] ?? null;
if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
    $e = $f['error'] ?? -1;
    $msg = in_array($e, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE])
        ? 'Saiz bahagian audio melebihi had PHP. Naikkan upload_max_filesize & post_max_size (cth 50M) dalam php.ini.'
        : 'Upload audio gagal (kod ' . $e . ').';
    json_out(['error' => $msg], 400);
}

$offset = (float)$m['bounds'][$idx][0];

// Prompt = kata kunci pengguna + hujung teks bahagian sebelum (untuk kesinambungan)
$prev = '';
foreach ($m['segments'] as $s) if ($s['c'] === $idx - 1) $prev .= ' ' . $s['t'];
$prev = trim($prev);
if (mb_strlen($prev) > 300) $prev = mb_substr($prev, -300);
$prompt = trim(($m['prompt'] ?? '') . ' ' . $prev);
if (mb_strlen($prompt) > 850) $prompt = mb_substr($prompt, -850);

$post = [
    'file' => new CURLFile($f['tmp_name'], 'audio/wav', 'bahagian' . $idx . '.wav'),
    'model' => WHISPER_MODEL,
    'response_format' => 'verbose_json',
    'temperature' => '0',
];
if (!empty($m['lang'])) $post['language'] = $m['lang'];
if ($prompt !== '') $post['prompt'] = $prompt;

$r = groq_request('audio/transcriptions', $post, true);
if (!empty($r['rate_limited'])) json_out($r, 429);
if (isset($r['error'])) json_out($r, 502);

// Tapis "halusinasi" biasa Whisper (bila senyap / muzik)
$bad = ['terima kasih kerana menonton', 'terima kasih kerana menyaksikan', 'thank you for watching', 'thanks for watching',
        'jangan lupa subscribe', 'sila langgan', 'like and subscribe', 'sarikata oleh', 'subtitles by', 'amara.org', 'ditranskripsi oleh'];
$segs = [];
$lastT = ''; $repeat = 0;
foreach ($r['data']['segments'] ?? [] as $s) {
    $t = trim($s['text'] ?? '');
    if ($t === '') continue;
    if (($s['no_speech_prob'] ?? 0) > 0.6 && ($s['avg_logprob'] ?? 0) < -0.8) continue;
    if (($s['compression_ratio'] ?? 0) > 2.6) continue;
    $low = mb_strtolower($t);
    foreach ($bad as $b) if (str_contains($low, $b)) continue 2;
    if ($low === $lastT) { if (++$repeat >= 2) continue; } else { $repeat = 0; $lastT = $low; }
    $segs[] = ['s' => round($offset + $s['start'], 2), 'e' => round($offset + $s['end'], 2), 'c' => $idx, 't' => $t, 'sp' => ''];
}

// Simpan (baca semula fail supaya tak tertindih)
$m = load_meeting($id);
$m['segments'] = array_values(array_filter($m['segments'], fn($s) => $s['c'] !== $idx));
$m['segments'] = array_merge($m['segments'], $segs);
usort($m['segments'], fn($a, $b) => $a['s'] <=> $b['s']);
if (!in_array($idx, $m['done'], true)) $m['done'][] = $idx;
sort($m['done']);
$m['tver'] = ($m['tver'] ?? 1) + 1;
save_meeting($m);

json_out(['ok' => true, 'count' => count($segs), 'done' => $m['done'],
          'preview' => mb_substr(implode(' ', array_column($segs, 't')), 0, 220)]);
