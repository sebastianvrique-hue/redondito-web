<?php
/*
 * Redondito · Recibe cada pedido de la tienda.
 *
 * 1. Revisa el pedido con los precios oficiales (se leen de index.html en el servidor,
 *    así nadie puede cambiar un precio desde el navegador).
 * 2. Guarda el pedido en /pedidos-redondito/ (una carpeta FUERA de la web pública).
 * 3. Si en mp-config.php existe 'email_pedidos' => 'tu@correo.cl', también avisa por correo.
 * 4. Pago al recibir  -> lleva al cliente a gracias.html
 *    Mercado Pago      -> abre el pago y al terminar vuelve a gracias.html
 *
 * mp-config.php (fuera de public_html) contiene el 'access_token' de Mercado Pago.
 */

$config = [];
foreach ([__DIR__ . '/../mp-config.php', __DIR__ . '/mp-config.php'] as $ruta) {
  if (is_file($ruta)) { $c = require $ruta; if (is_array($c)) $config = $c; break; }
}
function salir($msg) {
  http_response_code(400);
  echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
     . '<body style="font-family:sans-serif;padding:2rem;text-align:center;background:#F4EFE3;color:#1B2312">'
     . '<h2>No pudimos recibir tu pedido</h2><p>' . htmlspecialchars($msg) . '</p>'
     . '<p><a href="./" style="color:#2F3E1F;font-weight:bold">Volver a la tienda</a></p></body>';
  exit;
}
function texto($v, $max = 200) { return mb_substr(trim(strip_tags((string)$v)), 0, $max); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['pedido'])) salir('Pedido vacío.');
$pedido = json_decode($_POST['pedido'], true);
if (!is_array($pedido) || empty($pedido['items']) || !is_array($pedido['items'])) salir('Pedido inválido.');

// Precios oficiales: los mismos de index.html
$html = file_get_contents(__DIR__ . '/index.html');
preg_match_all('/\{ id:"([a-z]+)"[^\n}]*?nombre:"([^"]+)"[^\n}]*?precio:(\d+)/u', $html, $m, PREG_SET_ORDER);
$catalogo = [];
foreach ($m as $p) $catalogo[$p[1]] = ['nombre' => $p[2], 'precio' => (int)$p[3]];
preg_match('/delivery:\s*(\d+)/', $html, $d);
$costoDelivery = isset($d[1]) ? (int)$d[1] : 0;
preg_match('/pedidoMinimo:\s*(\d+)/', $html, $pm);
$pedidoMinimo = isset($pm[1]) ? (int)$pm[1] : 0;
preg_match('/envioGratisDesde:\s*(\d+)/', $html, $eg);
$envioGratisDesde = isset($eg[1]) ? (int)$eg[1] : 0;

$items = [];
foreach ($pedido['items'] as $it) {
  $id = isset($it['id']) ? (string)$it['id'] : '';
  $cant = isset($it['cantidad']) ? (int)$it['cantidad'] : 0;
  if (!isset($catalogo[$id]) || $catalogo[$id]['precio'] <= 0 || $cant < 1 || $cant > 50) continue;
  $items[] = ['id' => $id, 'title' => $catalogo[$id]['nombre'], 'quantity' => $cant,
              'unit_price' => $catalogo[$id]['precio'], 'currency_id' => 'CLP'];
}
if (!$items) salir('No hay productos con precio en el pedido.');
$subtotal = 0;
foreach ($items as $it) $subtotal += $it['unit_price'] * $it['quantity'];
if ($pedidoMinimo > 0 && $subtotal < $pedidoMinimo) salir('El pedido no alcanza el mínimo.');

$esDelivery = ($pedido['entrega'] ?? '') === 'delivery';
if ($envioGratisDesde > 0 && $subtotal >= $envioGratisDesde) $costoDelivery = 0;
$delivery = $esDelivery ? $costoDelivery : 0;

