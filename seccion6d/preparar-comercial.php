<?php
use Drupal\commerce_order\Entity\OrderType;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\field\Entity\FieldConfig;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;

$manager = \Drupal::entityTypeManager();
$state = \Drupal::state();
$source = json_decode(file_get_contents(__DIR__ . '/catalogo-comercial.json'), TRUE, 512, JSON_THROW_ON_ERROR);
$map = $state->get('jomatex.catalogo.products', []);
$storage = $manager->getStorage('commerce_product');
$products = []; $variant_count = 0;
if (!\Drupal::moduleHandler()->moduleExists('jomatex_comercial')) throw new \RuntimeException('Habilita jomatex_comercial antes de continuar.');
if (count($source['products']) !== 12) throw new \RuntimeException('Se esperaban 12 fichas.');
$image_storage = FieldStorageConfig::loadByName('commerce_product', 'field_jm_imagen');
if (!$image_storage || $image_storage->getType() !== 'image') throw new \RuntimeException('Revisar el campo de imagen antes de continuar.');
$order_type = OrderType::load('default');
if (!$order_type) throw new \RuntimeException('No existe el tipo de pedido default.');
$workflow = \Drupal::service('plugin.manager.workflow')->createInstance('jomatex_pedidos');
$states = $workflow->getStates();
// Antes de cambiar el workflow, todos los estados existentes deben ser validos.
$orders = $manager->getStorage('commerce_order')->loadByProperties(['type' => 'default']);
foreach ($orders as $order) {
  if (!isset($states[$order->getState()->getId()])) throw new \RuntimeException('Un pedido usa un estado no previsto. No se cambio su workflow.');
}
foreach ($source['products'] as $row) {
  $product = !empty($map[$row['key']]) ? $storage->load($map[$row['key']]) : NULL;
  if (!$product || !$product->hasField('field_jm_imagen') || !$product->hasField('body')) throw new \RuntimeException('Falta una ficha o campo del catalogo; no se modificaron datos.');
  foreach ($row['images'] as $image) {
    $file = __DIR__ . '/images/' . basename($image['file']);
    if (!is_file($file) || getimagesize($file) === FALSE) throw new \RuntimeException('Falta una imagen valida: ' . basename($file));
  }
  $products[$row['key']] = $product;
  $variant_count += count($product->getVariations());
}
if ($variant_count !== 24) throw new \RuntimeException('Se esperaban 24 variantes en las 12 fichas.');
echo "Prevalidacion correcta: 12 productos, 24 variantes y estados compatibles.\n";
$order_fingerprint = static function () use ($manager): string {
  $result = [];
  $manager->getStorage('commerce_order')->resetCache();
  foreach ($manager->getStorage('commerce_order')->loadByProperties(['type' => 'default']) as $order) {
    $entry = ['state' => $order->getState()->getId(), 'number' => $order->getOrderNumber(), 'total' => $order->getTotalPrice() ? [$order->getTotalPrice()->getNumber(), $order->getTotalPrice()->getCurrencyCode()] : NULL, 'items' => []];
    foreach ($order->getItems() as $item) $entry['items'][$item->id()] = [$item->getQuantity(), $item->getUnitPrice()->getNumber(), $item->getUnitPrice()->getCurrencyCode()];
    $result[$order->id()] = $entry;
  }
  return hash('sha256', serialize($result));
};
$before_orders = $order_fingerprint();
$payment_fingerprint = static function () use ($manager): string {
  $manager->getStorage('commerce_payment')->resetCache(); $result = [];
  foreach ($manager->getStorage('commerce_payment')->loadMultiple() as $payment) $result[$payment->id()] = $payment->toArray();
  return hash('sha256', serialize($result));
};
$before_payments = $payment_fingerprint();
$before_quotes = (int) \Drupal::database()->select('jomatex_quote')->countQuery()->execute()->fetchField();

// Permite comprobar que cantidades, precios, pagos y pedidos no se reescriben.
if (!$state->get('jomatex.comercial.baseline')) {
  $baseline = ['orders' => [], 'quotes' => (int) \Drupal::database()->select('jomatex_quote')->countQuery()->execute()->fetchField()];
  foreach ($orders as $order) {
    $baseline['orders'][$order->id()] = ['state' => $order->getState()->getId(), 'total' => $order->getTotalPrice() ? [$order->getTotalPrice()->getNumber(), $order->getTotalPrice()->getCurrencyCode()] : NULL, 'items' => []];
    foreach ($order->getItems() as $item) $baseline['orders'][$order->id()]['items'][$item->id()] = ['quantity' => $item->getQuantity(), 'unit_price' => [$item->getUnitPrice()->getNumber(), $item->getUnitPrice()->getCurrencyCode()]];
  }
  $baseline['prices'] = [];
  foreach ($products as $p) foreach ($p->getVariations() as $v) $baseline['prices'][$v->id()] = [$v->getPrice()->getNumber(), $v->getPrice()->getCurrencyCode()];
  $state->set('jomatex.comercial.baseline', $baseline);
}
if (!$state->get('jomatex.comercial.config_before')) {
  $config_before = [];
  foreach (['system.site', 'commerce_order.commerce_order_type.default'] as $name) $config_before[$name] = \Drupal::config($name)->getRawData();
  $state->set('jomatex.comercial.config_before', $config_before);
}

