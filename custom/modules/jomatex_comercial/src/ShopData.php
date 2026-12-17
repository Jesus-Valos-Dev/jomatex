<?php
namespace Drupal\jomatex_comercial;
use Drupal\Core\Session\AnonymousUserSession;

/** Datos de fichas publicas para carruseles y galerias. Nunca datos de clientes. */
final class ShopData {
  public static function variationImage($variation): array {
    $product = $variation && method_exists($variation, 'getProduct') ? $variation->getProduct() : NULL;
    if (!$product) return [];
    $images = self::images($product);
    if ($variation->hasField('attribute_jm_color') && $variation->get('attribute_jm_color')->entity) {
      $suffix = '— ' . $variation->get('attribute_jm_color')->entity->label();
      foreach ($images as $image) if (str_ends_with($image['alt'], $suffix)) return $image;
    }
    return $images[0] ?? [];
  }
  public static function images($product): array {
    $images = [];
    if (!$product->hasField('field_jm_imagen') || !$product->get('field_jm_imagen')->access('view', new AnonymousUserSession())) {
      return $images;
    }
    foreach ($product->get('field_jm_imagen') as $item) {
      if ($item->entity) {
        $images[] = ['url' => \Drupal::service('file_url_generator')->generateString($item->entity->getFileUri()), 'alt' => $item->alt ?: $product->label()];
      }
    }
    return $images;
  }
  public static function cards(?int $exclude = NULL, string $category = ''): array {
    $visitor = new AnonymousUserSession();
    $storage = \Drupal::entityTypeManager()->getStorage('commerce_product');
    $ids = $storage->getQuery()->accessCheck(FALSE)->condition('status', 1)->sort('product_id')->range(0, 100)->execute();
    $cards = [];
    $labels = ['prendas' => 'Prendas', 'accesorios' => 'Accesorios', 'hogar' => 'Hogar'];
    foreach ($storage->loadMultiple($ids) as $product) {
      if ((int) $product->id() === $exclude || !$product->access('view', $visitor, TRUE)->isAllowed()) continue;
      $cat = $product->hasField('field_jm_categoria') ? (string) $product->get('field_jm_categoria')->value : '';
      if ($category !== '' && $cat !== $category) continue;
      $price = NULL; $colors = [];
      foreach ($product->getVariations() as $v) {
        if (!$v->isPublished() || !$v->access('view', $visitor, TRUE)->isAllowed() || !$v->get('price')->access('view', $visitor) || !$v->getPrice()) continue;
        $p = $v->getPrice();
        if ($price === NULL || ($p->getCurrencyCode() === $price->getCurrencyCode() && $p->compareTo($price) < 0)) $price = $p;
        if ($v->hasField('attribute_jm_color') && $v->get('attribute_jm_color')->entity) $colors[] = $v->get('attribute_jm_color')->entity->label();
      }
      if ($price === NULL) continue;
      $images = self::images($product);
      $cards[] = ['title' => $product->label(), 'url' => $product->toUrl()->toString(), 'category' => $labels[$cat] ?? 'Colección', 'image_url' => $images[0]['url'] ?? '', 'image_alt' => $images[0]['alt'] ?? $product->label(), 'second_image' => $images[1]['url'] ?? '', 'price' => self::money($price), 'colors' => implode(' · ', array_unique($colors))];
    }
    return $cards;
  }
  public static function money($price): string {
    return $price ? \Drupal::service('commerce_price.currency_formatter')->format($price->getNumber(), $price->getCurrencyCode()) : 'Por confirmar';
  }
}
