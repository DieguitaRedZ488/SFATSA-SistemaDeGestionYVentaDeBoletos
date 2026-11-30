param([string]$MariaDbBin = 'C:\Program Files\MariaDB 12.0\bin', [string]$Php = 'C:\xampp\php\php.exe')
$ErrorActionPreference = 'Stop'
$demoTestId = [guid]::NewGuid().ToString('N')
$demoTestRoot = Join-Path ([IO.Path]::GetTempPath()) ('sfatsa-demo-restore-' + $demoTestId)
$demoTestData = Join-Path $demoTestRoot 'data'
$demoTestPipe = 'SFATSA_DEMO_' + $demoTestId
$demoTestServer = $null
$demoTestExit = 1
function Test-DemoTestIdentity {
    $demoTestIdentity = & (Join-Path $MariaDbBin 'mariadb.exe') --no-defaults --protocol=PIPE ('--socket=' + $demoTestPipe) -u root --batch --skip-column-names '--execute=SELECT @@socket,@@skip_networking,@@port'
    if ($LASTEXITCODE -ne 0 -or $demoTestIdentity -ne ($demoTestPipe + "`t1`t0")) { throw 'La instancia de prueba no coincide con su identidad.' }
}
try {
    New-Item -ItemType Directory -Path $demoTestRoot | Out-Null
    Set-Content -LiteralPath (Join-Path $demoTestRoot 'identidad.txt') -Value $demoTestId
    & (Join-Path $MariaDbBin 'mariadb-install-db.exe') ('--datadir=' + $demoTestData) --skip-networking ('--socket=' + $demoTestPipe) --silent
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo inicializar la prueba aislada.' }
    $demoTestArgs = @('--no-defaults', ('--datadir="' + $demoTestData + '"'), '--skip-networking', '--enable-named-pipe',
        ('--socket=' + $demoTestPipe), '--skip-log-bin', '--innodb-buffer-pool-size=32M', '--console')
    $demoTestServer = Start-Process -FilePath (Join-Path $MariaDbBin 'mariadbd.exe') -ArgumentList $demoTestArgs -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput (Join-Path $demoTestRoot 'servidor-salida.txt') -RedirectStandardError (Join-Path $demoTestRoot 'servidor-error.txt')
    $demoTestReady = $false
    for ($demoTestAttempt = 0; $demoTestAttempt -lt 40; $demoTestAttempt++) {
        if ($demoTestServer.HasExited) { throw 'La instancia aislada no inició.' }
        if ((Get-Content -LiteralPath (Join-Path $demoTestRoot 'servidor-error.txt') -Raw) -match 'ready for connections') { $demoTestReady = $true; break }
        Start-Sleep -Milliseconds 250
    }
    if (-not $demoTestReady) { throw 'La instancia aislada no respondió.' }
    Test-DemoTestIdentity
    @{ id = $demoTestId; pipe = $demoTestPipe; datadir = $demoTestData } | ConvertTo-Json -Compress | & $Php (Join-Path $PSScriptRoot 'datos-demostracion-sprint03.php')
    $demoTestExit = $LASTEXITCODE
} finally {
    if ($null -ne $demoTestServer -and -not $demoTestServer.HasExited) {
        Test-DemoTestIdentity
        & (Join-Path $MariaDbBin 'mariadb.exe') --no-defaults --protocol=PIPE ('--socket=' + $demoTestPipe) -u root --execute=SHUTDOWN
        if ($LASTEXITCODE -ne 0 -or -not $demoTestServer.WaitForExit(10000)) { throw 'No se confirmó el apagado; se conserva la prueba.' }
    }
    if (Test-Path -LiteralPath $demoTestRoot) {
        $demoTestResolved = (Resolve-Path -LiteralPath $demoTestRoot).Path
        $demoTestExpected = [IO.Path]::GetFullPath((Join-Path ([IO.Path]::GetTempPath()) ('sfatsa-demo-restore-' + $demoTestId)))
        if ($demoTestResolved -ne $demoTestExpected -or (Get-Content -LiteralPath (Join-Path $demoTestResolved 'identidad.txt') -Raw).Trim() -ne $demoTestId) { throw 'No se confirmó el temporal; se conserva sin eliminar.' }
        Remove-Item -LiteralPath $demoTestResolved -Recurse -Force
    }
}
exit $demoTestExit