if ($image_storage->getCardinality() !== -1) { $image_storage->setCardinality(-1); $image_storage->save(); }
$image_field = FieldConfig::loadByName('commerce_product', 'default', 'field_jm_imagen');
if ($image_field) { $image_field->setLabel('Galería del producto'); $image_field->save(); }
\Drupal::service('entity_field.manager')->clearCachedFieldDefinitions();
$storage->resetCache();
$directory = 'public://jomatex/comercial-v1';
if (!\Drupal::service('file_system')->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS)) throw new \RuntimeException('No se puede crear la carpeta publica de imagenes.');
$gallery_state = $state->get('jomatex.comercial.galleries', []);
foreach ($source['products'] as $row) {
  $product = $storage->load($map[$row['key']]);
  // Se conservan fotografias adicionales que el usuario haya subido.
  $own_items = []; $custom_items = [];
  foreach ($product->get('field_jm_imagen')->getValue() as $value) {
    $file = $manager->getStorage('file')->load($value['target_id']);
    if ($file && (str_starts_with($file->getFileUri(), 'public://jomatex/catalogo/') || str_starts_with($file->getFileUri(), $directory . '/'))) $own_items[] = $value;
    else $custom_items[] = $value;
  }
  $images = [];
  foreach ($row['images'] as $image) {
    $bytes = file_get_contents(__DIR__ . '/images/' . basename($image['file']));
    $size = getimagesizefromstring($bytes);
    $file = \Drupal::service('file.repository')->writeData($bytes, $directory . '/' . basename($image['file']), FileExists::Replace);
    $file->setPermanent(); $file->save();
    $images[] = ['target_id' => $file->id(), 'alt' => $image['alt'], 'width' => $size[0], 'height' => $size[1]];
  }
  $product->set('field_jm_imagen', array_merge($custom_items, $images));
  if ($row['key'] === 'chal' && preg_match('/demostraci[oó]n|prototipo|prueba/iu', $product->label())) $product->setTitle($row['title']);
  foreach ($product->getTranslationLanguages() as $langcode => $language) {
    $translation = $product->getTranslation($langcode);
    $body = (string) $translation->get('body')->value;
    if ($body === '' || preg_match('/prototipo|acad[eé]mic|demostraci[oó]n|de prueba/iu', $body)) $translation->set('body', ['value' => $row['description'], 'format' => 'basic_html']);
  }
  $product->save();
  foreach ($product->getVariations() as $variant) {
    $color = $variant->hasField('attribute_jm_color') && $variant->get('attribute_jm_color')->entity ? $variant->get('attribute_jm_color')->entity->label() : '';
    if (preg_match('/demostraci[oó]n|prototipo|prueba/iu', $variant->label())) {
      $variant->setTitle($product->label() . ($color ? ' - ' . $color : '')); $variant->save();
    }
  }
  $gallery_state[$product->id()] = TRUE;
}
$state->set('jomatex.comercial.galleries', $gallery_state);

