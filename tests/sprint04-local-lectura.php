<?php
declare(strict_types=1);
// Representative integration reads only. No real login, POST, fixture or session writes.
ini_set('display_errors','0');ini_set('log_errors','0');
require_once dirname(__DIR__).'/app/bootstrap-web.php';
try{
    $v=require dirname(__DIR__).'/config/database.php';$cfg=$v(new SFATSA\Config\Environment(dirname(__DIR__).'/.env'));
    if($cfg['host']!=='127.0.0.1'||$cfg['port']!==3306||$cfg['database']!=='sfatza'){throw new RuntimeException('Solo se admite la instancia local.');}
    $db=(new SFATSA\Repositories\ConnectionFactory($cfg))->create();$db->exec('START TRANSACTION READ ONLY');
    $usuarios=new SFATSA\Repositories\PdoGestionUsuarioRepository($db);$p=new SFATSA\Repositories\PdoPlantillaRepository($db);$vr=new SFATSA\Repositories\PdoViajeRepository($db);$op=new SFATSA\Services\OperacionSprint03Service($usuarios);$r=new SFATSA\Services\RelojOperacion();
    $viajes=new SFATSA\Services\ViajeService($vr,new SFATSA\Repositories\PdoCatalogoOperacionRepository($db),$op,$r,$p);$plantillas=new SFATSA\Services\PlantillaService($p,$op,$r);$disponibilidad=new SFATSA\Services\DisponibilidadService($vr,new SFATSA\Repositories\PdoDisponibilidadRepository($db));
    $store=new class implements SFATSA\Security\SessionStore {private array $d=[];public function obtener(string $c):mixed{return $this->d[$c]??null;}public function guardar(string $c,mixed $v):void{$this->d[$c]=$v;}public function quitar(string $c):void{unset($this->d[$c]);}public function limpiar():void{$this->d=[];}public function regenerar():void{}public function destruir():void{}};
    $csrf=new SFATSA\Services\CsrfService($store);$vista=new SFATSA\Http\Vista();$auth=new SFATSA\Services\AutorizacionService();$n=0;
    foreach(['ADMINISTRADOR','CHECADORA','CAJERO']as$rol){
        $st=$db->prepare('SELECT u.id_usuario FROM usuario u JOIN rol r USING(id_rol) WHERE u.activo=1 AND r.nombre=? LIMIT 1');$st->execute([$rol]);$id=(int)$st->fetchColumn();if(!$id){continue;}
        $actor=new SFATSA\Models\UsuarioAutenticado($id,'INTEGRACIÓN','LECTURA','lectura',$rol);
        $vc=new SFATSA\Controllers\ViajeController(fn()=>$actor,fn()=>$viajes,$csrf,$store,$vista,$auth,fn()=>$disponibilidad);
        $respuestas=[$vc->listar()];if($rol!=='CAJERO'){$respuestas[]=$vc->listar(['vista'=>'historial']);$respuestas[]=$vc->nuevo();$respuestas[]=$vc->detalle(['id'=>1]);}
        if($rol==='ADMINISTRADOR'){$pc=new SFATSA\Controllers\PlantillaController(fn()=>$actor,fn()=>$plantillas,$csrf,$store,$vista,$auth);$respuestas[]=$pc->listar();$respuestas[]=$pc->nuevo();}
        foreach($respuestas as$response){if($response->estado!==200||!str_contains($response->cuerpo,'<main')){throw new RuntimeException('Una consulta no pudo renderizarse.');}$n++;}
    }
    $vehiculos=new SFATSA\Services\VehiculoService(new SFATSA\Repositories\PdoVehiculoRepository($db),new SFATSA\Services\OperacionAdministrativaService($usuarios),$p);
    if(count($vehiculos->listar()['vehiculos'])!==17){throw new RuntimeException('Revisar recuento de vehículos.');}$n++;
    $db->rollBack();echo "Integración local READ ONLY: $n consultas/renderizados aprobados. Sin POST, login real ni escrituras.\n";
}catch(Throwable){if(isset($db)&&$db->inTransaction()){$db->rollBack();}fwrite(STDERR,"La integración local de lectura requiere revisión.\n");exit(1);}
