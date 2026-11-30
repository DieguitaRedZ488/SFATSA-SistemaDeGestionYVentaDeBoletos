param([string]$Php = 'C:\xampp\php\php.exe', [string]$Chrome = 'C:\Program Files\Google\Chrome\Application\chrome.exe')
$ErrorActionPreference = 'Stop'
$previewRoot = Join-Path ([IO.Path]::GetTempPath()) ('sfatsa-s03-visual-' + [Guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $previewRoot | Out-Null
$previousPreview = $env:SFATSA_UI_PREVIEW_DIR
$chromeProcess = $null
try {
    $env:SFATSA_UI_PREVIEW_DIR = $previewRoot
    & $Php (Join-Path $PSScriptRoot 'sprint03-vistas.php')
    if ($LASTEXITCODE -ne 0) { throw 'Falló la exportación de vistas ficticias.' }
    $profilePath = Join-Path $previewRoot 'perfil-chrome'
    $chromeProcess = Start-Process -FilePath $Chrome -ArgumentList @('--headless=new', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--remote-debugging-address=127.0.0.1', '--remote-debugging-port=0', ('--user-data-dir="' + $profilePath + '"'), 'about:blank') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $previewRoot 'chrome-out.log') -RedirectStandardError (Join-Path $previewRoot 'chrome-error.log')
    $portPath = Join-Path $profilePath 'DevToolsActivePort'
    for ($attempt = 0; $attempt -lt 80 -and !(Test-Path -LiteralPath $portPath); $attempt++) { Start-Sleep -Milliseconds 100 }
    if (!(Test-Path -LiteralPath $portPath)) { throw 'Chrome no publicó su puerto local de diagnóstico.' }
    $debugPort = [int](Get-Content -LiteralPath $portPath -TotalCount 1)
    & node (Join-Path $PSScriptRoot 'sprint03-navegador.js') $previewRoot $debugPort
    if ($LASTEXITCODE -ne 0) { throw ('Falló la revisión visual. Evidencia: ' + $previewRoot) }
    Write-Output ('Evidencia visual conservada en: ' + $previewRoot)
} finally {
    $env:SFATSA_UI_PREVIEW_DIR = $previousPreview
    if ($null -ne $chromeProcess -and !$chromeProcess.HasExited) { Stop-Process -Id $chromeProcess.Id -ErrorAction SilentlyContinue }
}
