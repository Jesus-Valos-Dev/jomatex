<?php
// Solo sintaxis; no incluye ni ejecuta las fuentes inspeccionadas.
$root = $argv[1] ?? __DIR__;
if (!is_dir($root)) { fwrite(STDERR, "Carpeta inexistente.\n"); exit(1); }
$count = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
  if (!$file->isFile() || !in_array($file->getExtension(), ['php', 'module', 'theme', 'install'], TRUE)) continue;
  passthru(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file->getPathname()), $status);
  if ($status !== 0) exit($status);
  $count++;
}
echo "Sintaxis correcta: $count archivos.\n";