$cliente = [
  'nombre'    => texto($pedido['nombre'] ?? '', 80),
  'telefono'  => preg_replace('/[^0-9+ ]/', '', texto($pedido['telefono'] ?? '', 20)),
  'direccion' => texto($pedido['direccion'] ?? '', 160),
  'comuna'    => texto($pedido['comuna'] ?? '', 40),
];
if ($cliente['nombre'] === '' || strlen(preg_replace('/\D/', '', $cliente['telefono'])) < 8) salir('Falta tu nombre o teléfono.');
if ($esDelivery && $cliente['direccion'] === '') salir('Falta la dirección de entrega.');
$pago = ($pedido['pago'] ?? '') === 'entrega' ? 'entrega' : 'mp';

$referencia = 'R' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
$registro = [
  'pedido' => $referencia, 'fecha' => date('Y-m-d H:i:s'), 'pago' => $pago,
  'entrega' => $esDelivery ? 'delivery' : 'retiro', 'cuando' => texto($pedido['cuando'] ?? '', 120),
  'cliente' => $cliente, 'notas' => texto($pedido['notas'] ?? '', 400),
  'items' => array_map(function ($i) { return ['producto' => $i['title'], 'cantidad' => $i['quantity'], 'precio' => $i['unit_price']]; }, $items),
  'subtotal' => $subtotal, 'delivery' => $delivery, 'total' => $subtotal + $delivery,
];

// Guardar (fuera de la carpeta pública)
$carpeta = dirname(__DIR__) . '/pedidos-redondito';
if (!is_dir($carpeta)) @mkdir($carpeta, 0750, true);
@file_put_contents($carpeta . '/pedidos-' . date('Y-m') . '.jsonl', json_encode($registro, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);

// Aviso por correo (opcional)
if (!empty($config['email_pedidos'])) {
  $t = "Pedido $referencia\n" . $registro['fecha'] . "\n\n";
  foreach ($registro['items'] as $i) $t .= "• {$i['cantidad']} x {$i['producto']} — $" . number_format($i['precio'] * $i['cantidad'], 0, ',', '.') . "\n";
  $t .= "\nEntrega: " . ($esDelivery ? "Delivery · {$cliente['direccion']}, {$cliente['comuna']}" : 'Retiro en el condominio');
  $t .= "\nCuándo: {$registro['cuando']}\nCliente: {$cliente['nombre']} · {$cliente['telefono']}";
  if ($registro['notas'] !== '') $t .= "\nNotas: {$registro['notas']}";
  $t .= "\nPago: " . ($pago === 'mp' ? 'Mercado Pago (revisar que esté aprobado)' : 'Al recibir');
  $t .= "\nTotal: $" . number_format($registro['total'], 0, ',', '.');
  @mail($config['email_pedidos'], "=?UTF-8?B?" . base64_encode("🍋 Nuevo pedido $referencia · {$cliente['nombre']}") . "?=", $t,
        "From: Redondito <pedidos@" . preg_replace('/^www\./', '', $_SERVER['HTTP_HOST']) . ">\r\nContent-Type: text/plain; charset=UTF-8");
}

$base = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
$gracias = "$base/gracias.html?n=" . urlencode($referencia) . "&t=" . $registro['total'];

if ($pago === 'entrega') { header("Location: $gracias&p=entrega", true, 303); exit; }

// Mercado Pago
if (empty($config['access_token'])) { header("Location: $gracias&p=mp-error", true, 303); exit; }
if ($delivery > 0) $items[] = ['id' => 'delivery', 'title' => 'Delivery', 'quantity' => 1, 'unit_price' => $delivery, 'currency_id' => 'CLP'];
$preferencia = [
  'items' => $items,
  'external_reference' => $referencia,
  'statement_descriptor' => 'REDONDITO',
  'back_urls' => ['success' => "$gracias&p=mp", 'pending' => "$gracias&p=mp", 'failure' => "$gracias&p=mp"],
  'auto_return' => 'approved',
  'metadata' => ['cliente' => $cliente['nombre'], 'telefono' => $cliente['telefono']],
];
$ch = curl_init('https://api.mercadopago.com/checkout/preferences');
curl_setopt_array($ch, [
  CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
  CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $config['access_token']],
  CURLOPT_POSTFIELDS => json_encode($preferencia),
]);
$resp = json_decode((string)curl_exec($ch), true);
$codigo = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if ($codigo >= 300 || empty($resp['init_point'])) { header("Location: $gracias&p=mp-error", true, 303); exit; }
header('Location: ' . $resp['init_point'], true, 303);