// Paginas conocidas: revisiones nuevas; mantiene IDs, alias y campos anteriores.
$copy = [
  'inicio' => '<h2>El arte de tejer nuestra identidad</h2><p>Descubre las prendas, los accesorios y los textiles para el hogar de JOMATEX.</p>',
  'empresa' => '<h2>Una historia ligada a nuestra tierra</h2><p>JOMATEX SRL desarrolla su actividad textil en la región Puno. Su identidad se vincula con los materiales, los diseños y el trabajo artesanal del altiplano.</p><h2>Encuentra una pieza para ti</h2><p>Explora nuestras líneas de prendas, accesorios y hogar. Selecciona un color y registra tu pedido o solicita una cotización para cantidades especiales.</p><p><a href="/catalogo">Descubre nuestro catálogo</a>.</p>',
  'colecciones' => '<p>Tres formas de llevar la esencia de JOMATEX a tu día a día.</p><h2>Prendas</h2><p>Chales, ponchos y piezas que acompañan tu estilo.</p><p><a href="/catalogo?categoria=prendas">Explorar prendas</a></p><h2>Accesorios</h2><p>Detalles textiles para complementar cada momento.</p><p><a href="/catalogo?categoria=accesorios">Explorar accesorios</a></p><h2>Hogar</h2><p>Texturas para dar calidez a tus espacios.</p><p><a href="/catalogo?categoria=hogar">Explorar hogar</a></p>',
  'contacto' => '<h2>Conversemos sobre lo que necesitas</h2><p>Consulta productos y precios publicados en nuestro asistente. Para cantidades especiales o una propuesta comercial, completa el formulario de cotización.</p><p><a href="/cotizar">Solicitar una cotización</a></p><h2>Tu solicitud, con un código de referencia</h2><p>Al enviar una cotización recibirás un código para identificarla. Conserva ese código y los datos de tu solicitud. La confirmación de condiciones comerciales requiere la revisión de la tienda.</p>',
];
// No inventa telefono, direccion o correo; conserva contactos existentes aparte.
foreach ($state->get('jomatex.portal.nodes', []) as $key => $id) {
  if (!isset($copy[$key])) continue;
  $node = $manager->getStorage('node')->load($id);
  if (!$node) continue;
  $changed = FALSE;
  foreach ($node->getTranslationLanguages() as $langcode => $language) {
    $translation = $node->getTranslation($langcode);
    foreach (['field_contenido', 'body'] as $field) {
      if (!$translation->hasField($field)) continue;
      $old = (string) $translation->get($field)->value;
      if ($old === '' || preg_match('/prototipo|acad[eé]mic|demostraci[oó]n|de prueba|se incorporar[aá]n/iu', $old)) {
        $new = $copy[$key];
        // Contactos ya publicados se mantienen como informacion institucional.
        if ($key === 'contacto') {
          preg_match_all('/<a\b[^>]*href=["\'](?:mailto:|tel:|https:\/\/www\.jomatex\.com)[^>]*>.*?<\/a>/isu', $old, $matches);
          if ($matches[0]) $new .= '<h2>Canales institucionales</h2><p>' . implode(' · ', $matches[0]) . '</p>';
        }
        $translation->set($field, ['value' => $new, 'format' => 'basic_html']);
        $changed = TRUE;
      }
    }
  }
  if ($changed) { $node->setNewRevision(TRUE); $node->setRevisionLogMessage('Actualizacion de textos comerciales JOMATEX 6D.'); $node->save(); }
}
foreach ($manager->getStorage('node')->loadByProperties(['title' => 'Prueba de persistencia', 'type' => 'page', 'status' => 1]) as $test_page) {
  $test_page->setUnpublished(); $test_page->setNewRevision(TRUE); $test_page->setRevisionLogMessage('Pagina de comprobacion conservada como no publicada.'); $test_page->save();
}
\Drupal::configFactory()->getEditable('system.site')->set('name', 'JOMATEX | Textiles de Puno')->set('slogan', 'Textiles de nuestra tierra')->save();
foreach ($manager->getStorage('commerce_store')->loadMultiple() as $store) {
  if (preg_match('/demostraci[oó]n|prototipo|prueba/iu', $store->label())) { $store->set('name', 'JOMATEX'); $store->save(); }
}
foreach ($manager->getStorage('commerce_payment_gateway')->loadMultiple() as $gateway) {
  if ($gateway->getPluginId() !== 'manual') continue;
  $configuration = $gateway->get('configuration');
  $configuration['display_label'] = 'Pago a coordinar';
  $configuration['instructions'] = ['value' => 'Pedido recibido. El pago queda pendiente de coordinación con la tienda. Este registro no acredita un pago. La disponibilidad y las condiciones de entrega deben ser confirmadas por la tienda.', 'format' => 'plain_text'];
  $gateway->set('configuration', $configuration); $gateway->set('label', 'Pago a coordinar'); $gateway->save();
}
$order_type->set('workflow', 'jomatex_pedidos'); $order_type->save();
$flow_id = $order_type->getThirdPartySetting('commerce_checkout', 'checkout_flow', 'default');
$checkout = \Drupal::configFactory()->getEditable('commerce_checkout.commerce_checkout_flow.' . $flow_id);
if (!$checkout->isNew()) {
  if ($checkout->get('configuration.panes.login') !== NULL) $checkout->set('configuration.panes.login.allow_guest_checkout', TRUE);
  if ($checkout->get('configuration.panes.completion_message') !== NULL) $checkout->set('configuration.panes.completion_message.message', ['value' => '<h2>Gracias. Tu pedido ha sido recibido.</h2><p>Tu número de pedido es <strong>[commerce_order:order_number]</strong>. Conserva este número.</p><p>Pago pendiente de coordinación. La tienda confirmará disponibilidad y condiciones de entrega.</p>', 'format' => 'basic_html']);
  $checkout->save();
}
$display = \Drupal::service('entity_display.repository')->getViewDisplay('commerce_product_variation', 'default', 'default');
$display->removeComponent('sku'); $display->save();
$attribute = $manager->getStorage('commerce_product_attribute')->load('jm_color');
if ($attribute) { $attribute->set('elementType', 'radios'); $attribute->save(); }
// No modifica ni guarda pedidos existentes, pagos, cotizaciones o sus hashes.
if ($before_orders !== $order_fingerprint() || $before_payments !== $payment_fingerprint() || $before_quotes !== (int) \Drupal::database()->select('jomatex_quote')->countQuery()->execute()->fetchField()) throw new \RuntimeException('Cambios concurrentes en pedidos, pagos o cotizaciones. Revisa el respaldo y no continues la prueba.');
$state->set('jomatex.comercial.ready', TRUE);
echo "Galerias: 3 imagenes por producto, conservando imagenes adicionales.\n";
echo "Nuevos pedidos: Recibido > En preparacion > Enviado > Completado.\n";
echo "Pago a coordinar. Pedidos, importes, pagos y cotizaciones existentes conservados.\n";
echo "Configuracion comercial lista. Ejecuta cr y verificar-comercial.\n";
