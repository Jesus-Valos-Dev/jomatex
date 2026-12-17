<?php
use Drupal\jomatex_comercial\ShopData;

function jm_require(bool $ok, string $message): void {
  if (!$ok) throw new \RuntimeException($message);
}
$manager = \Drupal::entityTypeManager();
jm_require(\Drupal::moduleHandler()->moduleExists('jomatex_comercial') && (bool) \Drupal::state()->get('jomatex.comercial.ready'), 'Falta habilitar o preparar la seccion 6D.');
$baseline = \Drupal::state()->get('jomatex.comercial.baseline', []);
$cards = ShopData::cards();
jm_require(count($cards) === 12, 'Revisar los 12 productos publicos.');
$variants = 0;
foreach (\Drupal::state()->get('jomatex.catalogo.products', []) as $id) {
  $product = $manager->getStorage('commerce_product')->load($id);
  jm_require($product !== NULL && count(ShopData::images($product)) >= 3, 'Una ficha no tiene las tres imagenes.');
  jm_require(!preg_match('/prototipo|acad[eé]mic|demostraci[oó]n|de prueba/iu', $product->label() . ' ' . $product->get('body')->value), 'Una ficha conserva textos antiguos.');
  foreach ($product->getVariations() as $variant) {
    $variants++;
    $price = $variant->getPrice();
    jm_require(isset($baseline['prices'][$variant->id()]) && $baseline['prices'][$variant->id()] === [$price->getNumber(), $price->getCurrencyCode()], 'Cambio inesperado del precio de una variante.');
  }
}
jm_require($variants === 24, 'Revisar las 24 variantes.');
$type = $manager->getStorage('commerce_order_type')->load('default');
jm_require($type && $type->get('workflow') === 'jomatex_pedidos', 'El workflow comercial no esta seleccionado.');
$workflow = \Drupal::service('plugin.manager.workflow')->createInstance('jomatex_pedidos');
$transition = $workflow->getTransitions()['place'] ?? NULL;
jm_require($transition && $transition->getToState()->getId() === 'received', 'Un pedido nuevo no llegaria al estado Recibido.');
$cart_route = \Drupal::service('router.route_provider')->getRouteByName('commerce_cart.page');
jm_require($cart_route->getDefault('_form') === '\Drupal\jomatex_comercial\Form\CartForm', 'La ruta /cart no usa el formulario nuevo.');
// Carga/compila plantillas con Twig real dentro de Drupal.
$theme_path = \Drupal::root() . '/' . \Drupal::service('extension.list.theme')->getPath('jomatex');
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($theme_path . '/templates')) as $file) {
  if ($file->isFile() && str_ends_with($file->getFilename(), '.twig')) \Drupal::service('twig')->createTemplate(file_get_contents($file->getPathname()));
}
echo "Datos y plantillas: 12 productos, 24 variantes, galerias y precios conservados.\n";
echo "Carrito Form API y workflow de pedidos: configurados.\n";
$client = \Drupal::httpClient();
foreach (['/', '/catalogo', '/empresa', '/colecciones', '/contacto', '/cotizar', '/cart', '/jomatex/api/mi-carrito', '/product/' . array_values(\Drupal::state()->get('jomatex.catalogo.products'))[0]] as $path) {
  $response = $client->get('http://drupal' . $path, ['headers' => ['Host' => 'localhost'], 'http_errors' => FALSE, 'timeout' => 20, 'allow_redirects' => FALSE]);
  jm_require($response->getStatusCode() === 200, 'No responde con HTTP 200: ' . $path);
  $body = (string) $response->getBody();
  if ($path === '/jomatex/api/mi-carrito') {
    $data = json_decode($body, TRUE);
    jm_require(($data['count'] ?? -1) === 0 && ($data['carts'] ?? NULL) === [], 'Una sesion nueva recibio un carrito ajeno.');
    jm_require(str_contains($response->getHeaderLine('Cache-Control'), 'no-store'), 'El minicarrito debe evitar caches compartidas.');
  }
  else {
    // Excluye JS/CSS: se comprueba el texto HTML y sus atributos, no nombres internos.
    $visible = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/isu', '', $body);
    jm_require(!preg_match('/prototipo|acad[eé]mic|demostraci[oó]n|compra de prueba/iu', $visible), 'Quedan textos antiguos en ' . $path);
  }
}
echo "HTTP publico: inicio, catalogo, paginas, formulario, producto y carrito disponibles.\n";
echo "Minicarrito: sesion anonima nueva vacia y respuesta no-store.\n";
echo "Esta verificacion no crea pedidos, pagos ni cotizaciones.\n";
echo "Falta la validacion interactiva: movil, color, cantidades, quitar y compra invitada.\n";
