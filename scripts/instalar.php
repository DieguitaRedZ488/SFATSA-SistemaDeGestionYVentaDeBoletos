<?php
declare(strict_types=1);
// Portable, explicit CLI installation. Does not create databases or modify .env.
ini_set('display_errors','0');ini_set('log_errors','0');ini_set('zend.exception_ignore_args','1');
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/config/Environment.php';
require_once dirname(__DIR__).'/app/Repositories/ConnectionFactory.php';
require_once dirname(__DIR__).'/app/Console/InstaladorEsquema.php';
try{
    if(!in_array(count($argv),[3,4],true)||$argv[1]!=='--aplicar'||!str_starts_with($argv[2],'--base=')){throw new RuntimeException('Uso: php scripts/instalar.php --aplicar --base=NOMBRE_CONFIGURADO. Requiere .env con una cuenta de instalación y una base vacía.');}
    $archivoEnv=dirname(__DIR__).'/.env';
    if(isset($argv[3])){if(!str_starts_with($argv[3],'--conexion-privada=')){throw new RuntimeException('Argumento no permitido.');}$archivoEnv=substr($argv[3],strlen('--conexion-privada='));if(!is_file($archivoEnv)){throw new RuntimeException('Conexión privada no disponible.');}}
    $validar=require dirname(__DIR__).'/config/database.php';$cfg=$validar(new SFATSA\Config\Environment($archivoEnv));
    if(substr($argv[2],7)!==$cfg['database']){throw new RuntimeException('La base solicitada no coincide con la configuración.');}
    $db=(new SFATSA\Repositories\ConnectionFactory($cfg))->create();
    SFATSA\Console\InstaladorEsquema::instalar($db,dirname(__DIR__).'/database/install.sql');
    echo "Esquema instalado sin usuarios ni datos operativos. Use después una cuenta web con privilegios mínimos.\n";
}catch(Throwable $e){fwrite(STDERR,$e instanceof PDOException?'La instalación SQL se detuvo. No repita ni elimine tablas sin inspeccionar su estado.':($e instanceof RuntimeException?$e->getMessage():'No se pudo instalar el esquema.'));exit(1);}
