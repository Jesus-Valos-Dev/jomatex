$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot
$utf8 = New-Object System.Text.UTF8Encoding($false)
$dockerfile = Join-Path $PSScriptRoot 'Dockerfile'
$page = Join-Path $PSScriptRoot 'custom\themes\jomatex\templates\page.html.twig'
$productTemplate = Join-Path $PSScriptRoot 'custom\themes\jomatex\templates\commerce-product.html.twig'
$newTemplate = Join-Path $PSScriptRoot 'plantillas\commerce-product.seccion6b.html.twig'
foreach ($path in @($dockerfile, $page, $newTemplate, (Join-Path $PSScriptRoot 'custom\modules\jomatex_portal\jomatex_portal.info.yml'))) {
    if (!(Test-Path $path)) { throw ('Falta un archivo de la instalacion anterior o del ZIP: ' + $path) }
}
$backup = Join-Path $PSScriptRoot ('backups\seccion6b\config-' + (Get-Date -Format 'yyyyMMdd-HHmmss'))
New-Item -ItemType Directory -Path $backup -Force | Out-Null
Copy-Item $dockerfile (Join-Path $backup 'Dockerfile')
Copy-Item $page (Join-Path $backup 'page.html.twig')
if (Test-Path $productTemplate) { Copy-Item $productTemplate (Join-Path $backup 'commerce-product.html.twig') }
$content = [System.IO.File]::ReadAllText($dockerfile)
foreach ($line in @(
    'COPY custom/modules/jomatex_catalogo /opt/drupal/web/modules/custom/jomatex_catalogo',
    'COPY tools/seccion6b /opt/jomatex-tools-seccion6b'
)) {
    if (!$content.Contains($line)) { $content = $content.TrimEnd() + "`n`n" + $line + "`n" }
}
[System.IO.File]::WriteAllText($dockerfile, $content, $utf8)
$pageContent = [System.IO.File]::ReadAllText($page)
$pageContent = $pageContent.Replace('{{ base_path }}colecciones', '{{ base_path }}catalogo')
[System.IO.File]::WriteAllText($page, $pageContent, $utf8)
Copy-Item $newTemplate $productTemplate -Force
Write-Host 'Archivos de la seccion 6B preparados.'
Write-Host ('Respaldo: ' + $backup)
Write-Host 'No se modificaron .env, Compose ni las configuraciones de n8n.'
