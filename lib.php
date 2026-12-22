<?php
require_once __DIR__ . '/config.php';
if (session_status() === PHP_SESSION_NONE) session_start();

function is_logged_in() { return APP_PASSWORD === '' || !empty($_SESSION['minit_ok']); }
function require_login_page() { if (!is_logged_in()) { header('Location: login.php'); exit; } }
function require_login_api() {
    if (!is_logged_in()) json_out(['error' => 'Sesi tamat. Sila log masuk semula.'], 401);
    session_write_close(); // elak sesi terkunci semasa proses panjang
}
function json_out($d, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}
function read_json_body() { $b = json_decode(file_get_contents('php://input'), true); return is_array($b) ? $b : []; }
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function valid_id($id) { return is_string($id) && preg_match('/^[a-f0-9]{12}$/', $id); }
function meeting_path($id) { return DATA_DIR . '/m_' . $id . '.json'; }

function load_meeting($id) {
    if (!valid_id($id)) return null;
    $p = meeting_path($id);
    if (!is_file($p)) return null;
    $m = json_decode(file_get_contents($p), true);
    return is_array($m) ? $m : null;
}
function save_meeting($m) {
    if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0755, true);
    $m['updated'] = date('c');
    file_put_contents(meeting_path($m['id']), json_encode($m, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    return $m;
}
function new_meeting($title, $date, $lang, $prompt) {
    return [
        'id' => bin2hex(random_bytes(6)), 'title' => $title, 'date' => $date,
        'time' => '', 'venue' => '', 'attendees' => '', 'agenda' => '',
        'lang' => $lang, 'prompt' => $prompt, 'filename' => '',
        'duration' => 0, 'bounds' => [], 'done' => [], 'segments' => [],
        'tver' => 1, 'notes' => [], 'minit' => '', 'created' => date('c'),
    ];
}
function list_meetings() {
    $out = [];
    foreach (glob(DATA_DIR . '/m_*.json') ?: [] as $f) {
        $m = json_decode(file_get_contents($f), true);
        if (!$m) continue;
        $out[] = $m;
    }
    usort($out, fn($a, $b) => strcmp($b['date'] . $b['created'], $a['date'] . $a['created']));
    return $out;
}
function fmt_time($sec) {
    $sec = (int)floor($sec);
    $hh = intdiv($sec, 3600); $mm = intdiv($sec % 3600, 60); $ss = $sec % 60;
    return $hh > 0 ? sprintf('%d:%02d:%02d', $hh, $mm, $ss) : sprintf('%02d:%02d', $mm, $ss);
}
function segments_text($segs, $withTime = true) {
    $lines = [];
    foreach ($segs as $s) {
        $sp = trim($s['sp'] ?? '');
        $lines[] = ($withTime ? '[' . fmt_time($s['s']) . '] ' : '') . ($sp !== '' ? $sp . ': ' : '') . trim($s['t']);
    }
    return implode("\n", $lines);
}

// ---------- Groq API ----------
function ca_bundle_path() {
    if (ini_get('curl.cainfo')) return null;
    $cands = [
        dirname(PHP_BINARY) . '/curl-ca-bundle.crt',                 // apache/bin (bila PHP jalan dalam Apache)
        dirname(PHP_BINARY, 2) . '/apache/bin/curl-ca-bundle.crt',   // php/ -> apache/bin
        'C:/xampp/apache/bin/curl-ca-bundle.crt',
        __DIR__ . '/cacert.pem',
    ];
    foreach ($cands as $c) if (is_file($c)) return $c;
    return null;
}
function groq_request($endpoint, $post, $multipart = false) {
    if (GROQ_API_KEY === '') return ['error' => 'GROQ_API_KEY belum diisi dalam config.php'];
    if (!function_exists('curl_init')) return ['error' => 'Extension PHP curl tidak aktif. Aktifkan "extension=curl" dalam php.ini.'];
    $headers = ['Authorization: Bearer ' . GROQ_API_KEY];
    if (!$multipart) { $headers[] = 'Content-Type: application/json'; $post = json_encode($post, JSON_UNESCAPED_UNICODE); }
    $resp = [];
    $ch = curl_init('https://api.groq.com/openai/v1/' . $endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post, CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 300, CURLOPT_CONNECTTIMEOUT => 20,
        CURLOPT_HEADERFUNCTION => function ($c, $line) use (&$resp) {
            $p = strpos($line, ':');
            if ($p !== false) $resp[strtolower(trim(substr($line, 0, $p)))] = trim(substr($line, $p + 1));
            return strlen($line);
        },
    ]);
    if ($ca = ca_bundle_path()) curl_setopt($ch, CURLOPT_CAINFO, $ca);
    $body = curl_exec($ch);
    $err = curl_error($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false) return ['error' => 'Gagal sambung ke Groq: ' . $err];
    $data = json_decode($body, true);
    if ($code == 429) {
        $wait = (int)ceil((float)($resp['retry-after'] ?? 30));
        return ['rate_limited' => true, 'wait' => max(5, min($wait, 1800)), 'error' => 'Had percuma Groq dicapai — menunggu.'];
    }
    if ($code >= 400) return ['error' => 'Groq ralat ' . $code . ': ' . ($data['error']['message'] ?? substr($body, 0, 300))];
    return ['data' => $data];
}
function groq_chat($system, $user, $maxTokens = 1500) {
    $r = groq_request('chat/completions', [
        'model' => LLM_MODEL, 'temperature' => 0.2, 'max_tokens' => $maxTokens,
        'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
    ]);
    if (isset($r['data'])) $r['text'] = trim($r['data']['choices'][0]['message']['content'] ?? '');
    return $r;
}
