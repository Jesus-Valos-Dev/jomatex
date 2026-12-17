<?php

namespace Drupal\jomatex_cotizaciones\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\jomatex_cotizaciones\QuoteCatalog;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Estado y notas internas. No envia comunicaciones al cliente.
 */
final class QuoteReviewForm extends FormBase {

  public function getFormId(): string {
    return 'jomatex_quote_review_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, $quote_id = NULL): array {
    $row = \Drupal::database()->select('jomatex_quote', 'q')->fields('q')->condition('id', (int) $quote_id)->execute()->fetchAssoc();
    if (!$row) {
      throw new NotFoundHttpException();
    }
    $form_state->set('quote_id', (int) $row['id']);
    $summary = [
      'Código: ' . QuoteCatalog::code((int) $row['id']),
      'Nombre: ' . $row['full_name'], 'Correo: ' . $row['email'],
      'Producto: ' . $row['product_title'], 'SKU: ' . $row['sku'], 'Cantidad: ' . $row['quantity'],
      'Precio unitario referencial al registrar: ' . $row['currency'] . ' ' . $row['reference_price'],
      'Autorización de uso de datos: ' . ($row['consent'] ? 'Sí' : 'No'),
      'Comentario: ' . ($row['note'] !== '' ? $row['note'] : 'Sin comentario'),
    ];
    $form['summary'] = ['#theme' => 'item_list', '#items' => array_map(static fn($line) => ['#plain_text' => $line], $summary)];
    $form['status'] = ['#type' => 'select', '#title' => $this->t('Estado de la solicitud'), '#options' => QuoteCatalog::statuses(), '#default_value' => $row['status'], '#required' => TRUE];
    $form['internal_note'] = ['#type' => 'textarea', '#title' => $this->t('Notas internas'), '#default_value' => $row['internal_note'], '#rows' => 4, '#description' => $this->t('Hasta 1000 caracteres. No se envían al visitante ni generan correos automáticos.')];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Guardar seguimiento')];
    $form['back'] = ['#type' => 'link', '#title' => $this->t('Volver a solicitudes'), '#url' => Url::fromRoute('jomatex_cotizaciones.admin')];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (!isset(QuoteCatalog::statuses()[$form_state->getValue('status')])) {
      $form_state->setErrorByName('status', $this->t('Estado inválido.'));
    }
    if (mb_strlen((string) $form_state->getValue('internal_note')) > 1000) {
      $form_state->setErrorByName('internal_note', $this->t('La nota admite hasta 1000 caracteres.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    \Drupal::database()->update('jomatex_quote')->fields([
      'status' => (string) $form_state->getValue('status'), 'internal_note' => (string) $form_state->getValue('internal_note'),
      'changed' => \Drupal::time()->getCurrentTime(),
    ])->condition('id', (int) $form_state->get('quote_id'))->execute();
    $this->messenger()->addStatus($this->t('Seguimiento actualizado.'));
    $form_state->setRedirect('jomatex_cotizaciones.admin');
  }

}

