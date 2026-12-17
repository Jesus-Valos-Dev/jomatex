<?php

namespace Drupal\jomatex_catalogo\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\Request;

/**
 * Catalogo publico: no incluye datos de pedidos ni cantidades de inventario.
 */
final class ShopController extends ControllerBase {

  public function listing(Request $request): array {
    $categories = ['prendas' => 'Prendas', 'accesorios' => 'Accesorios', 'hogar' => 'Hogar'];
    $search = mb_substr(trim((string) $request->query->get('q', '')), 0, 80);
    $category = (string) $request->query->get('categoria', '');
    $sort = (string) $request->query->get('orden', 'nombre');
    if (!isset($categories[$category])) {
      $category = '';
    }
    if (!in_array($sort, ['nombre', 'menor', 'mayor'], TRUE)) {
      $sort = 'nombre';
    }
    $storage = $this->entityTypeManager()->getStorage('commerce_product');
    $query = $storage->getQuery()->accessCheck(FALSE)->condition('status', 1)->sort('product_id')->range(0, 101);
    $ids = array_values($query->execute());
    $truncated = count($ids) > 100;
    $ids = array_slice($ids, 0, 100);
    $visitor = new AnonymousUserSession();
    $file_urls = \Drupal::service('file_url_generator');
    $products = [];
    foreach ($storage->loadMultiple($ids) as $product) {
      if (!$product->isPublished() || !$product->access('view', $visitor, TRUE)->isAllowed()) {
        continue;
      }
      $product_category = $product->hasField('field_jm_categoria') ? $product->get('field_jm_categoria')->value : '';
      if ($category !== '' && $product_category !== $category) {
        continue;
      }
      $prices = [];
      $colors = [];
      $searchable = $product->getTitle();
      foreach ($product->getVariations() as $variation) {
        if (!$variation->isPublished() || !$variation->access('view', $visitor, TRUE)->isAllowed()) {
          continue;
        }
        $price = $variation->getPrice();
        if ($price === NULL || !$variation->get('price')->access('view', $visitor)) {
          continue;
        }
        $prices[] = $price;
        $searchable .= ' ' . $variation->getSku();
        if ($variation->hasField('attribute_jm_color') && !$variation->get('attribute_jm_color')->isEmpty()) {
          $value = $variation->get('attribute_jm_color')->entity;
          if ($value !== NULL) {
            $colors[] = $value->label();
          }
        }
      }
      if ($prices === [] || ($search !== '' && mb_stripos($searchable, $search) === FALSE)) {
        continue;
      }
      // El catalogo usa PEN. No se suman ni comparan monedas distintas.
      $currency = $prices[0]->getCurrencyCode();
      $same_currency = array_filter($prices, static fn($p) => $p->getCurrencyCode() === $currency);
      usort($same_currency, static fn($a, $b) => $a->compareTo($b));
      $min = reset($same_currency);
      $image_url = '';
      $image_alt = 'Ilustración referencial de ' . $product->getTitle();
      if ($product->hasField('field_jm_imagen') && !$product->get('field_jm_imagen')->isEmpty() && $product->get('field_jm_imagen')->access('view', $visitor)) {
        $item = $product->get('field_jm_imagen')->first();
        if ($item->entity !== NULL) {
          $image_url = $file_urls->generateString($item->entity->getFileUri());
          $image_alt = $item->alt ?: $image_alt;
        }
      }
      $products[] = [
        'title' => $product->getTitle(),
        'url' => $product->toUrl()->toString(),
        'category' => $categories[$product_category] ?? 'Colección',
        'image_url' => $image_url,
        'image_alt' => $image_alt,
        'price' => $currency . ' ' . number_format((float) $min->getNumber(), 2, '.', ''),
        'sort_price' => (float) $min->getNumber(),
        'currency' => $currency,
        'colors' => implode(' · ', array_unique($colors)),
        'variants' => count($prices),
      ];
    }
    usort($products, static function ($a, $b) use ($sort) {
      if ($sort !== 'nombre' && $a['currency'] === $b['currency']) {
        $comparison = $a['sort_price'] <=> $b['sort_price'];
        if ($comparison !== 0) {
          return $sort === 'menor' ? $comparison : -$comparison;
        }
      }
      return strnatcasecmp($a['title'], $b['title']);
    });
    return [
      '#theme' => 'jomatex_catalogo',
      '#products' => $products,
      '#filters' => ['q' => $search, 'categoria' => $category, 'orden' => $sort],
      '#categories' => $categories,
      '#total' => count($products),
      '#truncated' => $truncated,
      '#action' => Url::fromRoute('jomatex_catalogo.list')->toString(),
      '#cart_url' => Url::fromRoute('commerce_cart.page')->toString(),
      '#cache' => ['max-age' => 0],
    ];
  }

}

