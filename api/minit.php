<?php
// Jana draf minit: (1) nota bagi setiap bahagian, (2) gabung jadi minit penuh.
require_once __DIR__ . '/../lib.php';
require_login_api();
@set_time_limit(300);

$b = read_json_body();
$m = load_meeting($b['id'] ?? '');
if (!$m) json_out(['error' => 'Mesyuarat tidak dijumpai'], 404);
$act = $b['action'] ?? '';
$total = count($m['bounds']);

if ($act === 'notes') {
    $idx = (int)($b['idx'] ?? -1);
    if ($idx < 0 || $idx >= $total) json_out(['error' => 'Bahagian tidak sah'], 400);
    $segs = array_values(array_filter($m['segments'], fn($s) => $s['c'] === $idx));
    if (!$segs) {
        $note = '(Tiada percakapan dalam bahagian ini)';
    } else {
        $sys = "Anda pembantu setiausaha mesyuarat sebuah koperasi di Malaysia. Anda diberi SEBAHAGIAN transkrip mesyuarat yang dijana mesin "
             . "(campuran Bahasa Melayu dan Inggeris, mungkin ada salah ejaan atau perkataan tersalah dengar). "
             . "Tugas anda: ekstrak isi penting dalam Bahasa Melayu baku, bentuk poin ringkas, dengan format TEPAT berikut:\n"
             . "PERKARA DIBINCANGKAN:\n- ...\nKEPUTUSAN:\n- ...\nTINDAKAN:\n- (perkara) — (siapa) — (tarikh akhir jika disebut)\nANGKA/TARIKH/NAMA PENTING:\n- ...\n\n"
             . "Peraturan: JANGAN reka maklumat yang tiada dalam transkrip. Tulis '- Tiada' jika tiada. "
             . "Kekalkan nama orang, jumlah wang, peratus dan tarikh tepat seperti disebut. Abaikan sembang kosong dan gurauan. "
             . "Jika sesuatu kurang jelas, tambah [SEMAK].";
        $usr = "Mesyuarat: {$m['title']}\nBahagian " . ($idx + 1) . " daripada $total (masa " . fmt_time($m['bounds'][$idx][0]) . "–" . fmt_time($m['bounds'][$idx][1]) . ")\n\nTRANSKRIP:\n" . segments_text($segs);
        $r = groq_chat($sys, $usr, 700);
        if (!empty($r['rate_limited'])) json_out($r, 429);
        if (isset($r['error'])) json_out($r, 502);
        $note = $r['text'];
    }
    $m = load_meeting($m['id']);
    $m['notes'][(string)$idx] = ['tver' => $m['tver'], 'text' => $note];
    save_meeting($m);
    json_out(['ok' => true]);
}

if ($act === 'final') {
    $notes = '';
    for ($i = 0; $i < $total; $i++) $notes .= "=== Bahagian " . ($i + 1) . " (" . fmt_time($m['bounds'][$i][0]) . ") ===\n" . ($m['notes'][(string)$i]['text'] ?? '(tiada)') . "\n\n";
    $sys = "Anda Setiausaha koperasi di Malaysia yang mahir menulis minit mesyuarat rasmi dalam Bahasa Melayu baku. "
         . "Berdasarkan nota mesyuarat (mengikut turutan masa) dan maklumat yang diberi, tulis DRAF MINIT MESYUARAT lengkap.\n"
         . "Format:\nMINIT MESYUARAT [TAJUK HURUF BESAR]\nTarikh : ...\nMasa : ...\nTempat : ...\n\nKEHADIRAN\n(senarai, ikut yang diberi)\n\n"
         . "1.0 PERUTUSAN PENGERUSI\n1.1 ...\n2.0 PENGESAHAN MINIT MESYUARAT LALU\n3.0 PERKARA BERBANGKIT\n4.0 ... (ikut agenda / topik yang dibincangkan)\n"
         . "... HAL-HAL LAIN\n... PENANGGUHAN MESYUARAT\n\nDisediakan oleh:\n\n.........................\n(Setiausaha)\n\nDisahkan oleh:\n\n.........................\n(Pengerusi)\n\n"
         . "Gaya: ayat laporan formal pihak ketiga, cth 'Mesyuarat telah dimaklumkan bahawa...', 'Mesyuarat bersetuju/memutuskan...', 'Tuan Pengerusi mencadangkan...'. "
         . "Bernombor x.1, x.2. Di hujung perkara yang ada tindakan tulis baris: 'Tindakan: (nama/jawatan)'. "
         . "Jika agenda diberi, ikut susunan agenda dan letak perbincangan di bawah agenda yang betul. "
         . "Perkara standard (cth pengesahan minit lalu) yang tiada dalam nota: tulis '[SEMAK — tiada dalam rakaman]'. "
         . "JANGAN reka keputusan, angka atau nama. Kekalkan tanda [SEMAK] dari nota. Teks biasa sahaja, tanpa markdown (tiada ** atau #).";
    $usr = "Tajuk: {$m['title']}\nTarikh: " . date('d/m/Y', strtotime($m['date'])) . "\nMasa: " . ($m['time'] ?: '[SEMAK]') . "\nTempat: " . ($m['venue'] ?: '[SEMAK]')
         . "\n\nKEHADIRAN:\n" . ($m['attendees'] ?: '[tidak diberi — tulis [SEMAK]]')
         . "\n\nAGENDA:\n" . ($m['agenda'] ?: '[tidak diberi — susun ikut topik yang dibincangkan]')
         . "\n\nNOTA MESYUARAT:\n" . $notes;
    $r = groq_chat($sys, $usr, 4000);
    if (!empty($r['rate_limited'])) json_out($r, 429);
    if (isset($r['error'])) json_out($r, 502);
    $text = str_replace(['**', '__'], '', $r['text']);
    $m = load_meeting($m['id']);
    $m['minit'] = $text;
    save_meeting($m);
    json_out(['ok' => true, 'minit' => $text]);
}
json_out(['error' => 'Tindakan tidak sah'], 400);
