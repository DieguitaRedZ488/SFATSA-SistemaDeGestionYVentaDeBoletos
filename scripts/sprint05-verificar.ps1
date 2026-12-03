param(
    [Parameter(Mandatory=$true)][string]$Respaldo,
    [switch]$AplicarLocal,
    [string]$MariaDbBin='C:\Program Files\MariaDB 12.0\bin',
    [string]$Php='C:\xampp\php\php.exe'
)
$ErrorActionPreference='Stop'
$s05Id=[guid]::NewGuid().ToString('N')
$s05Root=Join-Path ([IO.Path]::GetTempPath()) ('sfatsa-demo-restore-'+$s05Id)
$s05Data=Join-Path $s05Root 'data'
$s05Pipe='SFATSA_DEMO_'+$s05Id
$s05Server=$null
function Assert-Sprint05Identity {
    $identity=& (Join-Path $MariaDbBin 'mariadb.exe') --no-defaults --protocol=PIPE ('--socket='+$s05Pipe) -u root --batch --skip-column-names '--execute=SELECT @@socket,@@skip_networking,@@port,@@datadir'
    if($LASTEXITCODE -ne 0){throw 'No se verificó la identidad aislada.'}
    $parts=([string]$identity) -split "`t"
    if($parts.Count -ne 4 -or $parts[0] -ne $s05Pipe -or $parts[1] -ne '1' -or $parts[2] -ne '0' -or [IO.Path]::GetFullPath($parts[3].Replace('\\','\').TrimEnd('\','/')) -ne [IO.Path]::GetFullPath($s05Data)){throw 'Instancia no autorizada.'}
}
try {
    New-Item -ItemType Directory -Path $s05Root | Out-Null
    $sid=[Security.Principal.WindowsIdentity]::GetCurrent().User.Value
    & icacls.exe $s05Root /inheritance:r /grant:r ('*'+$sid+':(OI)(CI)F') '*S-1-5-18:(OI)(CI)F' | Out-Null
    if($LASTEXITCODE -ne 0){throw 'No se protegió el temporal.'}
    Set-Content -LiteralPath (Join-Path $s05Root 'identidad.txt') -Value $s05Id
    & (Join-Path $MariaDbBin 'mariadb-install-db.exe') ('--datadir='+$s05Data) --skip-networking ('--socket='+$s05Pipe) --silent *> (Join-Path $s05Root 'instalacion.txt')
    if($LASTEXITCODE -ne 0){throw 'Falló la inicialización aislada.'}
    $serverArgs=@('--no-defaults',('--datadir="'+$s05Data+'"'),'--skip-networking','--enable-named-pipe',('--socket='+$s05Pipe),'--skip-log-bin','--innodb-buffer-pool-size=32M','--console')
    $s05Server=Start-Process -FilePath (Join-Path $MariaDbBin 'mariadbd.exe') -ArgumentList $serverArgs -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $s05Root 'server-out.txt') -RedirectStandardError (Join-Path $s05Root 'server-err.txt')
    $ready=$false
    for($i=0;$i -lt 60;$i++){
        if($s05Server.HasExited){throw 'La instancia no inició.'}
        if((Get-Content -LiteralPath (Join-Path $s05Root 'server-err.txt') -Raw) -match 'ready for connections'){$ready=$true;break}
        Start-Sleep -Milliseconds 200
    }
    if(-not $ready){throw 'La instancia no respondió.'}
    Assert-Sprint05Identity
    $import=Start-Process -FilePath (Join-Path $MariaDbBin 'mariadb.exe') -ArgumentList @('--no-defaults','--protocol=PIPE',('--socket='+$s05Pipe),'-u','root','--binary-mode') -WindowStyle Hidden -PassThru -Wait -RedirectStandardInput (Join-Path $Respaldo 'sfatza-pre-sprint05.sql') -RedirectStandardOutput (Join-Path $s05Root 'import-out.txt') -RedirectStandardError (Join-Path $s05Root 'import-err.txt')
    if($import.ExitCode -ne 0){throw 'Falló la restauración.'}
    Assert-Sprint05Identity
    $cfg=@{id=$s05Id;pipe=$s05Pipe;datadir=$s05Data}|ConvertTo-Json -Compress
    $cfg | & $Php (Join-Path $PSScriptRoot 'sprint05-migrar.php') --ensayar $Respaldo
    if($LASTEXITCODE -ne 0){throw 'Falló el ensayo de migraciones.'}
    $testOutput=$cfg | & $Php (Join-Path $PSScriptRoot '../tests/sprint05-mariadb.php')
    $testExit=$LASTEXITCODE
    $testOutput | Write-Output
    if($testExit -ne 0){throw 'Fallaron las pruebas funcionales aisladas.'}
    $testOutput | Set-Content -LiteralPath (Join-Path $Respaldo 'pruebas05.json')
    if($AplicarLocal){
        $migrationArgs=@((Join-Path $PSScriptRoot 'sprint05-migrar.php'),'--aplicar-local',$Respaldo)
        & $Php @migrationArgs
        if($LASTEXITCODE -ne 0){throw 'La migración local se detuvo. Revise el estado; no repetir a ciegas.'}
    }
} finally {
    if($null -ne $s05Server -and -not $s05Server.HasExited){
        Assert-Sprint05Identity
        & (Join-Path $MariaDbBin 'mariadb.exe') --no-defaults --protocol=PIPE ('--socket='+$s05Pipe) -u root --execute=SHUTDOWN
        if($LASTEXITCODE -ne 0 -or -not $s05Server.WaitForExit(10000)){throw 'No se confirmó el apagado; temporal conservado.'}
    }
    # Keep private evidence for review; no recursive deletion or business-data cleanup.
    Write-Output ('Evidencia aislada: '+$s05Root)
    Write-Output ('Respaldo privado: '+$Respaldo)
}
