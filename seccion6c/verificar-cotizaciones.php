<?php

use Drupal\jomatex_cotizaciones\QuoteCatalog;

if (!\Drupal::moduleHandler()->moduleExists('jomatex_cotizaciones') || !\Drupal::database()->schema()->tableExists('jomatex_quote')) {
  throw new \RuntimeException('Falta instalar el modulo de cotizaciones.');
}
$token = (string) \Drupal::state()->get('jomatex.cotizaciones.token', '');
if (strlen($token) !== 64) {
  throw new \RuntimeException('Falta configurar la clave de integracion.');
}
$page = \Drupal::httpClient()->get('http://drupal/cotizar', [
  'headers' => ['Host' => 'localhost'], 'http_errors' => FALSE, 'allow_redirects' => FALSE, 'timeout' => 12,
]);
if ($page->getStatusCode() !== 200 || !str_contains((string) $page->getBody(), 'name="request_signature"')) {
  throw new \RuntimeException('El formulario publico no se construye correctamente. HTTP ' . $page->getStatusCode() . '. Comprueba que se copio QuoteForm.php corregido y revisa el registro de Drupal.');
}
echo "Formulario publico GET: disponible con identificador firmado.\n";
$sku = 'DEMO-BUFANDA-NAT';
if (QuoteCatalog::variation($sku) === NULL) {
  throw new \RuntimeException('La variante DEMO-BUFANDA-NAT debe estar publicada para esta prueba.');
}
$url = (string) \Drupal::config('jomatex_cotizaciones.settings')->get('webhook_url');
$send = static function (array $payload) use ($url, $token): array {
  try {
    $response = \Drupal::httpClient()->post($url, [
      'headers' => ['X-Jomatex-Token' => $token, 'Accept' => 'application/json'], 'json' => $payload,
      'http_errors' => FALSE, 'allow_redirects' => FALSE, 'connect_timeout' => 4, 'timeout' => 25,
    ]);
  }
  catch (\Exception $e) {
    throw new \RuntimeException('No se pudo conectar con el webhook interno. Revisa que n8n este iniciado y conectado a jomatex_default.');
  }
  return ['status' => $response->getStatusCode(), 'body' => json_decode((string) $response->getBody(), TRUE)];
};
$payload = [
  'request_id' => \Drupal::service('uuid')->generate(), 'full_name' => 'Cliente de prueba 6C',
  'email' => 'cotizacion.demo@example.com', 'sku' => $sku, 'quantity' => 10,
  'note' => 'Prueba de integracion y reintento del prototipo academico.', 'consent' => TRUE,
];
$first = $send($payload);
if (!in_array($first['status'], [200, 201], TRUE) || ($first['body']['success'] ?? FALSE) !== TRUE) {
  throw new \RuntimeException('El flujo no confirmo el registro. HTTP ' . $first['status'] . '. Comprueba publicacion, credenciales de ambos nodos y URL interna.');
}
$code = $first['body']['reference'] ?? '';
$second = $send($payload);
if ($second['status'] !== 200 || ($second['body']['reference'] ?? '') !== $code || ($second['body']['duplicate'] ?? FALSE) !== TRUE) {
  throw new \RuntimeException('El reintento no devolvio el mismo registro.');
}
$count = (int) \Drupal::database()->select('jomatex_quote', 'q')->condition('request_id', $payload['request_id'])->countQuery()->execute()->fetchField();
if ($count !== 1) {
  throw new \RuntimeException('Se esperaba una sola fila para el identificador de prueba.');
}
echo 'Registro por n8n confirmado: ' . $code . ".\n";
echo "Reintento con el mismo identificador: mismo codigo y una sola fila.\n";
$changed = $payload;
$changed['quantity'] = 11;
if ($send($changed)['status'] !== 409) {
  throw new \RuntimeException('Fallo el rechazo de un identificador reutilizado con otros datos.');
}
$invalid = $payload;
$invalid['request_id'] = \Drupal::service('uuid')->generate();
$invalid['sku'] = 'NO-EXISTE-6C';
if ($send($invalid)['status'] !== 400) {
  throw new \RuntimeException('Fallo el rechazo de SKU no publicado.');
}
$no_key = \Drupal::httpClient()->post('http://drupal/jomatex/api/cotizaciones', [
  'headers' => ['Host' => 'localhost'], 'json' => [], 'http_errors' => FALSE, 'allow_redirects' => FALSE, 'timeout' => 8,
]);
if (!in_array($no_key->getStatusCode(), [401, 403], TRUE)) {
  throw new \RuntimeException('La ruta de registro no rechazo una llamada sin clave.');
}
$private = \Drupal::httpClient()->get('http://drupal/admin/commerce/cotizaciones', [
  'headers' => ['Host' => 'localhost'], 'http_errors' => FALSE, 'allow_redirects' => FALSE, 'timeout' => 8,
]);
if (!in_array($private->getStatusCode(), [302, 303, 401, 403], TRUE)) {
  throw new \RuntimeException('Revisa la proteccion de la lista administrativa.');
}
echo "Datos cambiados con el mismo ID: rechazados. SKU inexistente: rechazado.\n";
echo "Registro sin clave y acceso anonimo a administracion: rechazados.\n";
echo "Prueba completada. Se creo una solicitud ficticia, no un pedido ni un pago.\n";
