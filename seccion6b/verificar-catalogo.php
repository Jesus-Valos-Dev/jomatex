<?php

use Drupal\commerce_product\Entity\Product;
use Drupal\Core\Session\AnonymousUserSession;

$data = json_decode(file_get_contents(__DIR__ . '/catalogo-demo.json'), TRUE, 512, JSON_THROW_ON_ERROR)['products'];
$map = \Drupal::state()->get('jomatex.catalogo.products', []);
$visitor = new AnonymousUserSession();
$storage = \Drupal::entityTypeManager()->getStorage('commerce_product_variation');
$errors = [];
$products_ok = 0;
$variants_ok = 0;
foreach ($data as $row) {
  $product = !empty($map[$row['key']]) ? Product::load($map[$row['key']]) : NULL;
  if ($product === NULL) {
    $errors[] = 'Falta el producto ' . $row['key'];
    continue;
  }
  if (!$product->isPublished() || !$product->access('view', $visitor, TRUE)->isAllowed()) {
    $errors[] = 'Producto no visible como visitante: ' . $product->getTitle();
  }
  if (!$product->hasField('field_jm_imagen') || $product->get('field_jm_imagen')->isEmpty()) {
    $errors[] = 'Falta imagen en ' . $product->getTitle();
  }
  else {
    $file = $product->get('field_jm_imagen')->entity;
    if ($file === NULL || !is_file($file->getFileUri())) {
      $errors[] = 'Archivo de imagen no disponible: ' . $product->getTitle();
    }
  }
  if (!$product->hasField('field_jm_categoria') || $product->get('field_jm_categoria')->isEmpty()) {
    $errors[] = 'Falta categoria: ' . $product->getTitle();
  }
  $attached = array_map('intval', array_column($product->get('variations')->getValue(), 'target_id'));
  $colors = [];
  foreach ($row['skus'] as $sku) {
    $matches = $storage->loadByProperties(['sku' => $sku]);
    $variation = $matches ? reset($matches) : NULL;
    if ($variation === NULL || (int) $variation->getProductId() !== (int) $product->id() || !in_array((int) $variation->id(), $attached, TRUE)) {
      $errors[] = 'Variante no asociada correctamente: ' . $sku;
      continue;
    }
    if (!$variation->isPublished() || !$variation->access('view', $visitor, TRUE)->isAllowed()) {
      $errors[] = 'Variante no visible: ' . $sku;
    }
    $price = $variation->getPrice();
    if ($price === NULL || $price->getCurrencyCode() !== 'PEN' || (float) $price->getNumber() <= 0) {
      $errors[] = 'Revisar precio PEN: ' . $sku;
    }
    if ($variation->get('attribute_jm_color')->isEmpty()) {
      $errors[] = 'Falta color: ' . $sku;
    }
    else {
      $colors[] = (int) $variation->get('attribute_jm_color')->target_id;
    }
    $variants_ok++;
  }
  if (count(array_unique($colors)) !== 2) {
    $errors[] = 'Se requieren dos colores distintos en ' . $product->getTitle();
  }
  $products_ok++;
}
if (!$visitor->hasPermission('access checkout')) {
  $errors[] = 'El visitante no tiene permiso para acceder al checkout.';
}
if ($errors !== []) {
  throw new \RuntimeException("Verificacion pendiente:\n- " . implode("\n- ", $errors));
}
echo 'Verificacion de datos: ' . $products_ok . ' productos, ' . $variants_ok . " variantes, imagenes y colores correctos.\n";
echo "Acceso publico a productos y checkout: habilitado.\n";
echo "Falta la prueba en navegador: filtros, cambio de color, carrito y compra como invitado.\n";
