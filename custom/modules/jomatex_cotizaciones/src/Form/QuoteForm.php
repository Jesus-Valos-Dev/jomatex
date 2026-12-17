<?php

namespace Drupal\jomatex_cotizaciones\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\jomatex_cotizaciones\QuoteCatalog;

/**
 * Formulario publico. La clave de integracion nunca se envia al navegador.
 */
final class QuoteForm extends FormBase {

  public function getFormId(): string {
    return 'jomatex_quote_form';
  }

  private function signature(string $request_id): string {
    $key = (string) \Drupal::state()->get('jomatex.cotizaciones.token', '');
    if (!preg_match('/^[a-f0-9]{64}$/', $key)) {
      throw new \RuntimeException('Primero ejecuta configurar-cotizaciones.');
    }
    return hash_hmac('sha256', 'jomatex-quote-form:' . $request_id, $key);
  }

  private function validIdentity($request_id, $signature): bool {
    return is_string($request_id) && is_string($signature)
      && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/', $request_id)
      && strlen($signature) === 64
      && hash_equals($this->signature($request_id), $signature);
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    // Una pagina GET no puede forzar el almacenamiento de FormState.
    // La firma permite conservar el UUID en POST y reintentos sin cachearlo en GET.
    $input = $form_state->getUserInput();
    $request_id = $form_state->get('request_id');
    $signature = $form_state->get('request_signature');
    if (!$this->validIdentity($request_id, $signature)) {
      $request_id = $input['request_id'] ?? NULL;
      $signature = $input['request_signature'] ?? NULL;
    }
    if (!$this->validIdentity($request_id, $signature)) {
      $request_id = \Drupal::service('uuid')->generate();
      $signature = $this->signature($request_id);
    }
    $form_state->set('request_id', $request_id);
    $form_state->set('request_signature', $signature);
    $options = QuoteCatalog::options();
    $selected = (string) $this->getRequest()->query->get('sku', '');
    $form['#attributes']['class'][] = 'jm-quote-form';
    $form['#attached']['library'][] = 'jomatex_cotizaciones/form';
    $form['#cache']['max-age'] = 0;
    $form['intro'] = ['#type' => 'container', '#attributes' => ['class' => ['jm-quote-intro']]];
    $form['intro']['text'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => 'Cuéntanos qué producto y cantidad necesitas. Recibirás un código de solicitud para que la tienda pueda revisarla.'];
    $form['intro']['demo'] = ['#type' => 'html_tag', '#tag' => 'p', '#value' => 'La tienda revisará tu solicitud para confirmar el precio final, la disponibilidad y las condiciones de entrega. Enviar esta solicitud no genera un pedido ni un cobro.'];
    $form['request_id'] = ['#type' => 'hidden', '#default_value' => $form_state->get('request_id')];
    $form['request_signature'] = ['#type' => 'hidden', '#default_value' => $form_state->get('request_signature')];
    $form['full_name'] = ['#type' => 'textfield', '#title' => $this->t('Nombre de contacto'), '#default_value' => $form_state->getValue('full_name', ''), '#required' => TRUE, '#maxlength' => 100, '#attributes' => ['autocomplete' => 'name']];
    $form['email'] = ['#type' => 'email', '#title' => $this->t('Correo de contacto'), '#default_value' => $form_state->getValue('email', ''), '#required' => TRUE, '#maxlength' => 254, '#attributes' => ['autocomplete' => 'email']];
    $form['sku'] = ['#type' => 'select', '#title' => $this->t('Producto y variante'), '#options' => $options, '#empty_option' => $this->t('- Selecciona una variante -'), '#default_value' => $form_state->getValue('sku', isset($options[$selected]) ? $selected : ''), '#required' => TRUE, '#description' => $this->t('Revisa el producto y el color antes de enviar.')];
    $form['quantity'] = ['#type' => 'number', '#title' => $this->t('Cantidad solicitada'), '#required' => TRUE, '#min' => 1, '#max' => 1000, '#step' => 1, '#default_value' => $form_state->getValue('quantity', 10)];
    $form['note'] = ['#type' => 'textarea', '#title' => $this->t('Comentario'), '#default_value' => $form_state->getValue('note', ''), '#rows' => 4, '#attributes' => ['maxlength' => '1000'], '#description' => $this->t('Opcional, hasta 1000 caracteres. No incluyas contraseñas ni datos de pago.')];
    $form['consent'] = ['#type' => 'checkbox', '#title' => $this->t('Autorizo el uso de estos datos para gestionar esta solicitud.'), '#default_value' => $form_state->getValue('consent', 0), '#required' => TRUE, '#description' => $this->t('Usaremos tus datos de contacto para gestionar esta solicitud. Conserva el código que aparecerá al confirmar el registro.')];
    $form['website'] = ['#type' => 'textfield', '#title' => $this->t('Dejar vacío'), '#wrapper_attributes' => ['class' => ['jm-quote-hp'], 'aria-hidden' => 'true'], '#attributes' => ['tabindex' => '-1', 'autocomplete' => 'off']];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Enviar solicitud'), '#disabled' => $options === []];
    $form['back'] = ['#type' => 'link', '#title' => $this->t('Volver al catálogo'), '#url' => Url::fromRoute('jomatex_catalogo.list')];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $input = $form_state->getUserInput();
    $provided = $input['request_id'] ?? NULL;
    $signature = $input['request_signature'] ?? NULL;
    if (!$this->validIdentity($provided, $signature) || !hash_equals((string) $form_state->get('request_id'), $provided) || trim((string) $form_state->getValue('website')) !== '') {
      $form_state->setErrorByName('request_id', $this->t('No se pudo validar el formulario. Recarga la página e inténtalo nuevamente.'));
    }
    $name = trim((string) $form_state->getValue('full_name'));
    $email = strtolower(trim((string) $form_state->getValue('email')));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
      $form_state->setErrorByName('full_name', $this->t('Escribe un nombre de entre 2 y 100 caracteres.'));
    }
    if (strlen($email) > 254 || !\Drupal::service('email.validator')->isValid($email)) {
      $form_state->setErrorByName('email', $this->t('Revisa el correo de contacto.'));
    }
    if (mb_strlen((string) $form_state->getValue('note')) > 1000) {
      $form_state->setErrorByName('note', $this->t('El comentario admite hasta 1000 caracteres.'));
    }
    if (QuoteCatalog::variation((string) $form_state->getValue('sku')) === NULL) {
      $form_state->setErrorByName('sku', $this->t('Selecciona una variante publicada.'));
    }
    $identifier = hash('sha256', (string) $this->getRequest()->getClientIp());
    if (!\Drupal::service('flood')->isAllowed('jomatex.quote.submit', 10, 600, $identifier)) {
      $form_state->setErrorByName('full_name', $this->t('Se alcanzó el límite temporal de solicitudes. Inténtalo en diez minutos.'));
    }
    $form_state->setValue('full_name', $name);
    $form_state->setValue('email', $email);
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $identifier = hash('sha256', (string) $this->getRequest()->getClientIp());
    \Drupal::service('flood')->register('jomatex.quote.submit', 600, $identifier);
    $payload = [
      'request_id' => (string) $form_state->get('request_id'),
      'full_name' => (string) $form_state->getValue('full_name'), 'email' => (string) $form_state->getValue('email'),
      'sku' => (string) $form_state->getValue('sku'), 'quantity' => (int) $form_state->getValue('quantity'),
      'note' => trim((string) $form_state->getValue('note')), 'consent' => (bool) $form_state->getValue('consent'),
    ];
    $token = (string) \Drupal::state()->get('jomatex.cotizaciones.token', '');
    try {
      $response = \Drupal::httpClient()->post((string) $this->config('jomatex_cotizaciones.settings')->get('webhook_url'), [
        'headers' => ['X-Jomatex-Token' => $token, 'Accept' => 'application/json'], 'json' => $payload,
        'connect_timeout' => 4, 'timeout' => 25, 'http_errors' => FALSE, 'allow_redirects' => FALSE,
      ]);
      $body = json_decode((string) $response->getBody(), TRUE);
      $reference = is_array($body) ? ($body['reference'] ?? '') : '';
      if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300 && ($body['success'] ?? FALSE) === TRUE && ($body['request_id'] ?? '') === $payload['request_id'] && is_string($reference) && preg_match('/^JMX-COT-\d{6,}$/', $reference)) {
        $this->messenger()->addStatus($this->t('Solicitud recibida. Tu código es @code. La tienda debe revisar los detalles antes de confirmar una cotización.', ['@code' => $reference]));
        $form_state->setRedirect('jomatex_cotizaciones.form');
        return;
      }
    }
    catch (\Exception $e) {
      // No escribe nombres, correos, notas ni claves en el registro de errores.
      \Drupal::logger('jomatex_cotizaciones')->warning('No se obtuvo confirmacion del flujo de solicitudes.');
    }
    $this->messenger()->addError($this->t('No pudimos confirmar el registro. Tus datos siguen en el formulario. Intenta enviarlo nuevamente. Si modificaste una solicitud ya enviada, abre un formulario nuevo.'));
    $form_state->setRebuild(TRUE);
  }

}
