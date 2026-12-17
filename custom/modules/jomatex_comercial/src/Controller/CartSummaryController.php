<?php
namespace Drupal\jomatex_comercial\Controller;
use Drupal\Core\Controller\ControllerBase;
use Drupal\jomatex_comercial\ShopData;
use Symfony\Component\HttpFoundation\JsonResponse;

/** Lee solo los carritos de la sesion actual, sin aceptar IDs del cliente. */
final class CartSummaryController extends ControllerBase {
  public function summary(): JsonResponse {
    $groups = []; $count = 0;
    foreach (\Drupal::service('commerce_cart.cart_provider')->getCarts() as $cart) {
      if ($cart->getState()->getId() !== 'draft' || !($cart->hasField('cart') && (bool) $cart->get('cart')->value)) continue;
      $items = [];
      foreach ($cart->getItems() as $item) {
        $variation = $item->getPurchasedEntity();
        $product = $variation && method_exists($variation, 'getProduct') ? $variation->getProduct() : NULL;
        $image = ShopData::variationImage($variation);
        $qty = (float) $item->getQuantity();
        $count += $qty;
        $items[] = ['title' => $item->getTitle(), 'quantity' => $qty, 'total' => ShopData::money($item->getTotalPrice()), 'image' => $image['url'] ?? '', 'url' => $product ? $product->toUrl()->toString() : ''];
      }
      if ($items) $groups[] = ['items' => $items, 'subtotal' => ShopData::money($cart->getSubtotalPrice()), 'total' => ShopData::money($cart->getTotalPrice())];
    }
    return new JsonResponse(['count' => $count, 'carts' => $groups], 200, ['Cache-Control' => 'private, no-store, max-age=0', 'Vary' => 'Cookie', 'X-Content-Type-Options' => 'nosniff']);
  }
}
