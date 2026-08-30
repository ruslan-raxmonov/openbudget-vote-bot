<?php

include 'functions.php';
include 'admin_features.php';
ensure_admin_dirs();

header("Content-Type: application/xls");
header("Content-Disposition: attachment; filename=yechishlar_".date('Y_m_d_H_i_s').".xls");
header("Pragma: no-cache");
header("Expires: 0");

echo '<table border="1">';
echo '<tr><th>Chat ID</th><th>Summa</th><th>Rekvizit</th><th>Status</th><th>So\'rov vaqti</th><th>Qayta ishlash</th><th>Admin</th></tr>';

$files = glob('history/withdrawals/*.json');
$items = [];
foreach ($files as $f) {
	$j = json_decode(@file_get_contents($f), true);
	if (is_array($j)) $items[] = $j;
}
usort($items, function($a, $b) {
	return intval($b['processed_at'] ?? 0) <=> intval($a['processed_at'] ?? 0);
});

foreach ($items as $it) {
	echo '<tr>';
	echo '<td>'.htmlspecialchars($it['chat_id'] ?? '').'</td>';
	echo '<td>'.intval($it['amount'] ?? 0).'</td>';
	echo '<td>'.htmlspecialchars($it['text'] ?? '').'</td>';
	echo '<td>'.htmlspecialchars($it['status'] ?? '').'</td>';
	echo '<td>'.(!empty($it['time']) ? date('Y-m-d H:i:s', $it['time']) : '').'</td>';
	echo '<td>'.(!empty($it['processed_at']) ? date('Y-m-d H:i:s', $it['processed_at']) : '').'</td>';
	echo '<td>'.htmlspecialchars($it['admin'] ?? '').'</td>';
	echo '</tr>';
}
echo '</table>';
exit();
