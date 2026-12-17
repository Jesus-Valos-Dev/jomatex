$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
$jomatexArchivosPHP = @(
  '/opt/drupal/web/modules/custom/jomatex_cotizaciones/jomatex_cotizaciones.install',
  '/opt/drupal/web/modules/custom/jomatex_cotizaciones/jomatex_cotizaciones.module',
  '/opt/drupal/web/modules/custom/jomatex_cotizaciones/src/QuoteCatalog.php',
  '/opt/drupal/web/modules/custom/jomatex_cotizaciones/src/Controller/QuoteController.php',
  '/opt/drupal/web/modules/custom/jomatex_cotizaciones/src/Controller/QuoteAdminController.php',
  '/opt/drupal/web/modules/custom/jomatex_cotizaciones/src/Form/QuoteForm.php',
  '/opt/drupal/web/modules/custom/jomatex_cotizaciones/src/Form/QuoteReviewForm.php',
  '/opt/jomatex-tools-seccion6c/configurar-cotizaciones.php',
  '/opt/jomatex-tools-seccion6c/mostrar-clave.php',
  '/opt/jomatex-tools-seccion6c/verificar-cotizaciones.php'
)
foreach ($jomatexArchivoPHP in $jomatexArchivosPHP) {
  docker compose exec -T drupal php -l $jomatexArchivoPHP
  if ($LASTEXITCODE -ne 0) { throw ('Fallo la comprobacion PHP: ' + $jomatexArchivoPHP) }
}
Write-Host 'Comprobacion de sintaxis PHP completada: 10 archivos.'
