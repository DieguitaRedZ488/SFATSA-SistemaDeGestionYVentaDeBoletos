<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/app/bootstrap-web.php';
require_once __DIR__.'/Support/GestionUsuariosFicticia.php';
require_once __DIR__.'/Support/OperacionFicticia.php';

use SFATSA\Services\{TarifaService,ViajeService,OperacionSprint03Service,RelojOperacion,ErrorGestionSprint03,AutorizacionService};
use SFATSA\Models\UsuarioAutenticado;

$checks=0;
$assert=static function(bool $ok)use(&$checks):void{if(!$ok){throw new RuntimeException('Comprobación fallida: '.debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,1)[0]['line']);}$checks++;};
$rechazo=static function(Closure $accion,int $estado)use($assert):void{try{$accion();}catch(ErrorGestionSprint03 $e){$assert($e->estado===$estado);return;}throw new RuntimeException('Faltó rechazo.');};
try{
    $usuarios=new GestionUsuariosFicticia();$catalogos=new CatalogosOperacionFicticios();$tarifas=new TarifasOperacionFicticias();$viajes=new ViajesOperacionFicticios();
    $momento='2026-11-30T23:45:00-06:00';$reloj=new RelojOperacion(static fn()=>new DateTimeImmutable($momento));
    $ops=new OperacionSprint03Service($usuarios);$t=new TarifaService($tarifas,$catalogos,$ops,$reloj);$v=new ViajeService($viajes,$catalogos,$ops,$reloj);
    $datos=['id_ruta'=>'1','id_origen_ruta_parada'=>'11','id_destino_ruta_parada'=>'12','importe'=>'23.5','fecha_inicial'=>'2026-11-30','fecha_final'=>'2026-12-10'];
    $id=$t->registrar(41,$datos+['id_tipo_servicio'=>'']);$f=$t->obtener($id);$assert($f['id_tipo_servicio']===1&&$f['importe']==='23.50');
    $assert($t->opciones()['hoy']==='2026-11-30');
    $rechazo(fn()=>$t->registrar(41,array_replace($datos,['fecha_inicial'=>'2026-11-29'])),422);
    $rechazo(fn()=>$t->registrar(41,$datos+['id_tipo_servicio'=>'2']),422);
    $rechazo(fn()=>$t->registrar(41,$datos+['id_tipo_servicio'=>[]]),422);
    foreach(['1e2','-23','0','23.501','23,50',' 23','100000000']as$importe){$rechazo(fn()=>$t->registrar(41,array_replace($datos,['importe'=>$importe])),422);}
    $rechazo(fn()=>$t->registrar(41,array_replace($datos,['id_origen_ruta_parada'=>12,'id_destino_ruta_parada'=>11])),422);
    $rechazo(fn()=>$t->registrar(41,array_replace($datos,['id_destino_ruta_parada'=>11])),422);
    $rechazo(fn()=>$t->registrar(41,array_replace($datos,['id_destino_ruta_parada'=>99])),422);
    $rechazo(fn()=>$t->registrar(41,$datos),409);
    $rechazo(fn()=>$t->registrar(41,array_replace($datos,['fecha_inicial'=>'2026-12-10','fecha_final'=>'2026-12-11'])),409);
    $segundo=$t->registrar(41,array_replace($datos,['fecha_inicial'=>'2026-12-11','fecha_final'=>'2026-12-11','importe'=>'23']));$assert($t->obtener($segundo)['importe']==='23.00');

    $original=$catalogos->paradas;
    foreach([
        [array_replace($original[0],['activo'=>0]),$original[1]],
        [$original[0],array_replace($original[1],['orden'=>3])],
        [$original[0],array_replace($original[1],['id_parada'=>1])],
        [...$original,['id_ruta_parada'=>13,'id_ruta'=>1,'id_parada'=>3,'orden'=>3,'activo'=>1,'nombre'=>'Extra']],
    ]as$invalido){
        $catalogos->paradas=$invalido;$assert($t->opciones()['rutas']===[]);
        $rechazo(fn()=>$t->registrar(41,array_replace($datos,['fecha_inicial'=>'2027-01-01','fecha_final'=>'2027-01-01'])),422);
        $rechazo(fn()=>$v->salir(41,['id_ruta'=>1,'id_vehiculo'=>1,'id_conductor'=>1]),422);
    }
    $catalogos->paradas=$original;
    $catalogos->tipos[1]['nombre']='PARADAS_CONTINUAS';$catalogos->rutas[1]['servicio']='PARADAS_CONTINUAS';
    $catalogos->paradas=[...$original,['id_ruta_parada'=>13,'id_ruta'=>1,'id_parada'=>3,'orden'=>3,'activo'=>1,'nombre'=>'Intermedia'],['id_ruta_parada'=>14,'id_ruta'=>1,'id_parada'=>4,'orden'=>4,'activo'=>1,'nombre'=>'Intermedia 2'],['id_ruta_parada'=>15,'id_ruta'=>1,'id_parada'=>5,'orden'=>5,'activo'=>1,'nombre'=>'Final']];
    $tramo=$t->registrar(41,array_replace($datos,['id_origen_ruta_parada'=>12,'id_destino_ruta_parada'=>14]));$assert($t->obtener($tramo)['id_destino_ruta_parada']===14);
    $catalogos->paradas[]=['id_ruta_parada'=>16,'id_ruta'=>1,'id_parada'=>6,'orden'=>6,'activo'=>1,'nombre'=>'Sobrante'];$assert($v->opciones()['rutas']===[]);
    $catalogos->paradas=$original;$catalogos->tipos[1]['nombre']='DIRECTO';$catalogos->rutas[1]['servicio']='DIRECTO';

    // La carga histórica de demostración es externa a registrar: editar conserva el inicio.
    $tarifas->filas[50]=array_replace($tarifas->filas[$id],['id_tarifa'=>50,'vigente_desde'=>'2026-10-01 08:12:34','vigente_hasta'=>'2026-10-10 23:59:59']);
    $hist=$t->obtener(50);$histDatos=array_replace($datos,['fecha_inicial'=>'2026-10-01','fecha_final'=>'2026-10-10','importe'=>'24']);
    $t->modificar(41,50,$histDatos,$hist['version']);$assert($t->obtener(50)['importe']==='24.00');$assert($t->obtener(50)['vigente_desde']==='2026-10-01 08:12:34');
    $rechazo(fn()=>$t->modificar(41,50,array_replace($histDatos,['fecha_inicial'=>'2026-09-30']),$t->obtener(50)['version']),422);
    $tarifas->boletos[50]='CANCELADO';$rechazo(fn()=>$t->modificar(41,50,$histDatos,$t->obtener(50)['version']),409);
    $rechazo(fn()=>$t->eliminar(41,50,$t->obtener(50)['version']),409);
    $rechazo(fn()=>$t->eliminar(42,$id,$f['version']),403);
    $rechazo(fn()=>$t->eliminar(41,$id,'obsoleta'),409);
    $tarifas->dependenciasSeguras=false;$rechazo(fn()=>$t->eliminar(41,$id,$f['version']),503);$tarifas->dependenciasSeguras=true;
    $t->eliminar(41,$id,$f['version']);$rechazo(fn()=>$t->obtener($id),404);

    // El reloj de vigencia se consulta después del bloqueo y revalidación del actor.
    $relojGuardado=new RelojOperacion(static function()use($usuarios):DateTimeImmutable{
        if(!$usuarios->enTransaccion()||!in_array('buscar_bloqueado',$usuarios->eventos,true)){throw new RuntimeException('Reloj fuera de la transacción.');}
        return new DateTimeImmutable('2026-12-01T00:00:01-06:00');
    });
    $tGuardado=new TarifaService($tarifas,$catalogos,$ops,$relojGuardado);
    $rechazo(fn()=>$tGuardado->registrar(41,array_replace($datos,['fecha_final'=>'2026-12-01'])),422);

    $salida=['id_ruta'=>1,'id_vehiculo'=>1,'id_conductor'=>1];
    $j=$v->salir(41,$salida+['id_tipo_servicio'=>'']);$assert($v->obtener($j)['id_usuario_salida']===41&&$v->obtener($j)['salida_real']==='2026-11-30 23:45:00');
    $rechazo(fn()=>$v->salir(43,$salida),409);$rechazo(fn()=>$v->salir(42,$salida),403);
    $rechazo(fn()=>$v->salir(43,$salida+['id_tipo_servicio'=>2]),422);
    $rechazo(fn()=>$v->salir(43,$salida+['id_tipo_servicio'=>[]]),422);
    $v->llegar(41,$j);$assert($v->obtener($j)['estado']==='FINALIZADO');$rechazo(fn()=>$v->llegar(43,$j),409);
    $j2=$v->salir(43,$salida);$assert($j2!==$j&&$v->obtener($j)['estado']==='FINALIZADO');
    $assert(count($v->listar()['viajes'])===1);$assert(count($v->listar(['vista'=>'historial'])['viajes'])===1);$assert(count($v->listar(['vista'=>'todos'])['viajes'])===2);
    $assert(count($v->listar(['estado'=>'FINALIZADO'])['viajes'])===1);
    $assert($v->listar(['vista'=>'todos','fecha_desde'=>'2026-12-01'])['viajes']===[]);
    $rechazo(fn()=>$v->listar(['fecha_desde'=>'2026-12-02','fecha_hasta'=>'2026-12-01']),422);
    $rechazo(fn()=>$v->listar(['vista'=>'futura']),400);$rechazo(fn()=>$t->listar(['situacion'=>'OTRA']),400);$rechazo(fn()=>$t->listar(['pagina'=>[]]),400);
    $assert($t->listar(['situacion'=>'VENCIDA'])['paginacion']['total']===1);
    $assert($t->listar(['situacion'=>'PROGRAMADA'])['paginacion']['total']===1);
    $assert($t->listar(['situacion'=>'VIGENTE'])['paginacion']['total']===1);
    $totalTarifas=$t->listar()['paginacion']['total'];
    foreach(['VENCIDA'=>50,'PROGRAMADA'=>$segundo,'VIGENTE'=>$tramo]as$situacion=>$tarifaId){$tarifas->filas[$tarifaId]['activa']=0;$assert($t->listar(['situacion'=>$situacion])['paginacion']['total']===0);$assert($t->listar()['paginacion']['total']===$totalTarifas);$tarifas->filas[$tarifaId]['activa']=1;}
    foreach(range(100,125)as$n){$viajes->filas[$n]=array_replace($viajes->filas[$j],['id_viaje'=>$n]);}
    $pagina=$v->listar(['vista'=>'historial','pagina'=>2]);$assert($pagina['paginacion']['total']===27&&count($pagina['viajes'])===7);
    $pagina=$v->listar(['vista'=>'historial','pagina'=>999]);$assert($pagina['paginacion']['pagina']===2&&count($pagina['viajes'])===7);
    $assert($v->listar(['q'=>'zzzz'])['paginacion']['total']===0);
    $auth=new AutorizacionService();foreach(['ADMINISTRADOR'=>true,'CHECADORA'=>true,'CAJERO'=>false]as$rol=>$esperado){$assert($auth->puedeControlarViajes(new UsuarioAutenticado(1,'Persona','Prueba','ficticio',$rol))===$esperado);}
    echo "Refinamiento Sprint III: $checks comprobaciones correctas, sin conexión a MariaDB.\n";
}catch(Throwable $e){fwrite(STDERR,'FALLO refinamiento: '.get_class($e).' '.$e->getMessage().' en '.$e->getLine()."\n");exit(1);}
