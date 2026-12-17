<?php

namespace Drupal\jomatex_portal\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Session\AnonymousUserSession;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Expone solo informacion comercial visible para visitantes anonimos.
 */
final class CatalogController extends ControllerBase {

  public function catalog(): JsonResponse {
    $visitor = new AnonymousUserSession();
    $storage = $this->entityTypeManager()->getStorage('commerce_product');
    // Se filtra la publicacion en la consulta y el acceso por entidad abajo.
    // El limite es suficiente para los 12 productos del catalogo.
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 1)
      ->sort('product_id', 'ASC')
      ->range(0, 101)
      ->execute();
    $truncated = count($ids) > 100;
    $ids = array_slice(array_values($ids), 0, 100);
    $products = [];
    foreach ($storage->loadMultiple($ids) as $product) {
      if (!$product->isPublished() || !$product->access('view', $visitor, TRUE)->isAllowed()) {
        continue;
      }
      $variations = [];
      foreach ($product->getVariations() as $variation) {
        if (!$variation->isPublished() || !$variation->access('view', $visitor, TRUE)->isAllowed()) {
          continue;
        }
        $price = $variation->getPrice();
        if ($price === NULL || !$variation->get('price')->access('view', $visitor)) {
          continue;
        }
        $variations[] = [
          'id' => (int) $variation->id(),
          'sku' => $variation->getSku(),
          'title' => $variation->getTitle(),
          'price' => [
            'number' => $price->getNumber(),
            'currency_code' => $price->getCurrencyCode(),
          ],
        ];
      }
      if ($variations === []) {
        continue;
      }
      $products[] = [
        'id' => (int) $product->id(),
        'title' => $product->getTitle(),
        'url' => $product->toUrl('canonical', ['absolute' => FALSE])->toString(),
        'variations' => $variations,
      ];
    }
    return new JsonResponse([
      'products' => $products,
      'count' => count($products),
      'limit' => 100,
      'truncated' => $truncated,
      'price_type' => 'catalog_base_price',
      'inventory_connected' => FALSE,
      'note' => 'Precios de catalogo; el total se confirma en el carrito. No se consulta inventario.',
    ], 200, ['Cache-Control' => 'private, no-store, max-age=0']);
  }

}

