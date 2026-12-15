# Redondito · web

Tienda de frutas y verduras a domicilio en Rancagua y Machalí (redondito.cl).

- `index.html`: la web completa (cajas, tienda, ficha de producto, carrito por WhatsApp).
- `pago.php`: crea el cobro en Mercado Pago (Checkout Pro). Los precios se leen de `index.html` en el servidor.
- `fotos/`: fotos de productos (Pexels).

## Mercado Pago
El Access Token va en `mp-config.php`, **fuera del repo**, una carpeta más arriba del sitio
(`/home2/manyobra/mp-config.php`). Formato:

```php
<?php return ['access_token' => 'APP_USR-...'];
```

## Deploy
cPanel → Control de versión de Git → redondito-web → Extraer o desplegar → "Actualizar desde remoto".
