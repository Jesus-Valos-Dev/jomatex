<?php
namespace Drupal\jomatex_comercial\Form;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\jomatex_comercial\ShopData;

/** Carrito Form API: cantidades y eliminacion usan CartManager de Commerce. */
final class CartForm extends FormBase {
  public function getFormId(): string { return 'jomatex_commercial_cart'; }
  private function carts(): array {
    return array_filter(\Drupal::service('commerce_cart.cart_provider')->getCarts(), static fn($c) => ($c->hasField('cart') && (bool) $c->get('cart')->value) && $c->getState()->getId() === 'draft' && !$c->isLocked());
  }
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attributes']['class'][] = 'jm-cart-form';
    $form['#cache']['max-age'] = 0;
    $form['#tree'] = TRUE;
    $has_items = FALSE;
    foreach ($this->carts() as $cart) {
      if (!$cart->hasItems()) continue;
      $has_items = TRUE;
      $cid = $cart->id();
      $form['carts'][$cid] = ['#type' => 'container', '#attributes' => ['class' => ['jm-cart-group']]];
      $group = &$form['carts'][$cid];
      $group['items'] = ['#type' => 'container', '#attributes' => ['class' => ['jm-cart-items']]];
      foreach ($cart->getItems() as $item) {
        $iid = $item->id(); $variation = $item->getPurchasedEntity();
        $product = $variation && method_exists($variation, 'getProduct') ? $variation->getProduct() : NULL;
        $image = ShopData::variationImage($variation);
        $row = ['#type' => 'container', '#attributes' => ['class' => ['jm-cart-row']]];
        if ($image) $row['image'] = ['#theme' => 'image', '#uri' => $image['url'], '#alt' => $image['alt'], '#width' => 100, '#height' => 112];
        $row['details'] = ['#type' => 'container', '#attributes' => ['class' => ['jm-cart-row__details']]];
        $row['details']['title'] = $product ? ['#type' => 'link', '#title' => $item->getTitle(), '#url' => $product->toUrl()] : ['#plain_text' => $item->getTitle()];
        $row['details']['unit'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('@price por unidad', ['@price' => ShopData::money($item->getUnitPrice())])];
        $row['quantity'] = ['#type' => 'number', '#title' => $this->t('Cantidad para @product', ['@product' => $item->getTitle()]), '#title_display' => 'invisible', '#default_value' => (int) $item->getQuantity(), '#min' => 1, '#max' => 999, '#step' => 1, '#required' => TRUE, '#attributes' => ['aria-label' => $this->t('Cantidad para @product', ['@product' => $item->getTitle()])]];
        $row['total'] = ['#type' => 'html_tag', '#tag' => 'strong', '#value' => ShopData::money($item->getTotalPrice())];
        $row['remove'] = ['#type' => 'submit', '#value' => $this->t('Quitar'), '#name' => 'remove_' . $cid . '_' . $iid, '#submit' => ['::removeItem'], '#limit_validation_errors' => [], '#jm_cart' => $cid, '#jm_item' => $iid, '#attributes' => ['class' => ['jm-remove'], 'aria-label' => $this->t('Quitar @product', ['@product' => $item->getTitle()])]];
        $group['items'][$iid] = $row;
      }
      $group['summary'] = ['#type' => 'container', '#attributes' => ['class' => ['jm-cart-summary']]];
      $group['summary']['title'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => 'Resumen de tu compra'];
      $group['summary']['subtotal'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Subtotal: @price', ['@price' => ShopData::money($cart->getSubtotalPrice())])];
      $group['summary']['total'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => $this->t('Total actual: @price', ['@price' => ShopData::money($cart->getTotalPrice())]), '#attributes' => ['class' => ['jm-cart-total']]];
      $group['summary']['note'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => 'Pago a coordinar. La tienda confirmará disponibilidad y condiciones de entrega.'];
      $group['summary']['update'] = ['#type' => 'submit', '#value' => 'Actualizar cantidades', '#name' => 'update_' . $cid];
      // Es un submit: guarda y valida las cantidades antes de abrir checkout.
      $group['summary']['checkout'] = ['#type' => 'submit', '#value' => 'Continuar con mi pedido', '#name' => 'checkout_' . $cid, '#jm_checkout' => $cid, '#attributes' => ['class' => ['jm-checkout-button']]];
      unset($group);
    }
    if (!$has_items) {
      $form['empty'] = ['#type' => 'container', '#attributes' => ['class' => ['jm-empty']]];
      $form['empty']['title'] = ['#type' => 'html_tag', '#tag' => 'h2', '#value' => 'Tu próxima historia empieza aquí'];
      $form['empty']['text'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => 'Aún no has añadido productos a tu carrito.'];
    }
    $form['continue'] = ['#type' => 'link', '#title' => 'Seguir explorando el catálogo', '#url' => Url::fromRoute('jomatex_catalogo.list'), '#attributes' => ['class' => ['jm-text-link']]];
    return $form;
  }
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    foreach ($this->carts() as $cart) {
      foreach ($cart->getItems() as $item) {
        $path = ['carts', $cart->id(), 'items', $item->id(), 'quantity'];
        $q = $form_state->getValue($path);
        if (filter_var($q, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 999]]) === FALSE) {
          $form_state->setErrorByName(implode('][', $path), $this->t('La cantidad debe estar entre 1 y 999.'));
        }
      }
    }
  }
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $target = (string) ($form_state->getTriggeringElement()['#jm_checkout'] ?? '');
    $allowed = [];
    foreach ($this->carts() as $cart) {
      $allowed[] = (string) $cart->id();
      foreach ($cart->getItems() as $item) {
        $q = (int) $form_state->getValue(['carts', $cart->id(), 'items', $item->id(), 'quantity']);
        // Revalidacion en el limite de escritura, incluso si se omite validacion HTML.
        if ($q < 1 || $q > 999) throw new \InvalidArgumentException('Cantidad fuera del limite.');
        $item->setQuantity((string) $q);
        \Drupal::service('commerce_cart.cart_manager')->updateOrderItem($cart, $item, TRUE);
      }
    }
    if ($target !== '' && in_array($target, $allowed, TRUE)) {
      $form_state->setRedirect('commerce_checkout.form', ['commerce_order' => $target]);
    }
    else {
      $this->messenger()->addStatus($this->t('Carrito actualizado.'));
      $form_state->setRedirect('commerce_cart.page');
    }
  }
  public function removeItem(array &$form, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    foreach ($this->carts() as $cart) {
      if ((string) $cart->id() !== (string) $trigger['#jm_cart']) continue;
      foreach ($cart->getItems() as $item) {
        if ((string) $item->id() === (string) $trigger['#jm_item']) {
          \Drupal::service('commerce_cart.cart_manager')->removeOrderItem($cart, $item);
          $this->messenger()->addStatus($this->t('Producto retirado del carrito.'));
        }
      }
    }
    $form_state->setRedirect('commerce_cart.page');
  }
}
