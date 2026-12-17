<?php

namespace Drupal\jomatex_cotizaciones\Controller;

use Drupal\Component\Serialization\Json;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\IntegrityConstraintViolationException;
use Drupal\jomatex_cotizaciones\QuoteCatalog;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Escritura privada llamada por n8n. No expone consulta publica de solicitudes.
 */
final class QuoteController extends ControllerBase {

  public function access(Request $request): AccessResultInterface {
    $expected = (string) \Drupal::state()->get('jomatex.cotizaciones.token', '');
    $provided = (string) $request->headers->get('X-Jomatex-Token', '');
    $allowed = strlen($expected) === 64 && strlen($provided) === 64 && hash_equals($expected, $provided);
    $result = AccessResult::allowedIf($allowed);
    $result->setCacheMaxAge(0);
    return $result;
  }

  private function result(array $data, int $status): JsonResponse {
    return new JsonResponse($data, $status, ['Cache-Control' => 'private, no-store, max-age=0']);
  }

  private function existing(string $request_id, string $hash): ?JsonResponse {
    $row = \Drupal::database()->select('jomatex_quote', 'q')->fields('q', ['id', 'request_id', 'payload_hash', 'status'])->condition('request_id', $request_id)->execute()->fetchAssoc();
    if (!$row) {
      return NULL;
    }
    if (!hash_equals($row['payload_hash'], $hash)) {
      return $this->result(['success' => FALSE, 'message' => 'El identificador ya corresponde a una solicitud distinta. Abre un formulario nuevo.'], 409);
    }
    return $this->result(['success' => TRUE, 'reference' => QuoteCatalog::code((int) $row['id']), 'request_id' => $request_id, 'status' => $row['status'], 'duplicate' => TRUE], 200);
  }

  public function receive(Request $request): JsonResponse {
    if (strlen($request->getContent()) > 20000) {
      return $this->result(['success' => FALSE, 'message' => 'Solicitud demasiado extensa.'], 413);
    }
    try {
      $raw = json_decode($request->getContent(), TRUE, 512, JSON_THROW_ON_ERROR);
    }
    catch (\JsonException $e) {
      return $this->result(['success' => FALSE, 'message' => 'JSON invalido.'], 400);
    }
    if (!is_array($raw)) {
      return $this->result(['success' => FALSE, 'message' => 'Formato invalido.'], 400);
    }
    foreach (['request_id', 'full_name', 'email', 'sku'] as $field) {
      if (!isset($raw[$field]) || !is_string($raw[$field])) {
        return $this->result(['success' => FALSE, 'message' => 'Faltan campos de texto obligatorios.'], 400);
      }
    }
    if (isset($raw['note']) && !is_string($raw['note'])) {
      return $this->result(['success' => FALSE, 'message' => 'El comentario debe ser texto.'], 400);
    }
    $request_id = strtolower(trim($raw['request_id']));
    $name = trim($raw['full_name']);
    $email = strtolower(trim($raw['email']));
    $sku = trim($raw['sku']);
    $note = trim($raw['note'] ?? '');
    $quantity_raw = $raw['quantity'] ?? NULL;
    $quantity = (is_int($quantity_raw) || is_string($quantity_raw)) ? filter_var($quantity_raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]) : FALSE;
    if (!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/', $request_id) || mb_strlen($name) < 2 || mb_strlen($name) > 100 || strlen($email) > 254 || !\Drupal::service('email.validator')->isValid($email) || strlen($sku) > 255 || $quantity === FALSE || mb_strlen($note) > 1000 || ($raw['consent'] ?? NULL) !== TRUE) {
      return $this->result(['success' => FALSE, 'message' => 'Revisa nombre, correo, variante, cantidad y autorizacion.'], 400);
    }
    $payload = ['full_name' => $name, 'email' => $email, 'sku' => $sku, 'quantity' => $quantity, 'note' => $note, 'consent' => TRUE];
    $hash = hash('sha256', Json::encode($payload));
    $existing = $this->existing($request_id, $hash);
    if ($existing !== NULL) {
      return $existing;
    }
    $item = QuoteCatalog::variation($sku);
    if ($item === NULL) {
      return $this->result(['success' => FALSE, 'message' => 'La variante no esta publicada para visitantes.'], 400);
    }
    $now = \Drupal::time()->getCurrentTime();
    $fields = [
      'request_id' => $request_id, 'payload_hash' => $hash, 'full_name' => $name, 'email' => $email,
      'product_id' => $item['product_id'], 'variation_id' => $item['variation_id'],
      'product_title' => $item['product_title'], 'sku' => $sku, 'quantity' => $quantity,
      'reference_price' => $item['reference_price'], 'currency' => $item['currency'],
      'note' => $note, 'consent' => 1, 'status' => 'recibida', 'internal_note' => '', 'created' => $now, 'changed' => $now,
    ];
    try {
      $id = (int) \Drupal::database()->insert('jomatex_quote')->fields($fields)->execute();
    }
    catch (IntegrityConstraintViolationException $e) {
      // Dos peticiones concurrentes con el mismo UUID devuelven el mismo codigo.
      $existing = $this->existing($request_id, $hash);
      if ($existing !== NULL) {
        return $existing;
      }
      return $this->result(['success' => FALSE, 'message' => 'No se pudo confirmar el registro.'], 503);
    }
    catch (\Exception $e) {
      \Drupal::logger('jomatex_cotizaciones')->error('Fallo de almacenamiento. Tipo: @type', ['@type' => get_class($e)]);
      return $this->result(['success' => FALSE, 'message' => 'No se pudo confirmar el registro.'], 503);
    }
    return $this->result(['success' => TRUE, 'reference' => QuoteCatalog::code($id), 'request_id' => $request_id, 'status' => 'recibida', 'duplicate' => FALSE], 201);
  }

}

