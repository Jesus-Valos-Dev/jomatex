<?php
namespace Drupal\jomatex_comercial\Routing;
use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/** Conserva /cart y su nombre; cambia solamente su presentacion. */
final class RouteSubscriber extends RouteSubscriberBase {
  protected function alterRoutes(RouteCollection $collection): void {
    if ($route = $collection->get('commerce_cart.page')) {
      $defaults = $route->getDefaults();
      unset($defaults['_controller']);
      $defaults['_form'] = '\Drupal\jomatex_comercial\Form\CartForm';
      $defaults['_title'] = 'Tu carrito';
      $route->setDefaults($defaults);
      $route->setOption('no_cache', TRUE);
    }
  }
}
