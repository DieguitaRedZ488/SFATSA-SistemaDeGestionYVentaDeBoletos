<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/config/Environment.php';
require_once dirname(__DIR__).'/config/Aplicacion.php';
require_once dirname(__DIR__).'/app/Http/Respuesta.php';
use SFATSA\Config\{Environment,Aplicacion};
$n=0;$tmp=tempnam(sys_get_temp_dir(),'sfatsa-config-');
$assert=function($c,$nombre)use(&$n){if(!$c){throw new RuntimeException($nombre);}$n++;};
$env=function(array $v)use($tmp){file_put_contents($tmp,implode("\n",array_map(fn($k,$x)=>$k.'='.$x,array_keys($v),$v)));return new Environment($tmp);};
$fail=function(callable $f,$nombre)use($assert){$rechazo=false;try{$f();}catch(RuntimeException|InvalidArgumentException){$rechazo=true;}$assert($rechazo,$nombre);};
try{
    $validador=require dirname(__DIR__).'/config/database.php';
    $base=['DB_USERNAME'=>'ensayo_app','DB_PASSWORD'=>'valor-ficticio-no-es-credencial'];
    foreach(['127.0.0.1','localhost','db.proveedor.example','::1']as$host){$c=$validador($env($base+['DB_HOST'=>$host,'DB_DATABASE'=>'cuenta_sfatsa']));$assert($c['host']===$host&&$c['database']==='cuenta_sfatsa','host configurable');}
    foreach(['bad;dbname=otra','x y']as$host){$fail(fn()=>$validador($env($base+['DB_HOST'=>$host])),'host malicioso');}
    $prevHost=getenv('DB_HOST');try{putenv("DB_HOST=host\n");$fail(fn()=>$validador($env($base)),'control en host del proceso');}finally{$prevHost===false?putenv('DB_HOST'):putenv('DB_HOST='.$prevHost);}
    $fail(fn()=>$validador($env(array_replace($base,['DB_USERNAME'=>'root']))),'cuenta web sin root');
    $fail(fn()=>$validador($env($base+['DB_PORT'=>'65536'])),'puerto inválido');
    $fail(fn()=>$validador($env($base+['DB_DATABASE'=>'db;otra'])),'database inválida');
    $fail(fn()=>$validador($env($base+['DB_SSL_CA'=>'/certificado/inexistente'])),'CA inexistente');
    Aplicacion::configurar($env(['APP_URL'=>'']));$assert(Aplicacion::url('/?ruta=viajes')==='/?ruta=viajes','local conservado');
    Aplicacion::configurar($env(['APP_URL'=>'https://sfatsa.example/sistema/']));
    $assert(Aplicacion::url('/?ruta=viajes')==='https://sfatsa.example/sistema/?ruta=viajes','URL canónica');
    $assert(Aplicacion::https()&&Aplicacion::basePath()==='/sistema/','HTTPS y cookie subdirectorio');
    $html=Aplicacion::html('<a href="/?ruta=viajes">Viajes</a><script src="/assets/a.js"></script><a href="https://otro.example/">Otro</a><form action="/"></form>');
    $assert(str_contains($html,'href="https://sfatsa.example/sistema/?ruta=viajes"')&&str_contains($html,'src="https://sfatsa.example/sistema/assets/a.js"')&&str_contains($html,'href="https://otro.example/"'),'links recursos y formularios');
    $assert(SFATSA\Http\Respuesta::redirigir('/?ruta=plantillas')->cabeceras['Location']==='https://sfatsa.example/sistema/?ruta=plantillas','redirección configurable');
    foreach(['javascript:alert(1)','https://u:p@sfatsa.example','https://sfatsa.example/?x=1','https://sfatsa.example/#a','https://sfatsa.example/../x']as$url){$fail(fn()=>Aplicacion::configurar($env(['APP_URL'=>$url])),'APP_URL inválida');}
    $fail(fn()=>Aplicacion::url('//externo.example'),'ruta relativa a otro dominio');
    Aplicacion::configurar(new Environment());
    echo "Configuración portable: $n comprobaciones aprobadas; sin conexiones a servidores remotos.\n";
}finally{if(is_file($tmp)){unlink($tmp);}}
