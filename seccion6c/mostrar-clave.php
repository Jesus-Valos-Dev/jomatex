<?php

$token = (string) \Drupal::state()->get('jomatex.cotizaciones.token', '');
if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
  throw new \RuntimeException('La clave no esta preparada. Ejecuta configurar-cotizaciones.');
}
echo $token . PHP_EOL;
