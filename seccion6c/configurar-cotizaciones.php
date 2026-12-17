<?php

use Drupal\menu_link_content\Entity\MenuLinkContent;
use Drupal\system\Entity\Menu;

if (!\Drupal::moduleHandler()->moduleExists('jomatex_cotizaciones') || !\Drupal::database()->schema()->tableExists('jomatex_quote')) {
  throw new \RuntimeException('Primero instala jomatex_cotizaciones y comprueba su tabla.');
}
$token = (string) \Drupal::state()->get('jomatex.cotizaciones.token', '');
if ($token === '') {
  $token = bin2hex(random_bytes(32));
  \Drupal::state()->set('jomatex.cotizaciones.token', $token);
}
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
  throw new \RuntimeException('La clave existente tiene un formato inesperado. Se conserva sin reemplazarla.');
}
if (Menu::load('jomatex-main') !== NULL) {
  $links = \Drupal::entityTypeManager()->getStorage('menu_link_content')->loadByProperties(['menu_name' => 'jomatex-main', 'link.uri' => 'internal:/cotizar']);
  if (!$links) {
    MenuLinkContent::create(['title' => 'Cotizar', 'menu_name' => 'jomatex-main', 'link' => ['uri' => 'internal:/cotizar'], 'weight' => 5, 'enabled' => TRUE])->save();
  }
}
echo "Modulo y tabla de solicitudes preparados.\n";
echo "Formulario: http://localhost:8080/cotizar\n";
echo "Administracion: http://localhost:8080/admin/commerce/cotizaciones\n";
echo "Ahora configura la credencial Header Auth y publica el flujo de cotizaciones.\n";
