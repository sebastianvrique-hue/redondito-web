<?php
/* Redondito · Consulta el estado de pago de un pedido (para la página de gracias). */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$n = isset($_GET['n']) ? (string)$_GET['n'] : '';
if (!preg_match('/^R\d{6}-[A-F0-9]{4}$/', $n)) { echo '{"estado":"desconocido"}'; exit; }
$config = [];
foreach ([__DIR__ . '/../mp-config.php', __DIR__ . '/mp-config.php'] as $ruta) {
  if (is_file($ruta)) { $c = require $ruta; if (is_array($c)) $config = $c; break; }
}
$archivo = dirname(__DIR__) . '/pedidos-redondito/mp-orders.jsonl';
$id = '';
if (is_file($archivo)) foreach (file($archivo, FILE_IGNORE_NEW_LINES) as $l) { $o = json_decode($l, true); if (($o['pedido'] ?? '') === $n) $id = (string)$o['order_id']; }
if ($id === '' || empty($config['access_token']) || !preg_match('/^[A-Za-z0-9_-]{5,64}$/', $id)) { echo '{"estado":"desconocido"}'; exit; }
$ch = curl_init('https://api.mercadopago.com/v1/orders/' . $id);
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $config['access_token']]]);
$r = json_decode((string)curl_exec($ch), true);
curl_close($ch);
$s = is_array($r) ? (string)($r['status'] ?? '') : '';
$mapa = ['processed' => 'aprobado', 'processing' => 'pendiente', 'action_required' => 'pendiente',
         'created' => 'sin_pagar', 'failed' => 'rechazado', 'canceled' => 'rechazado', 'expired' => 'rechazado',
         'refunded' => 'devuelto', 'charged_back' => 'devuelto'];
echo json_encode(['estado' => $mapa[$s] ?? 'desconocido', 'detalle' => is_array($r) ? ($r['status_detail'] ?? '') : '']);
