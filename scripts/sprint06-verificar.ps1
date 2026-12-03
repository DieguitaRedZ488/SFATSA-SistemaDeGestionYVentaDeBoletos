param(
    [Parameter(Mandatory=$true)][string]$Respaldo,
    [switch]$AplicarLocal,
    [ValidateSet('SprintVI','SprintV')][string]$Suite='SprintVI',
    [string]$MariaDbBin='C:\Program Files\MariaDB 12.0\bin',
    [string]$Php='C:\xampp\php\php.exe'
)
$ErrorActionPreference='Stop'
$s06Id=[guid]::NewGuid().ToString('N')
$s06Root=Join-Path ([IO.Path]::GetTempPath()) ('sfatsa-demo-restore-'+$s06Id)
$s06Data=Join-Path $s06Root 'data'
$s06Pipe='SFATSA_DEMO_'+$s06Id
$s06Server=$null
function Assert-Sprint06Identity {
    $identity=& (Join-Path $MariaDbBin 'mariadb.exe') --no-defaults --protocol=PIPE ('--socket='+$s06Pipe) -u root --batch --skip-column-names '--execute=SELECT @@socket,@@skip_networking,@@port,@@datadir'
    if($LASTEXITCODE -ne 0){throw 'No se verificó la identidad aislada.'}
    $parts=([string]$identity) -split "`t"
    if($parts.Count -ne 4 -or $parts[0] -ne $s06Pipe -or $parts[1] -ne '1' -or $parts[2] -ne '0' -or [IO.Path]::GetFullPath($parts[3].Replace('\\','\').TrimEnd('\','/')) -ne [IO.Path]::GetFullPath($s06Data)){throw 'Instancia no autorizada.'}
}
try {
    New-Item -ItemType Directory -Path $s06Root | Out-Null
    $sid=[Security.Principal.WindowsIdentity]::GetCurrent().User.Value
    & icacls.exe $s06Root /inheritance:r /grant:r ('*'+$sid+':(OI)(CI)F') '*S-1-5-18:(OI)(CI)F' | Out-Null
    if($LASTEXITCODE -ne 0){throw 'No se protegió el temporal.'}
    Set-Content -LiteralPath (Join-Path $s06Root 'identidad.txt') -Value $s06Id
    & (Join-Path $MariaDbBin 'mariadb-install-db.exe') ('--datadir='+$s06Data) --skip-networking ('--socket='+$s06Pipe) --silent *> (Join-Path $s06Root 'instalacion.txt')
    if($LASTEXITCODE -ne 0){throw 'Falló la inicialización aislada.'}
    $serverArgs=@('--no-defaults',('--datadir="'+$s06Data+'"'),'--skip-networking','--enable-named-pipe',('--socket='+$s06Pipe),'--skip-log-bin','--innodb-buffer-pool-size=32M','--console')
    $s06Server=Start-Process -FilePath (Join-Path $MariaDbBin 'mariadbd.exe') -ArgumentList $serverArgs -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $s06Root 'server-out.txt') -RedirectStandardError (Join-Path $s06Root 'server-err.txt')
    $ready=$false
    for($i=0;$i -lt 60;$i++){
        if($s06Server.HasExited){throw 'La instancia no inició.'}
        if((Get-Content -LiteralPath (Join-Path $s06Root 'server-err.txt') -Raw) -match 'ready for connections'){$ready=$true;break}
        Start-Sleep -Milliseconds 200
    }
    if(-not $ready){throw 'La instancia no respondió.'}
    Assert-Sprint06Identity
    $import=Start-Process -FilePath (Join-Path $MariaDbBin 'mariadb.exe') -ArgumentList @('--no-defaults','--protocol=PIPE',('--socket='+$s06Pipe),'-u','root','--binary-mode') -WindowStyle Hidden -PassThru -Wait -RedirectStandardInput (Join-Path $Respaldo 'sfatza-pre-sprint06.sql') -RedirectStandardOutput (Join-Path $s06Root 'import-out.txt') -RedirectStandardError (Join-Path $s06Root 'import-err.txt')
    if($import.ExitCode -ne 0){throw 'Falló la restauración.'}
    Assert-Sprint06Identity
    $cfg=@{id=$s06Id;pipe=$s06Pipe;datadir=$s06Data}|ConvertTo-Json -Compress
    $cfg | & $Php (Join-Path $PSScriptRoot 'sprint06-migrar.php') --ensayar $Respaldo
    if($LASTEXITCODE -ne 0){throw 'Falló el ensayo de migraciones.'}
    $testFile=if($Suite -eq 'SprintV'){'../tests/sprint05-mariadb.php'}else{'../tests/sprint06-mariadb.php'}
    $testOutput=$cfg | & $Php (Join-Path $PSScriptRoot $testFile)
    $testExit=$LASTEXITCODE
    $testOutput | Write-Output
    if($testExit -ne 0){throw 'Fallaron las pruebas funcionales aisladas.'}
    $receiptFile=if($Suite -eq 'SprintV'){'regresion05-sobre06.json'}else{'pruebas06.json'}
    $testOutput | Set-Content -LiteralPath (Join-Path $Respaldo $receiptFile)
    if($AplicarLocal){
        $migrationArgs=@((Join-Path $PSScriptRoot 'sprint06-migrar.php'),'--aplicar-local',$Respaldo)
        & $Php @migrationArgs
        if($LASTEXITCODE -ne 0){throw 'La migración local se detuvo. Revise el estado; no repetir a ciegas.'}
    }
} finally {
    if($null -ne $s06Server -and -not $s06Server.HasExited){
        Assert-Sprint06Identity
        & (Join-Path $MariaDbBin 'mariadb.exe') --no-defaults --protocol=PIPE ('--socket='+$s06Pipe) -u root --execute=SHUTDOWN
        if($LASTEXITCODE -ne 0 -or -not $s06Server.WaitForExit(10000)){throw 'No se confirmó el apagado; temporal conservado.'}
    }
    # Keep private evidence for review; no recursive deletion or business-data cleanup.
    Write-Output ('Evidencia aislada: '+$s06Root)
    Write-Output ('Respaldo privado: '+$Respaldo)
}
