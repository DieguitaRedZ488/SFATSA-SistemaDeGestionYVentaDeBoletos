param(
    [switch]$Aplicar,
    [switch]$SoloEnsayo,
    [switch]$RespaldoSoloTablas,
    [ValidateRange(1, 2147483647)][int]$Actor = 1,
    [string]$MariaDbBin = 'C:\Program Files\MariaDB 12.0\bin',
    [string]$Php = 'C:\xampp\php\php.exe'
)
$ErrorActionPreference = 'Stop'
$demoScript = Join-Path $PSScriptRoot 'datos-demostracion-sprint03.php'
if (-not $Aplicar) {
    & $Php $demoScript --plan
    exit $LASTEXITCODE
}

# El opt-in realiza: respaldo privado -> restauración sin TCP -> ensayo doble -> carga.
# No copia secretos a argumentos, historial, repositorio, public ni salida de consola.
$demoId = [guid]::NewGuid().ToString('N')
$demoPrivate = Join-Path $env:LOCALAPPDATA ('SFATSA\respaldos\sprint03-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '-' + $demoId)
$demoTemp = Join-Path ([IO.Path]::GetTempPath()) ('sfatsa-demo-restore-' + $demoId)
$demoData = Join-Path $demoTemp 'data'
$demoPipe = 'SFATSA_DEMO_' + $demoId
$demoServer = $null
$demoExit = 1

function Set-DemoPrivateDirectory([string]$Directory) {
    New-Item -ItemType Directory -Path $Directory -Force | Out-Null
    $demoSid = [Security.Principal.WindowsIdentity]::GetCurrent().User.Value
    & icacls.exe $Directory /inheritance:r /grant:r ('*' + $demoSid + ':(OI)(CI)F') '*S-1-5-18:(OI)(CI)F' | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo restringir la ACL; no se crea el respaldo.' }
    $demoAcl = Get-Acl -LiteralPath $Directory
    if (-not $demoAcl.AreAccessRulesProtected) { throw 'La ACL sigue heredando permisos; se detuvo el proceso.' }
    foreach ($demoRule in $demoAcl.Access) {
        $demoRuleSid = $demoRule.IdentityReference.Translate([Security.Principal.SecurityIdentifier]).Value
        if ($demoRule.AccessControlType -eq 'Allow' -and $demoRuleSid -notin @($demoSid, 'S-1-5-18')) {
            throw 'La ACL contiene otro acceso permitido; no se crea el respaldo.'
        }
    }
}

function Test-DemoServerIdentity {
    $demoIdentity = & (Join-Path $MariaDbBin 'mariadb.exe') --no-defaults --protocol=PIPE ('--socket=' + $demoPipe) -u root --batch --skip-column-names '--execute=SELECT @@socket,@@skip_networking,@@port,@@datadir'
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo consultar la identidad de la instancia aislada.' }
    $demoFields = ([string]$demoIdentity) -split "`t"
    # El cliente batch representa las barras invertidas como dobles.
    $demoActualData = if ($demoFields.Count -eq 4) { $demoFields[3].Replace('\\', '\').TrimEnd('\', '/') } else { '' }
    if ($demoFields.Count -ne 4 -or $demoFields[0] -ne $demoPipe -or $demoFields[1] -ne '1' -or $demoFields[2] -ne '0' -or
        [IO.Path]::GetFullPath($demoActualData) -ne [IO.Path]::GetFullPath($demoData).TrimEnd('\', '/')) {
        throw 'El servidor no coincide con el pipe, datadir y aislamiento esperados.'
    }
}

try {
    Set-DemoPrivateDirectory $demoPrivate
    $demoBackupArgs = @(('--respaldar=' + $demoPrivate), ('--mariadb-bin=' + $MariaDbBin))
    if ($RespaldoSoloTablas) { $demoBackupArgs += '--solo-tablas' }
    & $Php $demoScript @demoBackupArgs
    if ($LASTEXITCODE -ne 0) { throw 'El respaldo no terminó; no se insertaron datos de demostración.' }

    Set-DemoPrivateDirectory $demoTemp
    Set-Content -LiteralPath (Join-Path $demoTemp 'identidad.txt') -Value $demoId
    & (Join-Path $MariaDbBin 'mariadb-install-db.exe') ('--datadir=' + $demoData) --skip-networking ('--socket=' + $demoPipe) --silent *> (Join-Path $demoTemp 'instalacion.txt')
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo inicializar la instancia de restauración.' }
    $demoArgs = @('--no-defaults', ('--datadir="' + $demoData + '"'), '--skip-networking', '--enable-named-pipe',
        ('--socket=' + $demoPipe), '--skip-log-bin', '--innodb-buffer-pool-size=32M', '--console')
    $demoServer = Start-Process -FilePath (Join-Path $MariaDbBin 'mariadbd.exe') -ArgumentList $demoArgs -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput (Join-Path $demoTemp 'servidor-salida.txt') -RedirectStandardError (Join-Path $demoTemp 'servidor-error.txt')
    $demoReady = $false
    for ($demoAttempt = 0; $demoAttempt -lt 40; $demoAttempt++) {
        if ($demoServer.HasExited) { throw 'El servidor de restauración no inició.' }
        if ((Get-Content -LiteralPath (Join-Path $demoTemp 'servidor-error.txt') -Raw) -match 'ready for connections') { $demoReady = $true; break }
        Start-Sleep -Milliseconds 250
    }
    if (-not $demoReady) { throw 'La instancia de restauración no respondió.' }
    Test-DemoServerIdentity
    $demoImport = Start-Process -FilePath (Join-Path $MariaDbBin 'mariadb.exe') `
        -ArgumentList @('--no-defaults', '--protocol=PIPE', ('--socket=' + $demoPipe), '-u', 'root', '--binary-mode') `
        -WindowStyle Hidden -PassThru -Wait -RedirectStandardInput (Join-Path $demoPrivate 'sfatza-pre-demo.sql') `
        -RedirectStandardOutput (Join-Path $demoTemp 'restauracion-salida.txt') -RedirectStandardError (Join-Path $demoTemp 'restauracion-error.txt')
    if ($demoImport.ExitCode -ne 0) { throw 'El respaldo no pudo restaurarse; no se insertaron datos operativos.' }
    Test-DemoServerIdentity
    $demoConfig = @{ id = $demoId; pipe = $demoPipe; datadir = $demoData } | ConvertTo-Json -Compress
    $demoConfig | & $Php $demoScript ('--verificar-restauracion=' + $demoPrivate) ('--actor=' + $Actor)
    if ($LASTEXITCODE -ne 0) { throw 'La restauración o el ensayo idempotente falló; no se insertaron datos operativos.' }

    if ($SoloEnsayo) {
        Write-Output 'Respaldo restaurado y carga ensayada; la base operativa permanece sin escrituras.'
        $demoExit = 0
    } else {
        & $Php $demoScript ('--aplicar=' + $demoPrivate) ('--actor=' + $Actor)
        $demoExit = $LASTEXITCODE
        if ($demoExit -ne 0) { throw 'La carga fue rechazada o no pudo confirmarse; consultar el plan antes de repetir.' }
    }
} catch {
    # El texto no incorpora excepciones nativas que puedan incluir SQL o datos privados.
    Write-Error 'Se detuvo la carga controlada. Revise el respaldo y diagnóstico privados; no amplíe permisos ni repita operaciones sin revisar el plan.' -ErrorAction Continue
    $demoExit = 1
} finally {
    if ($null -ne $demoServer -and -not $demoServer.HasExited) {
        Test-DemoServerIdentity
        & (Join-Path $MariaDbBin 'mariadb.exe') --no-defaults --protocol=PIPE ('--socket=' + $demoPipe) -u root --execute=SHUTDOWN
        if ($LASTEXITCODE -ne 0 -or -not $demoServer.WaitForExit(10000)) { throw 'No se confirmó el apagado aislado; se conserva el temporal privado.' }
    }
    if (Test-Path -LiteralPath $demoTemp) {
        $demoResolved = (Resolve-Path -LiteralPath $demoTemp).Path
        $demoExpected = [IO.Path]::GetFullPath((Join-Path ([IO.Path]::GetTempPath()) ('sfatsa-demo-restore-' + $demoId)))
        if ($demoResolved -ne $demoExpected -or (Get-Content -LiteralPath (Join-Path $demoResolved 'identidad.txt') -Raw).Trim() -ne $demoId) {
            throw 'No se confirmó la identidad del temporal; se conserva sin eliminar.'
        }
        Remove-Item -LiteralPath $demoResolved -Recurse -Force
    }
    Write-Output ('Respaldo privado conservado: ' + $demoPrivate)
}
exit $demoExit
