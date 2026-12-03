<?php
declare(strict_types=1);
// Renderiza casos vacíos sin modificar ni seleccionar otra base de datos.
ini_set('display_errors','0');ini_set('zend.exception_ignore_args','1');
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/scripts/sprint06-migrar.php';
require_once dirname(__DIR__).'/app/bootstrap-web.php';
try{
 $dir=directorioPrivadoDemo($argv[1]??'');$out=$dir.'/revision-visual';if(!is_dir($out)){mkdir($out);}
 SFATSA\Config\Aplicacion::configurar(new SFATSA\Config\Environment(dirname(__DIR__).'/.env'));
 $vista=new SFATSA\Http\Vista();
 foreach(['plantillas'=>['ADMINISTRADOR',['plantillas'=>[],'exito'=>'']],'ventas'=>['CAJERO',['viajes'=>[],'recientes'=>[],'venta'=>null,'pagina'=>1]]]as$name=>[$rol,$datos]){
  $usuario=new SFATSA\Models\UsuarioAutenticado(1,'DEMO','VACÍO','demo_visual',$rol);
  file_put_contents($out.'/'.$name.'-vacio.html',$vista->renderizar($name.'/listado',$datos+['usuario'=>$usuario,'tokenCsrf'=>'solo-fixture-no-sesion','token'=>'solo-fixture-no-sesion']));
 }
 echo "Dos vistas vacías renderizadas sin conexión a BD.\n";
}catch(Throwable){fwrite(STDERR,"No se pudieron renderizar las vistas vacías.\n");exit(1);}
