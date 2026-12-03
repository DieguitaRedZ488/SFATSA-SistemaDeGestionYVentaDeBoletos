param(
    [Parameter(Mandatory=$true)][string]$Respaldo,
    [switch]$AplicarLocal,
    [string]$ConexionPrivada='',
    [string]$MariaDbBin='C:\Program Files\MariaDB 12.0\bin',
    [string]$Php='C:\xampp\php\php.exe'
)
$ErrorActionPreference='Stop'
$s04Id=[guid]::NewGuid().ToString('N')
$s04Root=Join-Path ([IO.Path]::GetTempPath()) ('sfatsa-demo-restore-'+$s04Id)
$s04Data=Join-Path $s04Root 'data'
$s04Pipe='SFATSA_DEMO_'+$s04Id
$s04Server=$null
function Assert-Sprint04Identity {
    $identity=& (Join-Path $MariaDbBin 'mariadb.exe') --no-defaults --protocol=PIPE ('--socket='+$s04Pipe) -u root --batch --skip-column-names '--execute=SELECT @@socket,@@skip_networking,@@port,@@datadir'
    if($LASTEXITCODE -ne 0){throw 'No se verificó la identidad aislada.'}
    $parts=([string]$identity) -split "`t"
    if($parts.Count -ne 4 -or $parts[0] -ne $s04Pipe -or $parts[1] -ne '1' -or $parts[2] -ne '0' -or [IO.Path]::GetFullPath($parts[3].Replace('\\','\').TrimEnd('\','/')) -ne [IO.Path]::GetFullPath($s04Data)){throw 'Instancia no autorizada.'}
}
try {
    New-Item -ItemType Directory -Path $s04Root | Out-Null
    $sid=[Security.Principal.WindowsIdentity]::GetCurrent().User.Value
    & icacls.exe $s04Root /inheritance:r /grant:r ('*'+$sid+':(OI)(CI)F') '*S-1-5-18:(OI)(CI)F' | Out-Null
    if($LASTEXITCODE -ne 0){throw 'No se protegió el temporal.'}
    Set-Content -LiteralPath (Join-Path $s04Root 'identidad.txt') -Value $s04Id
    & (Join-Path $MariaDbBin 'mariadb-install-db.exe') ('--datadir='+$s04Data) --skip-networking ('--socket='+$s04Pipe) --silent *> (Join-Path $s04Root 'instalacion.txt')
    if($LASTEXITCODE -ne 0){throw 'Falló la inicialización aislada.'}
    $serverArgs=@('--no-defaults',('--datadir="'+$s04Data+'"'),'--skip-networking','--enable-named-pipe',('--socket='+$s04Pipe),'--skip-log-bin','--innodb-buffer-pool-size=32M','--console')
    $s04Server=Start-Process -FilePath (Join-Path $MariaDbBin 'mariadbd.exe') -ArgumentList $serverArgs -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $s04Root 'server-out.txt') -RedirectStandardError (Join-Path $s04Root 'server-err.txt')
    $ready=$false
    for($i=0;$i -lt 60;$i++){
        if($s04Server.HasExited){throw 'La instancia no inició.'}
        if((Get-Content -LiteralPath (Join-Path $s04Root 'server-err.txt') -Raw) -match 'ready for connections'){$ready=$true;break}
        Start-Sleep -Milliseconds 200
    }
    if(-not $ready){throw 'La instancia no respondió.'}
    Assert-Sprint04Identity
    $import=Start-Process -FilePath (Join-Path $MariaDbBin 'mariadb.exe') -ArgumentList @('--no-defaults','--protocol=PIPE',('--socket='+$s04Pipe),'-u','root','--binary-mode') -WindowStyle Hidden -PassThru -Wait -RedirectStandardInput (Join-Path $Respaldo 'sfatza-pre-demo.sql') -RedirectStandardOutput (Join-Path $s04Root 'import-out.txt') -RedirectStandardError (Join-Path $s04Root 'import-err.txt')
    if($import.ExitCode -ne 0){throw 'Falló la restauración.'}
    Assert-Sprint04Identity
    $cfg=@{id=$s04Id;pipe=$s04Pipe;datadir=$s04Data}|ConvertTo-Json -Compress
    $cfg | & $Php (Join-Path $PSScriptRoot 'sprint04-migrar.php') --ensayar $Respaldo
    if($LASTEXITCODE -ne 0){throw 'Falló el ensayo de migraciones.'}
    $testOutput=$cfg | & $Php (Join-Path $PSScriptRoot '../tests/sprint04-mariadb.php')
    $testExit=$LASTEXITCODE
    $testOutput | Write-Output
    if($testExit -ne 0){throw 'Fallaron las pruebas funcionales aisladas.'}
    $testOutput | Set-Content -LiteralPath (Join-Path $Respaldo 'sprint04-pruebas.json')
    if($AplicarLocal){
        $migrationArgs=@((Join-Path $PSScriptRoot 'sprint04-migrar.php'),'--aplicar-local',$Respaldo)
        if($ConexionPrivada -ne ''){$migrationArgs+=('--conexion-privada='+$ConexionPrivada)}
        & $Php @migrationArgs
        if($LASTEXITCODE -ne 0){throw 'La migración local se detuvo. Revise el estado; no repetir a ciegas.'}
    }
} finally {
    if($null -ne $s04Server -and -not $s04Server.HasExited){
        Assert-Sprint04Identity
        & (Join-Path $MariaDbBin 'mariadb.exe') --no-defaults --protocol=PIPE ('--socket='+$s04Pipe) -u root --execute=SHUTDOWN
        if($LASTEXITCODE -ne 0 -or -not $s04Server.WaitForExit(10000)){throw 'No se confirmó el apagado; temporal conservado.'}
    }
    # Keep private evidence for review; no recursive deletion or business-data cleanup.
    Write-Output ('Evidencia aislada: '+$s04Root)
    Write-Output ('Respaldo privado: '+$Respaldo)
}
