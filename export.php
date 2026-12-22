<?php
require_once __DIR__ . '/lib.php';
require_login_page();
$m = load_meeting($_GET['id'] ?? '');
if (!$m) { http_response_code(404); exit('Tidak dijumpai'); }
$what = ($_GET['what'] ?? '') === 'minit' ? 'minit' : 'transkrip';
$type = ($_GET['type'] ?? '') === 'doc' ? 'doc' : 'txt';

if ($what === 'minit') $text = $m['minit'];
else $text = strtoupper($m['title']) . "\nTarikh: " . date('d/m/Y', strtotime($m['date'])) . "\nTRANSKRIP RAKAMAN\n\n" . segments_text($m['segments']);

$base = preg_replace('/[^A-Za-z0-9 _-]+/', '', $m['title']) ?: 'mesyuarat';
$name = ucfirst($what) . ' - ' . $base . ' ' . $m['date'];

if ($type === 'txt') {
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '.txt"');
    echo "\xEF\xBB\xBF" . str_replace("\n", "\r\n", $text);
    exit;
}
// .doc (HTML yang Word boleh buka & simpan semula sebagai .docx)
header('Content-Type: application/msword; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $name . '.doc"');
echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word"><head><meta charset="utf-8">'
   . '<style>body{font-family:Arial;font-size:12pt;line-height:1.5} p{margin:0 0 4pt}</style></head><body>';
foreach (explode("\n", $text) as $line) echo '<p>' . ($line === '' ? '&nbsp;' : h($line)) . '</p>';
echo '</body></html>';
