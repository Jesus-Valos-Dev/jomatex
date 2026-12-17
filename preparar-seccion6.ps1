$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
$utf8 = New-Object System.Text.UTF8Encoding($false)
$dockerfile = Join-Path $PSScriptRoot 'Dockerfile'
$automation = Join-Path $PSScriptRoot 'automatizacion\compose.yaml'
$newCompose = Join-Path $PSScriptRoot 'automatizacion\compose.seccion6.yaml'
if (!(Test-Path $dockerfile) -or !(Test-Path $automation)) {
    throw 'Extrae el ZIP dentro de la raiz del proyecto jomatex, donde estan Dockerfile y automatizacion.'
}
if (!(Test-Path (Join-Path $PSScriptRoot 'custom\modules\jomatex_portal\jomatex_portal.info.yml'))) {
    throw 'Falta el modulo. Extrae todos los archivos del ZIP antes de continuar.'
}
$backup = Join-Path $PSScriptRoot ('backups\seccion6\config-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
New-Item -ItemType Directory -Path $backup -Force | Out-Null
Copy-Item $dockerfile (Join-Path $backup 'Dockerfile')
Copy-Item $automation (Join-Path $backup 'compose-automatizacion.yaml')
$content = [System.IO.File]::ReadAllText($dockerfile)
foreach ($line in @(
    'COPY custom/modules/jomatex_portal /opt/drupal/web/modules/custom/jomatex_portal',
    'COPY tools/seccion6 /opt/jomatex-tools-seccion6'
)) {
    if (!$content.Contains($line)) { $content = $content.TrimEnd() + "`n`n" + $line + "`n" }
}
[System.IO.File]::WriteAllText($dockerfile, $content, $utf8)
Copy-Item $newCompose $automation -Force
Write-Host 'Archivos preparados. No se ha iniciado ni eliminado ningun contenedor.'
Write-Host ('Respaldo de configuracion: ' + $backup)
Write-Host 'Continua con los comandos de construccion de README_Seccion6.md.'
