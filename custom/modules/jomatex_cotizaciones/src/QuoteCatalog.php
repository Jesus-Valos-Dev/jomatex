<?php

namespace Drupal\jomatex_cotizaciones;

use Drupal\Core\Session\AnonymousUserSession;

/**
 * Lectura acotada a productos y variantes visibles para un visitante.
 */
final class QuoteCatalog {

  public static function variation(string $sku): ?array {
    $found = \Drupal::entityTypeManager()->getStorage('commerce_product_variation')->loadByProperties(['sku' => $sku]);
    $variation = $found ? reset($found) : NULL;
    if ($variation === NULL || !$variation->isPublished()) {
      return NULL;
    }
    $visitor = new AnonymousUserSession();
    $product = $variation->getProduct();
    $price = $variation->getPrice();
    if ($product === NULL || !$product->isPublished() || !$product->access('view', $visitor, TRUE)->isAllowed() || !$variation->access('view', $visitor, TRUE)->isAllowed() || $price === NULL || !$variation->get('price')->access('view', $visitor)) {
      return NULL;
    }
    return [
      'product_id' => (int) $product->id(), 'variation_id' => (int) $variation->id(),
      'product_title' => $product->getTitle(), 'sku' => $variation->getSku(),
      'label' => $variation->getTitle(),
      'reference_price' => $price->getNumber(), 'currency' => $price->getCurrencyCode(),
    ];
  }

  public static function options(): array {
    $storage = \Drupal::entityTypeManager()->getStorage('commerce_product');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('status', 1)->range(0, 100)->execute();
    $options = [];
    foreach ($storage->loadMultiple($ids) as $product) {
      foreach ($product->getVariations() as $variation) {
        $item = self::variation($variation->getSku());
        if ($item !== NULL) {
          $options[$item['sku']] = $item['label'];
        }
      }
    }
    asort($options, SORT_NATURAL | SORT_FLAG_CASE);
    return $options;
  }

  public static function code(int $id): string {
    return 'JMX-COT-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
  }

  public static function statuses(): array {
    return ['recibida' => 'Recibida', 'en_revision' => 'En revisión', 'atendida' => 'Atendida', 'cerrada' => 'Cerrada'];
  }

}

