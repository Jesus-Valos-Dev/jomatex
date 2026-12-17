$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
$dockerfile = Join-Path $PSScriptRoot 'Dockerfile'
$module = Join-Path $PSScriptRoot 'custom\modules\jomatex_cotizaciones\jomatex_cotizaciones.info.yml'
if (!(Test-Path $dockerfile) -or !(Test-Path $module)) { throw 'Extrae el ZIP completo dentro de la raiz del proyecto jomatex.' }
$backup = Join-Path $PSScriptRoot ('backups\seccion6c\config-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
New-Item -ItemType Directory -Path $backup -Force | Out-Null
Copy-Item $dockerfile (Join-Path $backup 'Dockerfile')
$text = [System.IO.File]::ReadAllText($dockerfile)
foreach ($line in @(
  'COPY custom/modules/jomatex_cotizaciones /opt/drupal/web/modules/custom/jomatex_cotizaciones',
  'COPY tools/seccion6c /opt/jomatex-tools-seccion6c'
)) {
  if (!$text.Contains($line)) { $text = $text.TrimEnd() + "`n`n" + $line + "`n" }
}
$utf8 = New-Object System.Text.UTF8Encoding($false)
[System.IO.File]::WriteAllText($dockerfile, $text, $utf8)
Write-Host 'Construccion preparada. Se conservaron Compose, .env y los modulos anteriores.'
Write-Host ('Respaldo de Dockerfile: ' + $backup)
