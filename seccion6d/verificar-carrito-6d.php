<?php
use Drupal\Core\Form\FormState;
use Drupal\jomatex_comercial\Form\CartForm;
use Drupal\jomatex_comercial\Controller\CartSummaryController;

// Regresion en Drupal real: entidades sin guardar y proveedor de sesion aislado.
// No ejecuta submit, save, CartManager ni checkout; no crea pedidos ni pagos.
$manager = \Drupal::entityTypeManager();
$ids = \Drupal::state()->get('jomatex.catalogo.products', []);
$product = $ids ? $manager->getStorage('commerce_product')->load(reset($ids)) : NULL;
if (!$product) throw new \RuntimeException('Falta un producto para la prueba del carrito.');
$variations = $product->getVariations();
$variation = reset($variations);
if (!$variation || !$variation->getPrice()) throw new \RuntimeException('Falta una variante con precio.');
$stores = $product->getStores(); $store = reset($stores);
if (!$store) throw new \RuntimeException('Falta la tienda de la ficha.');
$price = $variation->getPrice();
$total = $price->multiply('2');
$item = $manager->getStorage('commerce_order_item')->create([
  'type' => 'default', 'title' => $variation->getTitle(),
  'purchased_entity' => ['target_id' => $variation->id()], 'quantity' => '2',
  'unit_price' => ['number' => $price->getNumber(), 'currency_code' => $price->getCurrencyCode()],
  'total_price' => ['number' => $total->getNumber(), 'currency_code' => $total->getCurrencyCode()],
]);
$cart = $manager->getStorage('commerce_order')->create([
  'order_id' => 2147483002, 'type' => 'default', 'store_id' => $store->id(),
  'state' => 'draft', 'cart' => TRUE, 'locked' => FALSE, 'uid' => 0,
  'order_items' => [['entity' => $item]],
  'total_price' => ['number' => $total->getNumber(), 'currency_code' => $total->getCurrencyCode()],
]);
$provider = new class {
  public array $orders = [];
  public function getCarts(): array { return $this->orders; }
};
$container = \Drupal::getContainer();
$original = $container->get('commerce_cart.cart_provider');
$require = static function (bool $ok, string $message): void {
  if (!$ok) throw new \RuntimeException($message);
};
try {
  $container->set('commerce_cart.cart_provider', $provider);
  $reflection = new \ReflectionMethod(CartForm::class, 'carts');
  $form_object = new CartForm();
  foreach ([
    [TRUE, 'draft', FALSE, TRUE],
    [FALSE, 'draft', FALSE, FALSE],
    [TRUE, 'received', FALSE, FALSE],
    [TRUE, 'draft', TRUE, FALSE],
  ] as [$flag, $state, $locked, $expected]) {
    $sample = clone $cart;
    $sample->set('cart', $flag); $sample->set('state', $state); $sample->set('locked', $locked);
    $provider->orders = [$sample];
    $eligible = $reflection->invoke($form_object);
    $require((count($eligible) === 1) === $expected, 'Fallo el filtro de carritos editables.');
  }
  $provider->orders = [$cart];
  $form = \Drupal::formBuilder()->getForm(CartForm::class);
  $require((int) ($form['carts'][$cart->id()]['items'][$item->id()]['quantity']['#default_value'] ?? 0) === 2, 'El formulario no conserva la cantidad del articulo.');
  $markup = (string) \Drupal::service('renderer')->renderInIsolation($form);
  $require(str_contains($markup, 'Continuar con mi pedido') && str_contains($markup, 'Actualizar cantidades'), 'El carrito con productos no se renderiza correctamente.');
  $controller = new CartSummaryController();
  $response = $controller->summary();
  $data = json_decode($response->getContent(), TRUE);
  $require($response->getStatusCode() === 200 && (float) ($data['count'] ?? 0) === 2.0 && count($data['carts']) === 1, 'El minicarrito con productos no devuelve los datos esperados.');
  $require(($data['carts'][0]['items'][0]['title'] ?? '') === $item->getTitle(), 'El minicarrito no conserva la variante.');
  $require(str_contains($response->headers->get('Cache-Control'), 'no-store'), 'Falta la proteccion de cache del minicarrito.');
  $provider->orders = [];
  $empty = $form_object->buildForm([], new FormState());
  $require(isset($empty['empty']), 'Fallo la presentacion del carrito vacio.');
  $data = json_decode($controller->summary()->getContent(), TRUE);
  $require(($data['count'] ?? -1) === 0 && $data['carts'] === [], 'El minicarrito vacio no es correcto.');
  echo "Prueba correcta: filtros de carrito, formulario con productos, renderizado y minicarrito.\n";
  echo "Cantidad y variante conservadas; carrito vacio correcto.\n";
  echo "Se usaron entidades en memoria. No se crearon pedidos, pagos ni cotizaciones.\n";
}
finally {
  $container->set('commerce_cart.cart_provider', $original);
}
