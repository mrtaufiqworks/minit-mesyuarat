<?php
require_once __DIR__ . '/../lib.php';
require_login_api();

$b = read_json_body();
$act = $b['action'] ?? ($_GET['action'] ?? '');
$id = $b['id'] ?? ($_GET['id'] ?? '');

if ($act === 'delete') {
    if (valid_id($id) && is_file(meeting_path($id))) unlink(meeting_path($id));
    json_out(['ok' => true]);
}
$m = load_meeting($id);
if (!$m) json_out(['error' => 'Mesyuarat tidak dijumpai'], 404);

switch ($act) {
    case 'get':
        json_out(['ok' => true, 'meeting' => $m]);

    case 'set_plan': // dipanggil selepas browser decode audio
        $dur = (float)($b['duration'] ?? 0);
        $bounds = $b['bounds'] ?? [];
        if ($dur <= 0 || !is_array($bounds) || !$bounds) json_out(['error' => 'Data audio tidak sah'], 400);
        if ($m['done']) {
            if (abs($m['duration'] - $dur) > 2) json_out(['error' => 'Fail ini berbeza daripada fail yang diproses sebelum ini (' . fmt_time($m['duration']) . '). Pilih fail rakaman yang sama.'], 409);
            json_out(['ok' => true, 'meeting' => $m]); // kekalkan pembahagian asal
        }
        $clean = [];
        foreach ($bounds as $bd) $clean[] = [round((float)$bd[0], 2), round((float)$bd[1], 2)];
        $m['duration'] = round($dur, 2);
        $m['bounds'] = $clean;
        $m['filename'] = mb_substr((string)($b['filename'] ?? ''), 0, 200);
        json_out(['ok' => true, 'meeting' => save_meeting($m)]);

    case 'update':
        foreach (['title', 'date', 'time', 'venue', 'attendees', 'agenda', 'minit'] as $k)
            if (isset($b[$k]) && is_string($b[$k])) $m[$k] = $b[$k];
        if (isset($b['segments']) && is_array($b['segments'])) {
            $segs = [];
            foreach ($b['segments'] as $s) {
                $t = trim((string)($s['t'] ?? ''));
                if ($t === '') continue;
                $segs[] = ['s' => (float)$s['s'], 'e' => (float)$s['e'], 'c' => (int)$s['c'], 't' => $t, 'sp' => trim((string)($s['sp'] ?? ''))];
            }
            usort($segs, fn($a, $b) => $a['s'] <=> $b['s']);
            $m['segments'] = $segs;
            $m['tver'] = ($m['tver'] ?? 1) + 1; // transkrip berubah → nota AI perlu dijana semula
        }
        json_out(['ok' => true, 'meeting' => save_meeting($m)]);
}
json_out(['error' => 'Tindakan tidak sah'], 400);
