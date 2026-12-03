<?php
declare(strict_types=1);
define('SFATSA_SOLO_AYUDAS_PRUEBAS',true);
require_once __DIR__.'/sprint04-mariadb.php';
require_once dirname(__DIR__).'/scripts/sprint05-migrar.php';
use SFATSA\Repositories\PdoVentaRepository;
use SFATSA\Services\{VentaService,RelojOperacion,Dinero,BoletoQrService};

function ventas05(PDO $db): VentaService {return new VentaService(new PdoVentaRepository($db),new RelojOperacion());}
function carrera05(array $cfg,array $tasks): array
{
    $race=bin2hex(random_bytes(5));$processes=[];$root=dirname($cfg['datadir']);
    foreach($tasks as$i=>$t){$t['worker']=$race.'-'.$i;$t['race']=$race;$p=proc_open([PHP_BINARY,__FILE__,'--worker'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,null,null,['bypass_shell'=>true,'create_no_window'=>true]);if(!is_resource($p)){throw new RuntimeException('No inició el proceso.');}fwrite($pipes[0],json_encode(['cfg'=>$cfg,'task'=>$t],JSON_THROW_ON_ERROR));fclose($pipes[0]);$processes[]=[$p,$pipes,$t['worker']];}
    $limite=microtime(true)+10;
    do{$ready=true;foreach($processes as[$p,$pipes,$id]){$ready=$ready&&is_file($root.'/ready-'.$id);}if(!$ready){usleep(10000);}}while(!$ready&&microtime(true)<$limite);
    if(!$ready){throw new RuntimeException('Barrera no alcanzada.');}file_put_contents($root.'/go-'.$race,'1');
    $out=[];foreach($processes as[$p,$pipes]){$out[]=trim(stream_get_contents($pipes[1]));fclose($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[2]);if(proc_close($p)!==0){throw new RuntimeException('Proceso fallido.');}}return $out;
}
final class Memoria05 implements \SFATSA\Security\SessionStore
{
    public array $datos=[];
    public function obtener(string $clave): mixed{return $this->datos[$clave]??null;}
    public function guardar(string $clave,mixed $valor): void{$this->datos[$clave]=$valor;}
    public function quitar(string $clave): void{unset($this->datos[$clave]);}
    public function limpiar(): void{$this->datos=[];}
    public function regenerar(): void{}
    public function destruir(): void{$this->datos=[];}
}
try{
    $input=json_decode(trim(stream_get_contents(STDIN)),true,64,JSON_THROW_ON_ERROR);
    if(($argv[1]??'')==='--worker'){
        $cfg=$input['cfg'];$t=$input['task'];$db=conexionRestauracionDemo($cfg);$root=dirname($cfg['datadir']);file_put_contents($root.'/ready-'.$t['worker'],'1');$until=microtime(true)+10;
        while(!is_file($root.'/go-'.$t['race'])){if(microtime(true)>$until){throw new RuntimeException('Barrera agotada.');}usleep(10000);}
        try{if($t['accion']==='venta'){ventas05($db)->confirmar($t['actor'],$t['revision'],$t['clave']);}else{servicios04($db)['viajes']->salir($t['actor'],['id_viaje'=>$t['viaje']]);}echo 'OK';}catch(Throwable){echo 'CONFLICT';}exit;
    }
    $cfg=$input;$db=conexionRestauracionDemo($cfg);$s=servicios04($db);$v=ventas05($db);$n=0;$paso='inicio';
    $ok=function(bool $b,string $name)use(&$n,&$paso){$paso=$name;if(!$b){throw new RuntimeException('FALLO: '.$name);}$n++;};
    $rechaza=function(callable $f,string $name)use($ok){$r=false;try{$f();}catch(RuntimeException|LogicException){$r=true;}$ok($r,$name);};
    $idRol=fn($rol)=>(int)$db->query("SELECT u.id_usuario FROM usuario u JOIN rol r USING(id_rol) WHERE r.nombre='$rol' AND u.activo=1 ORDER BY u.id_usuario LIMIT 1")->fetchColumn();
    $admin=$idRol('ADMINISTRADOR');$checa=$idRol('CHECADORA');$cajero=$idRol('CAJERO');
    $db->exec("INSERT INTO usuario(id_rol,nombres,apellidos,usuario,hash_contrasena) SELECT id_rol,'DEMO AISLADO','CAJERO DOS','demo_s05_cajero2','hash-no-autenticable' FROM rol WHERE nombre='CAJERO'");$cajero2=(int)$db->lastInsertId();
    $originales=$db->query('SELECT id_viaje,estado,salida_real,llegada_real FROM viaje ORDER BY id_viaje')->fetchAll();$ok(count($originales)===4,'historial original de cuatro viajes');
    $mapa=[['fila'=>1,'columna'=>1,'tipo'=>'CONDUCTOR','numero'=>null],['fila'=>1,'columna'=>3,'tipo'=>'PUERTA','numero'=>null],['fila'=>2,'columna'=>1,'tipo'=>'ASIENTO','numero'=>1],['fila'=>2,'columna'=>2,'tipo'=>'PASILLO','numero'=>null],['fila'=>2,'columna'=>3,'tipo'=>'ASIENTO','numero'=>2]];
    // Fictitious physically verified test fixture: only in this identity-checked private database.
    $pid=$s['plantillas']->registrar($admin,['codigo'=>'DEMO_S05','nombre'=>'DEMONSTRACIÓN AISLADA, NO USAR EN EMPRESA','marca'=>'DEMO','modelo'=>'FICTICIO','capacidad'=>'2','distribucion'=>\SFATSA\Services\DistribucionAsientos::json($mapa),'demostrativa'=>'0']);
    $tipo=(int)$db->query("SELECT id_tipo_servicio FROM tipo_servicio WHERE codigo='PARADAS_CONTINUAS'")->fetchColumn();$db->exec("INSERT INTO ruta(codigo,nombre,id_tipo_servicio) VALUES('DEMO-S05','Ruta demostrativa aislada',$tipo)");$ruta=(int)$db->lastInsertId();$rp=[];
    foreach(['A','B','C']as$i=>$nombre){$db->exec("INSERT INTO parada(nombre) VALUES('DEMO S05 $nombre')");$p=(int)$db->lastInsertId();$db->exec('INSERT INTO ruta_parada(id_ruta,id_parada,orden) VALUES('.$ruta.','.$p.','.($i+1).')');$rp[]=(int)$db->lastInsertId();}
    $tarifas=[];foreach([[0,1],[1,2],[0,2]]as[$o,$d]){$db->exec("INSERT INTO tarifa(id_tipo_servicio,id_origen_ruta_parada,id_destino_ruta_parada,importe,vigente_desde) VALUES($tipo,{$rp[$o]},{$rp[$d]},12.35,'2026-01-01')");$tarifas[]=(int)$db->lastInsertId();}
    $trips=[];for($i=1;$i<=6;$i++){
        $s['vehiculos']->registrar($admin,['numero_economico'=>'DEMO-S05-'.$i,'placa'=>'SFB-00'.$i.'-A','descripcion'=>'Demostración exclusiva aislada','capacidad'=>'2','estado'=>'ACTIVO','marca'=>'DEMO','modelo'=>'FICTICIO','anio'=>'2026','id_plantilla'=>(string)$pid,'configuracion_verificada'=>'1'],'1');$veh=(int)$db->query("SELECT id_vehiculo FROM vehiculo WHERE numero_economico='DEMO-S05-$i'")->fetchColumn();
        $db->exec("INSERT INTO conductor(nombres,apellidos,numero_licencia) VALUES('DEMO','AISLADO','DEMO-S05-$i')");$cond=(int)$db->lastInsertId();$trips[]=$s['viajes']->preparar($checa,['id_ruta'=>(string)$ruta,'id_vehiculo'=>(string)$veh,'id_conductor'=>(string)$cond]);
    }
    $entrada=fn($trip,$seats=[1],$o=1,$d=3,$method=1,$received='50.00')=>['id_viaje'=>(string)$trip,'origen'=>(string)$o,'destino'=>(string)$d,'asientos'=>array_map('strval',$seats),'id_metodo_pago'=>(string)$method,'recibido'=>$received,'referencia'=>''];
    $key=fn()=>bin2hex(random_bytes(32));
    $ok(Dinero::decimal(Dinero::centavos('12.35')*3)==='37.05','centavos exactos');foreach(['-1','1.001','1e2','NaN',' 2','02','99999999999']as$x){$rechaza(fn()=>Dinero::centavos($x),'importe inválido '.$x);}
    $e=$entrada($trips[0]);$revision=$v->revisar($e);$clave=$key();$venta=$v->confirmar($cajero,$revision,$clave);$folio=$venta['folio_venta'];$ok(count($venta['boletos'])===1&&$venta['importe_total']==='12.35','venta de un boleto');$ok($venta['recibido']==='50.00'&&$venta['cambio']==='37.65','pago y cambio exactos');
    $ok(count($db->query("SELECT * FROM boleto_tramo WHERE folio_boleto='".$venta['boletos'][0]['folio_boleto']."'")->fetchAll())===2,'ocupaciones de todos los segmentos');
    $again=$v->confirmar($cajero,$revision,$clave);$ok($again['folio_venta']===$folio&&(int)$db->query('SELECT COUNT(*) FROM venta')->fetchColumn()===1,'idempotencia persistente');
    $rechaza(fn()=>$v->confirmar($cajero,$v->revisar($entrada($trips[1])),$clave),'clave no reutilizable para otra venta');
    $v2=$v->confirmar($cajero,$v->revisar($entrada($trips[1],[1,2])),$key());$ok(count($v2['boletos'])===2&&$v2['importe_total']==='24.70','venta multiboleto');
    $rechaza(fn()=>$v->revisar([]),'vacíos');$bad=$e;$bad['importe']='0.01';$rechaza(fn()=>$v->revisar($bad),'precio inyectado');$bad=$e;$bad['asientos']=[];$rechaza(fn()=>$v->revisar($bad),'sin asientos');$rechaza(fn()=>$v->revisar($entrada($trips[2],[999])),'asiento inexistente');$rechaza(fn()=>$v->revisar($entrada($trips[2],[1,1])),'asiento repetido');$rechaza(fn()=>$v->revisar($e),'asiento ocupado');$rechaza(fn()=>$v->revisar($entrada($trips[2],[1],3,1)),'trayecto invertido');$rechaza(fn()=>$v->revisar($entrada($trips[2],[1],1,99)),'destino inexistente');$rechaza(fn()=>$v->revisar($entrada($trips[2],[1],1,3,1,'12.34')),'efectivo insuficiente');
    $a=$v->confirmar($cajero,$v->revisar($entrada($trips[2],[1],1,2)),$key());$b=$v->confirmar($cajero,$v->revisar($entrada($trips[2],[1],2,3,2,'')),$key());$ok($a['folio_venta']!==$b['folio_venta']&&$b['metodo']==='TARJETA','reutilización contigua y tarjeta');
    $c=$v->confirmar($cajero,$v->revisar($entrada($trips[2],[2],1,3,3,'')),$key());$ok($c['metodo']==='TRANSFERENCIA'&&$c['cambio']==='0.00','transferencia presencial');
    $db->exec('UPDATE tarifa SET activa=0 WHERE id_tarifa='.$tarifas[2]);$rechaza(fn()=>$v->revisar($entrada($trips[3])),'sin tarifa vigente');$db->exec('UPDATE tarifa SET activa=1 WHERE id_tarifa='.$tarifas[2]);
    $rev=$v->revisar($entrada($trips[3]));$db->exec('UPDATE tarifa SET importe=13.00 WHERE id_tarifa='.$tarifas[2]);$rechaza(fn()=>$v->confirmar($cajero,$rev,$key()),'tarifa cambió después de revisión');$db->exec('UPDATE tarifa SET importe=12.35 WHERE id_tarifa='.$tarifas[2]);$ok($v->detalle($folio,$cajero)['boletos'][0]['importe_historico']==='12.35','precio histórico permanece');
    $s['viajes']->salir($checa,['id_viaje'=>$trips[0]]);$rechaza(fn()=>$v->revisar($entrada($trips[0],[2])),'en curso');$ok($v->confirmar($cajero,$revision,$clave)['folio_venta']===$folio,'reintento de venta original tras salida');$s['viajes']->llegar($checa,$trips[0]);$rechaza(fn()=>$v->revisar($entrada($trips[0],[2])),'finalizado');$s['viajes']->cancelar($admin,$trips[5],'Demostración aislada');$rechaza(fn()=>$v->revisar($entrada($trips[5])),'cancelado');
    $rev=$v->revisar($entrada($trips[3]));$rechaza(fn()=>$v->confirmar($admin,$rev,$key()),'administrador sin permiso comercial');$rechaza(fn()=>$v->confirmar($checa,$rev,$key()),'checadora sin permiso comercial');
    $counts=fn()=>array_map(fn($t)=>(int)$db->query("SELECT COUNT(*) FROM $t")->fetchColumn(),['venta','pago','boleto','boleto_tramo']);$before=$counts();
    // Persistence failure after sale/payment/first ticket: transactional trigger exists only in isolated DB.
    $db->exec("CREATE TRIGGER ensayo_fallo05 BEFORE INSERT ON boleto FOR EACH ROW BEGIN IF NEW.numero_asiento=2 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='ensayo'; END IF; END");
    $rechaza(fn()=>$v->confirmar($cajero,$v->revisar($entrada($trips[3],[1,2])),$key()),'fallo al persistir segundo boleto');$db->exec('DROP TRIGGER ensayo_fallo05');$ok($counts()===$before,'rollback completo venta pago boletos tramos');
    $rev=$v->revisar($entrada($trips[3]));$race=carrera05($cfg,[['accion'=>'venta','actor'=>$cajero,'revision'=>$rev,'clave'=>$key()],['accion'=>'venta','actor'=>$cajero2,'revision'=>$rev,'clave'=>$key()]]);sort($race);$ok($race===['CONFLICT','OK'],'dos cajeros: solo un ganador');
    $rev=$v->revisar($entrada($trips[4]));$race=carrera05($cfg,[['accion'=>'venta','actor'=>$cajero,'revision'=>$rev,'clave'=>$key()],['accion'=>'salir','actor'=>$checa,'viaje'=>$trips[4]]]);$state=$s['viajes']->obtener($trips[4])['estado'];$ok($state==='EN_CURSO'&&in_array($race[0],['OK','CONFLICT'],true)&&$race[1]==='OK','venta y salida serializadas');
    $ok((int)$db->query('SELECT COUNT(*) FROM venta')->fetchColumn()===(int)$db->query('SELECT COUNT(DISTINCT folio_venta) FROM venta')->fetchColumn(),'folios venta únicos');$ok((int)$db->query('SELECT COUNT(*) FROM boleto')->fetchColumn()===(int)$db->query('SELECT COUNT(DISTINCT identificador_publico) FROM boleto')->fetchColumn(),'identificadores públicos individuales únicos');
    $publico=$venta['boletos'][0]['identificador_publico'];$verified=$v->verificar($publico);$ok(!$verified['valido']&&$verified['estado_publico']==='FINALIZADO'&&$verified['folio']===$venta['boletos'][0]['folio_boleto'],'QR auténtico finalizado no utilizable, regla Sprint VI');$ok($v->verificar('no')===null&&$v->verificar(str_repeat('f',64))===null,'QR inválido e inexistente');$ok(!isset($verified['cajero'],$verified['importe'],$verified['id_cajero']),'verificación minimiza datos');
    $db->exec("UPDATE boleto SET estado='CANCELADO' WHERE identificador_publico='$publico'");$ok(!$v->verificar($publico)['valido'],'QR anticipa cancelación VI');$db->exec("UPDATE boleto SET estado='EMITIDO' WHERE identificador_publico='$publico'");
    $before=$counts();$ok($v->buscar($venta['boletos'][0]['folio_boleto'],$cajero)['folio_venta']===$folio,'búsqueda por boleto');$v->detalle($folio,$cajero);$ok($before===$counts(),'reimpresión sin escrituras');$rechaza(fn()=>$v->detalle($folio,$cajero2),'no consultar venta de otro cajero');
    $mem=new Memoria05();$csrf=new \SFATSA\Services\CsrfService($mem);$token=$csrf->token();$u=new \SFATSA\Models\UsuarioAutenticado($cajero,'DEMO','CAJERO','demo','CAJERO');$controller=new \SFATSA\Controllers\VentaController(fn()=>$u,fn()=>$v,$csrf,$mem,new \SFATSA\Http\Vista());
    $ok($controller->revisar($entrada($trips[3],[2])+['csrf'=>'mal'])->estado===403,'CSRF');$ok((new \SFATSA\Controllers\VentaController(fn()=>null,fn()=>$v,$csrf,$mem,new \SFATSA\Http\Vista()))->listado([])->estado===303,'sin autenticación');$adminU=new \SFATSA\Models\UsuarioAutenticado($admin,'DEMO','ADMIN','demo','ADMINISTRADOR');$ok((new \SFATSA\Controllers\VentaController(fn()=>$adminU,fn()=>$v,$csrf,$mem,new \SFATSA\Http\Vista()))->listado([])->estado===403,'autorización controlador');
    $ok($db->query('SELECT id_viaje,estado,salida_real,llegada_real FROM viaje WHERE id_viaje<'.min($trips).' ORDER BY id_viaje')->fetchAll()===$originales,'historial I-IV intacto');
    // Exercise review/confirm/redirect including retry using the actual controller and session draft.
    putenv('APP_URL=https://transporte.example/sistema');\SFATSA\Config\Aplicacion::configurar(new \SFATSA\Config\Environment('/archivo-inexistente'));
    $reviewResponse=$controller->revisar($entrada($trips[3],[2])+['csrf'=>$token]);$ok($reviewResponse->estado===200,'revisión HTTP real');$reviews=$mem->obtener('ventas_revisiones');$controllerKey=array_key_last($reviews);
    $response=$controller->confirmar(['csrf'=>$token,'clave'=>$controllerKey,'confirmacion'=>'1']);$ok($response->estado===303&&str_contains($response->cabeceras['Location'],'ventas.detalle'),'confirmación HTTP PRG');$before=$counts();$response2=$controller->confirmar(['csrf'=>$token,'clave'=>$controllerKey,'confirmacion'=>'1']);$ok($response2->cabeceras===$response->cabeceras&&$counts()===$before,'reenvío HTTP no duplica');
    $ok($controller->verificar(['codigo'=>$publico])->estado===200&&$controller->verificar(['codigo'=>'invalido'])->estado===404,'verificación pública válida e inválida HTTP');
    $ok($controller->confirmar(['csrf'=>$token,'clave'=>$controllerKey,'confirmacion'=>'1','importe'=>'0.01'])->estado===422,'precio inyectado HTTP rechazado');
    $recursosUi=$s['viajes']->obtener($trips[0]);$uiTrip=$s['viajes']->preparar($checa,['id_ruta'=>(string)$ruta,'id_vehiculo'=>(string)$recursosUi['id_vehiculo'],'id_conductor'=>(string)$recursosUi['id_conductor']]);
    $v->confirmar($cajero,$v->revisar($entrada($uiTrip,[1])),$key());$revisionUi=$v->revisar($entrada($uiTrip,[2]));
    $db->exec('UPDATE tarifa SET vigente_hasta=\'2026-01-02\' WHERE id_tarifa='.$tarifas[2]);$rechaza(fn()=>$v->revisar($entrada($uiTrip,[2])),'tarifa vencida en viaje preparado');$before=$counts();$rechaza(fn()=>$v->confirmar($cajero,$revisionUi,$key()),'vigencia revalidada al confirmar');$ok($counts()===$before,'tarifa vencida no registra cobros');$db->exec('UPDATE tarifa SET vigente_hasta=NULL WHERE id_tarifa='.$tarifas[2]);
    $ui=dirname($cfg['datadir']).'/ui05';mkdir($ui);$view=new \SFATSA\Http\Vista();putenv('APP_URL');\SFATSA\Config\Aplicacion::configurar(new \SFATSA\Config\Environment('/archivo-inexistente'));
    // Relative fixture asset URLs; QR payload uses an explicit canonical deployment URL below.
    $common=['usuario'=>$u,'token'=>$token];$oferta=$v->oferta($uiTrip);
    foreach(['listado'=>['viajes'=>$v->preparados(),'venta'=>$venta,'recientes'=>$v->recientes($cajero)],'formulario'=>['oferta'=>$oferta,'metodos'=>$v->metodos()],'revision'=>['revision'=>$revisionUi,'clave'=>$key()],'detalle'=>['venta'=>$venta,'ancho'=>'80'],'verificar'=>['boleto'=>$verified]]as$name=>$data){$html=$view->renderizar('ventas/'.$name,$data+$common);$ok(!preg_match('/<(?:script)[^>]*>\s*[^<\s]/',$html),'vista sin script inline '.$name);file_put_contents($ui.'/'.$name.'.html',$html);}
    file_put_contents($ui.'/detalle58.html',$view->renderizar('ventas/detalle',['venta'=>$venta,'ancho'=>'58']+$common));
    putenv('APP_URL=https://transporte.example/sistema');\SFATSA\Config\Aplicacion::configurar(new \SFATSA\Config\Environment('/archivo-inexistente'));$url=BoletoQrService::url($publico);$ok(str_starts_with($url,'https://transporte.example/sistema/?ruta=boletos.verificar'),'QR dominio HTTPS subdirectorio configurable');file_put_contents($ui.'/qr.svg',BoletoQrService::svg($publico));file_put_contents($ui.'/qr-url.txt',$url);$ok(str_contains(file_get_contents($ui.'/qr.svg'),'<svg'),'QR SVG local');
    // Fresh installation into an empty, isolated prefixed database also exercises portable SQL.
    require_once dirname(__DIR__).'/app/Console/InstaladorEsquema.php';$db->exec('CREATE DATABASE ensayo_s05_prefijada CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');$db->exec('USE ensayo_s05_prefijada');\SFATSA\Console\InstaladorEsquema::instalar($db,dirname(__DIR__).'/database/install.sql');$ok(count(esquema05($db))===18,'instalación limpia prefijada 18 tablas');$db->exec('USE sfatza');
    echo json_encode(['resultado'=>'APROBADO','comprobaciones'=>$n,'carreras_reales'=>2,'migracion'=>hash_file('sha256',migracion05()),'evidencia_ui'=>$ui],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){fwrite(STDERR,'Ensayo Sprint V detenido en '.($paso??'inicio').': '.($e instanceof PDOException?'error de persistencia':$e->getMessage())."\n");exit(1);}
