<?php

/** Apply a delimited local settings block without replacing DB credentials. */
$file = '/opt/drupal/web/sites/default/settings.php';
$content = file_get_contents($file);
if ($content === FALSE || !str_contains($content, '<?php')) {
  throw new RuntimeException('No se pudo leer el settings.php de la instalación.');
}
$begin = '// BEGIN JOMATEX LOCAL SETTINGS';
$end = '// END JOMATEX LOCAL SETTINGS';
$content = preg_replace('/\n?\/\/ BEGIN JOMATEX LOCAL SETTINGS.*?\/\/ END JOMATEX LOCAL SETTINGS\s*/s', "\n", $content);
$content = preg_replace('/\?>\s*$/', '', $content);
$block = <<<'PHP'

// BEGIN JOMATEX LOCAL SETTINGS
$settings['trusted_host_patterns'] = [
  '^localhost$',
  '^127\.0\.0\.1$',
];
// Test the Drupal 12 behavior while retaining Drupal's server validation.
$settings['enable_html5_validation'] = FALSE;
// END JOMATEX LOCAL SETTINGS
PHP;
if ($content === NULL) {
  throw new RuntimeException('No se pudo preparar la configuración.');
}
if (!chmod($file, 0644)) {
  throw new RuntimeException('No se pudieron ajustar los permisos de settings.php.');
}
try {
  if (file_put_contents($file, rtrim($content) . "\n" . $block . "\n", LOCK_EX) === FALSE) {
    throw new RuntimeException('No se pudo guardar settings.php.');
  }
}
finally {
  chmod($file, 0444);
}
echo "Hosts locales configurados; credenciales de base de datos conservadas.\n";
