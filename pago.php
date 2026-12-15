<?php
/*
 * Redondito · Pago con Mercado Pago (Checkout Pro)
 *
 * Cómo activarlo:
 * 1. En Mercado Pago entra a "Tus integraciones" > crea una aplicación > copia tu
 *    "Access Token" de PRODUCCIÓN (empieza con APP_USR-).
 * 2. Copia mp-config.ejemplo.php como mp-config.php y pega ahí tu Access Token.
 *    Ideal: deja mp-config.php FUERA de public_html (una carpeta más arriba).
 * 3. Sube este archivo junto a index.html y en index.html cambia
 *    mercadoPago: ""  por  mercadoPago: "pago.php"
 *
 * Los precios NO se toman del navegador: se leen desde index.html en el servidor,
 * así nadie puede cambiar el precio antes de pagar.
 */

$config = null;
foreach ([__DIR__ . '/../mp-config.php', __DIR__ . '/mp-config.php'] as $ruta) {
  if (is_file($ruta)) { $config = require $ruta; break; }
}
function salir($msg) {
  http_response_code(400);
  echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
     . '<body style="font-family:sans-serif;padding:2rem;text-align:center">'
     . '<h2>No pudimos abrir el pago</h2><p>' . htmlspecialchars($msg) . '</p>'
     . '<p>Tu pedido igual nos llegó por WhatsApp: te enviaremos el link de pago por ahí.</p>'
     . '<p><a href="./">Volver a la tienda</a></p></body>';
  exit;
}
if (!$config || empty($config['access_token'])) salir('Falta configurar Mercado Pago.');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['pedido'])) salir('Pedido vacío.');

$pedido = json_decode($_POST['pedido'], true);
if (!is_array($pedido) || empty($pedido['items']) || !is_array($pedido['items'])) salir('Pedido inválido.');

// Lista de precios oficial: la misma de index.html
$html = file_get_contents(__DIR__ . '/index.html');
preg_match_all('/\{ id:"([a-z]+)"[^\n}]*?nombre:"([^"]+)"[^\n}]*?precio:(\d+)/u', $html, $m, PREG_SET_ORDER);
$catalogo = [];
foreach ($m as $p) $catalogo[$p[1]] = ['nombre' => $p[2], 'precio' => (int)$p[3]];
preg_match('/delivery:\s*(\d+)/', $html, $d);
$costoDelivery = isset($d[1]) ? (int)$d[1] : 0;

$items = [];
foreach ($pedido['items'] as $it) {
  $id = isset($it['id']) ? (string)$it['id'] : '';
  $cant = isset($it['cantidad']) ? (int)$it['cantidad'] : 0;
  if (!isset($catalogo[$id]) || $catalogo[$id]['precio'] <= 0 || $cant < 1 || $cant > 50) continue;
  $items[] = ['id' => $id, 'title' => $catalogo[$id]['nombre'], 'quantity' => $cant,
              'unit_price' => $catalogo[$id]['precio'], 'currency_id' => 'CLP'];
}
if (!$items) salir('No hay productos con precio en el pedido.');
if (($pedido['entrega'] ?? '') === 'delivery' && $costoDelivery > 0) {
  $items[] = ['id' => 'delivery', 'title' => 'Delivery', 'quantity' => 1,
              'unit_price' => $costoDelivery, 'currency_id' => 'CLP'];
}

$base = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
$referencia = 'RED-' . date('ymd-His') . '-' . substr(bin2hex(random_bytes(3)), 0, 4);
$preferencia = [
  'items' => $items,
  'external_reference' => $referencia,
  'statement_descriptor' => 'REDONDITO',
  'back_urls' => ['success' => "$base/?pago=ok", 'pending' => "$base/?pago=pendiente", 'failure' => "$base/?pago=error"],
  'auto_return' => 'approved',
  'metadata' => ['cliente' => mb_substr((string)($pedido['nombre'] ?? ''), 0, 60)],
];

$ch = curl_init('https://api.mercadopago.com/checkout/preferences');
curl_setopt_array($ch, [
  CURLOPT_POST => true,
  CURLOPT_RETURNTRANSFER => true,
  CURLOPT_TIMEOUT => 20,
  CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $config['access_token']],
  CURLOPT_POSTFIELDS => json_encode($preferencia),
]);
$resp = json_decode((string)curl_exec($ch), true);
$codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($codigo >= 300 || empty($resp['init_point'])) salir('Mercado Pago no respondió. Intenta de nuevo en un rato.');
header('Location: ' . $resp['init_point'], true, 303);
