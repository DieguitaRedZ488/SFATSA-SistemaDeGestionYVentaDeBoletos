<?php
declare(strict_types=1);
// Run exclusively via scripts/sprint04-verificar.ps1. Never connects through .env.
ini_set('display_errors','0');ini_set('log_errors','0');ini_set('zend.exception_ignore_args','1');
require_once dirname(__DIR__).'/scripts/sprint04-migrar.php';
require_once dirname(__DIR__).'/app/bootstrap-web.php';
use SFATSA\Repositories\{PdoViajeRepository,PdoDisponibilidadRepository,PdoPlantillaRepository,PdoGestionUsuarioRepository,PdoCatalogoOperacionRepository,PdoVehiculoRepository};
use SFATSA\Services\{ViajeService,PlantillaService,DistribucionAsientos,DisponibilidadService,OperacionSprint03Service,OperacionAdministrativaService,VehiculoService,RelojOperacion,ErrorGestionSprint03,ErrorGestionVehiculos,CsrfService,AutorizacionService};

function servicios04(PDO $db): array
{
    $u=new PdoGestionUsuarioRepository($db);$p=new PdoPlantillaRepository($db);$v=new PdoViajeRepository($db);$o=new PdoDisponibilidadRepository($db);$ops=new OperacionSprint03Service($u);$reloj=new RelojOperacion();
    return ['viajes'=>new ViajeService($v,new PdoCatalogoOperacionRepository($db),$ops,$reloj,$p),'plantillas'=>new PlantillaService($p,$ops,$reloj),'vehiculos'=>new VehiculoService(new PdoVehiculoRepository($db),new OperacionAdministrativaService($u),$p),'disponibilidad'=>new DisponibilidadService($v,$o),'ocupacion'=>$o];
}
function boleto04(PDO $db,array $s,int $viaje,string $folio,int $asiento,int $origen,int $destino,int $actor,int $tarifa): void
{
    $db->beginTransaction();
    try{
        $st=$db->prepare('SELECT estado FROM viaje WHERE id_viaje=? FOR UPDATE');$st->execute([$viaje]);if($st->fetchColumn()!=='PREPARADO'){throw new RuntimeException('Salida ya registrada.');}
        $st=$db->prepare("INSERT INTO venta(folio_venta,id_cajero,id_metodo_pago,importe_total,estado) VALUES(?,?,1,10,'PAGADA')");$st->execute([$folio,$actor]);
        $st=$db->prepare('INSERT INTO boleto(folio_boleto,folio_venta,id_viaje,id_tarifa,numero_asiento,origen_orden,destino_orden,importe_historico) VALUES(?,?,?,?,?,?,?,10)');$st->execute([$folio,$folio,$viaje,$tarifa,$asiento,$origen,$destino]);
        $s['ocupacion']->ocupar($folio,$viaje,$asiento,$origen,$destino);$db->commit();
    }catch(Throwable $e){if($db->inTransaction()){$db->rollBack();}throw $e;}
}
function worker04(array $cfg,array $task): string
{
    $db=conexionRestauracionDemo($cfg);$s=servicios04($db);
    $root=dirname($cfg['datadir']);file_put_contents($root.'/ready-'.$task['worker'],'1');
    $deadline=microtime(true)+10;while(!is_file($root.'/go-'.$task['race'])){if(microtime(true)>$deadline){throw new RuntimeException('Barrera agotada.');}usleep(10000);}
    try{
        if($task['accion']==='preparar'){$s['viajes']->preparar($task['actor'],$task['entrada']);}
        elseif($task['accion']==='salir'){$s['viajes']->salir($task['actor'],['id_viaje'=>$task['viaje']]);}
        else{boleto04($db,$s,$task['viaje'],$task['folio'],$task['asiento'],1,2,$task['actor'],$task['tarifa']);}
        return 'OK';
    }catch(Throwable){return 'CONFLICT';}
}
function carrera04(array $cfg,array $tasks): array
{
    $race=bin2hex(random_bytes(5));$procesos=[];$root=dirname($cfg['datadir']);
    foreach($tasks as$i=>$t){$t['worker']=$race.'-'.$i;$t['race']=$race;$p=proc_open([PHP_BINARY,__FILE__,'--worker'],[['pipe','r'],['pipe','w'],['pipe','w']],$pipes,null,null,['bypass_shell'=>true,'create_no_window'=>true]);if(!is_resource($p)){throw new RuntimeException('No inició el proceso.');}fwrite($pipes[0],json_encode(['cfg'=>$cfg,'task'=>$t],JSON_THROW_ON_ERROR));fclose($pipes[0]);$procesos[]=[$p,$pipes,$t['worker']];}
    $limite=microtime(true)+10;
    do{$listos=true;foreach($procesos as[$p,$pipes,$id]){$listos=$listos&&is_file($root.'/ready-'.$id);}if(!$listos){usleep(10000);}}while(!$listos&&microtime(true)<$limite);
    if(!$listos){throw new RuntimeException('Los procesos no alcanzaron la barrera.');}file_put_contents($root.'/go-'.$race,'1');
    $salidas=[];foreach($procesos as[$p,$pipes]){$salidas[]=trim(stream_get_contents($pipes[1]));fclose($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[2]);if(proc_close($p)!==0){throw new RuntimeException('Falló un proceso de ensayo.');}}return $salidas;
}
if(defined('SFATSA_SOLO_AYUDAS_PRUEBAS')){return;}
try{
    $input=json_decode(trim(stream_get_contents(STDIN)),true,32,JSON_THROW_ON_ERROR);
    if(($argv[1]??'')==='--worker'){echo worker04($input['cfg'],$input['task']);exit;}
    $cfg=$input;$db=conexionRestauracionDemo($cfg);$s=servicios04($db);$n=0;$paso='inicio';
    $ok=function(bool $condicion,string $nombre)use(&$n,&$paso){$paso=$nombre;if(!$condicion){throw new RuntimeException('FALLO: '.$nombre);}$n++;};
    $rechaza=function(callable $f,string $nombre)use($ok){$rechazo=false;try{$f();}catch(RuntimeException|LogicException $e){$rechazo=true;}$ok($rechazo,$nombre);};
    $admin=(int)$db->query("SELECT u.id_usuario FROM usuario u JOIN rol r USING(id_rol) WHERE r.nombre='ADMINISTRADOR' AND u.activo=1 ORDER BY u.id_usuario LIMIT 1")->fetchColumn();
    $checadora=(int)$db->query("SELECT u.id_usuario FROM usuario u JOIN rol r USING(id_rol) WHERE r.nombre='CHECADORA' AND u.activo=1 LIMIT 1")->fetchColumn();
    $cajero=(int)$db->query("SELECT u.id_usuario FROM usuario u JOIN rol r USING(id_rol) WHERE r.nombre='CAJERO' AND u.activo=1 LIMIT 1")->fetchColumn();
    $historicos=$db->query('SELECT id_viaje,salida_real,llegada_real,capacidad_al_salir,estado FROM viaje ORDER BY id_viaje')->fetchAll();$ok(count($historicos)===4,'cuatro viajes originales conservados');
    $mapa=[['fila'=>1,'columna'=>1,'tipo'=>'CONDUCTOR','numero'=>null],['fila'=>1,'columna'=>2,'tipo'=>'PUERTA','numero'=>null],['fila'=>2,'columna'=>1,'tipo'=>'ASIENTO','numero'=>1],['fila'=>2,'columna'=>2,'tipo'=>'PASILLO','numero'=>null],['fila'=>2,'columna'=>3,'tipo'=>'ASIENTO','numero'=>2]];
    $plantilla=['codigo'=>'ENSAYO_S04','nombre'=>'Configuración ficticia de prueba','marca'=>'ENSAYO','modelo'=>'UNIDAD','capacidad'=>'2','distribucion'=>DistribucionAsientos::json($mapa),'demostrativa'=>'0'];
    $pid=$s['plantillas']->registrar($admin,$plantilla);$ok($pid>0,'plantilla válida');
    foreach(['codigo','nombre','marca','modelo']as$c){$bad=$plantilla;$bad[$c]='';$rechaza(fn()=>$s['plantillas']->registrar($admin,$bad),'campo obligatorio '.$c);}
    $bad=$mapa;$bad[4]['numero']=1;$rechaza(fn()=>DistribucionAsientos::validar($bad,2),'números duplicados');
    $bad=$mapa;$bad[4]['columna']=1;$rechaza(fn()=>DistribucionAsientos::validar($bad,2),'posiciones superpuestas');
    $rechaza(fn()=>DistribucionAsientos::validar($mapa,3),'capacidad incompatible');
    $bad=$mapa;$bad[0]['numero']=7;$rechaza(fn()=>DistribucionAsientos::validar($bad,2),'conductor sin numeración comercial');
    $bad=$mapa;array_shift($bad);$rechaza(fn()=>DistribucionAsientos::validar($bad,2),'conductor obligatorio');
    $ok(count(array_filter(DistribucionAsientos::validar($mapa,2),fn($c)=>$c['tipo']==='ASIENTO'))===2,'conductor excluido');
    $rechaza(fn()=>$s['plantillas']->registrar($cajero,$plantilla),'cajero no administra plantillas');
    $p2=$plantilla;$p2['id_base']=$pid;$p2['nombre']='Versión nueva de ensayo';$pid2=$s['plantillas']->registrar($admin,$p2);
    $ok((int)$s['plantillas']->obtener($pid2)['version']===2&&$s['plantillas']->obtener($pid)['nombre']===$plantilla['nombre'],'versiones inmutables');
    $rechaza(fn()=>$s['plantillas']->registrar($admin,$p2),'doble confirmación de versión');
    $directo=(int)$db->query("SELECT id_tipo_servicio FROM tipo_servicio WHERE codigo='DIRECTO'")->fetchColumn();$continuo=(int)$db->query("SELECT id_tipo_servicio FROM tipo_servicio WHERE codigo='PARADAS_CONTINUAS'")->fetchColumn();
    $db->exec("INSERT INTO ruta(codigo,nombre,id_tipo_servicio) VALUES('ENSAYO-S04','Ruta aislada',".$continuo.")");$ruta=(int)$db->lastInsertId();$rp=[];
    foreach(['A','B','C']as$i=>$nombre){$db->exec("INSERT INTO parada(nombre) VALUES('ENSAYO S04 $nombre')");$parada=(int)$db->lastInsertId();$db->exec('INSERT INTO ruta_parada(id_ruta,id_parada,orden) VALUES('.$ruta.','.$parada.','.($i+1).')');$rp[]=(int)$db->lastInsertId();}
    $db->exec('INSERT INTO tarifa(id_tipo_servicio,id_origen_ruta_parada,id_destino_ruta_parada,importe,vigente_desde) VALUES('.$continuo.','.$rp[0].','.$rp[2].",10,'2026-01-01')");$tarifa=(int)$db->lastInsertId();
    $vehiculos=[];$conductores=[];$vdatos=[];
    for($i=1;$i<=7;$i++){
        $datos=['numero_economico'=>'ENSAYO-S04-'.$i,'placa'=>'SFA-'.str_pad((string)$i,3,'0',STR_PAD_LEFT).'-A','descripcion'=>'Ficticio aislado','capacidad'=>'2','estado'=>'ACTIVO','marca'=>'ENSAYO','modelo'=>'UNIDAD','anio'=>'2025','id_plantilla'=>(string)$pid,'configuracion_verificada'=>'1'];
        if($i===7){$datos['configuracion_verificada']='0';$datos['id_plantilla']='';}
        $s['vehiculos']->registrar($admin,$datos,'1');$vehiculos[$i]=(int)$db->query("SELECT id_vehiculo FROM vehiculo WHERE numero_economico='ENSAYO-S04-$i'")->fetchColumn();$vdatos[$i]=$datos;
        $db->exec("INSERT INTO conductor(nombres,apellidos,numero_licencia) VALUES('ENSAYO','S04','ENSAYO-S04-$i')");$conductores[$i]=(int)$db->lastInsertId();
    }
    $entrada=fn($v,$c)=>['id_ruta'=>(string)$ruta,'id_vehiculo'=>(string)$vehiculos[$v],'id_conductor'=>(string)$conductores[$c]];
    $rechaza(fn()=>$s['viajes']->preparar($admin,$entrada(7,7)),'unidad sin verificar');
    $rechaza(fn()=>$s['viajes']->preparar($cajero,$entrada(1,1)),'cajero sin permiso de preparar');
    $id=$s['viajes']->preparar($checadora,$entrada(1,1));$v=$s['viajes']->obtener($id);
    $ok($v['estado']==='PREPARADO'&&$v['salida_real']===null&&$v['id_usuario_salida']===null,'preparado sin salida inventada');
    $ok($v['usuario_preparacion']!==null&&$v['fecha_preparacion']!==null,'preparación y JOIN nullable');
    $ok($v['capacidad_preparada']==2&&$v['distribucion_historica']!==null&&$v['recorrido_historico']!==null,'copias históricas completas');
    $rechaza(fn()=>$s['viajes']->preparar($admin,$entrada(1,2)),'vehículo duplicado');$rechaza(fn()=>$s['viajes']->preparar($admin,$entrada(2,1)),'conductor duplicado');
    $bad=$vdatos[1];unset($bad['estado']);$bad['capacidad']='3';$rechaza(fn()=>$s['vehiculos']->modificar($admin,$vehiculos[1],$bad),'capacidad protegida en viaje abierto');
    $db->exec('UPDATE vehiculo SET estado=\'INACTIVO\' WHERE id_vehiculo='.$vehiculos[2]);$rechaza(fn()=>$s['viajes']->preparar($admin,$entrada(2,2)),'vehículo inactivo');$db->exec('UPDATE vehiculo SET estado=\'ACTIVO\' WHERE id_vehiculo='.$vehiculos[2]);
    $db->exec('UPDATE conductor SET activo=0 WHERE id_conductor='.$conductores[2]);$rechaza(fn()=>$s['viajes']->preparar($admin,$entrada(2,2)),'conductor inactivo');$db->exec('UPDATE conductor SET activo=1 WHERE id_conductor='.$conductores[2]);
    $db->exec('INSERT INTO mantenimiento(id_vehiculo,fecha_inicio,descripcion) VALUES('.$vehiculos[2].",'2026-01-01','Ensayo')");$rechaza(fn()=>$s['viajes']->preparar($admin,$entrada(2,2)),'mantenimiento vigente');$db->exec('UPDATE mantenimiento SET fecha_fin=fecha_inicio WHERE id_vehiculo='.$vehiculos[2]);
    $bad=$entrada(2,2);$bad['id_ruta']='4';$rechaza(fn()=>$s['viajes']->preparar($admin,$bad),'ruta 4 incompatible preservada');
    $bad=$entrada(2,2);$bad['id_tipo_servicio']=$directo;$rechaza(fn()=>$s['viajes']->preparar($admin,$bad),'servicio manipulado');
    $d=$s['disponibilidad']->consultar($id,1,3);$ok($d['disponibles']===[1,2]&&$d['ocupados']===[],'disponibilidad inicial real');
    $rechaza(fn()=>$s['disponibilidad']->consultar($id,2,1),'trayecto invertido');$rechaza(fn()=>$s['disponibilidad']->consultar($id,1,99),'destino inexistente');
    boleto04($db,$s,$id,'ENSAYO-A',1,1,2,$cajero,$tarifa);$d=$s['disponibilidad']->consultar($id,2,3);$ok($d['disponibles']===[1,2],'asiento reutilizable en segmento contiguo');
    boleto04($db,$s,$id,'ENSAYO-B',1,2,3,$cajero,$tarifa);$d=$s['disponibilidad']->consultar($id,1,3);$ok($d['ocupados']===[1]&&$d['segmentos']===[1=>1,2=>1],'ocupación por segmentos');
    $rechaza(fn()=>boleto04($db,$s,$id,'ENSAYO-CONFLICTO',1,1,3,$cajero,$tarifa),'exclusión de ocupaciones superpuestas');
    $ok((int)$db->query("SELECT COUNT(*) FROM venta WHERE folio_venta='ENSAYO-CONFLICTO'")->fetchColumn()===0,'rollback de operación incompatible');
    $rechaza(fn()=>$s['viajes']->cancelar($admin,$id,'Ensayo'),'cancelación con boletos bloqueada');
    $db->beginTransaction();$db->exec("UPDATE boleto SET estado='CANCELADO' WHERE folio_boleto='ENSAYO-A'");$s['ocupacion']->liberar('ENSAYO-A');$db->commit();
    $ok($s['disponibilidad']->consultar($id,1,2)['disponibles']===[1,2],'boleto cancelado libera solo su trayecto');
    $t=['accion'=>'ocupar','viaje'=>$id,'asiento'=>2,'actor'=>$cajero,'tarifa'=>$tarifa];$a=$t+['folio'=>'RACE-A'];$b=$t+['folio'=>'RACE-B'];$r=carrera04($cfg,[$a,$b]);sort($r);$ok($r===['CONFLICT','OK'],'concurrencia real de asiento, dos conexiones');
    $s['viajes']->salir($checadora,['id_viaje'=>$id]);$ok($s['viajes']->obtener($id)['estado']==='EN_CURSO','salida confirmada');
    $rechaza(fn()=>$s['viajes']->salir($admin,['id_viaje'=>$id]),'doble salida');
    $db->beginTransaction();$rechaza(fn()=>$s['disponibilidad']->paraConfirmacion($id,1,2),'interfaz futura rechaza confirmar después de salida');$db->rollBack();
    $rechaza(fn()=>boleto04($db,$s,$id,'TRAS-SALIDA',2,1,2,$cajero,$tarifa),'ocupación después de salida');
    $s['viajes']->llegar($admin,$id);$ok($s['viajes']->obtener($id)['estado']==='FINALIZADO','llegada confirmada');$rechaza(fn()=>$s['viajes']->llegar($admin,$id),'doble llegada');
    $id2=$s['viajes']->preparar($admin,$entrada(1,1));$ok($id2!==$id,'recursos liberados e historial conservado');
    $rechaza(fn()=>$s['viajes']->cancelar($checadora,$id2,'Ensayo'),'cancelación solo administrativa');$rechaza(fn()=>$s['viajes']->cancelar($admin,$id2,''),'motivo obligatorio');
    $s['viajes']->cancelar($admin,$id2,'Avería ficticia aislada');$cv=$s['viajes']->obtener($id2);$ok($cv['estado']==='CANCELADO'&&(int)$cv['id_usuario_cancelacion']===$admin&&$cv['motivo_cancelacion']!==null,'cancelación excepcional auditada');$rechaza(fn()=>$s['viajes']->cancelar($admin,$id2,'Repetida'),'cancelación repetida');
    $t=['accion'=>'preparar','actor'=>$admin,'entrada'=>$entrada(3,3)];$r=carrera04($cfg,[$t,$t]);sort($r);$ok($r===['CONFLICT','OK'],'preparación concurrente de recursos');
    $id3=$s['viajes']->preparar($admin,$entrada(4,4));$t=['viaje'=>$id3,'actor'=>$admin,'tarifa'=>$tarifa];$r=carrera04($cfg,[$t+['accion'=>'salir'],$t+['accion'=>'ocupar','asiento'=>1,'folio'=>'RACE-SALIDA']]);$ok($r[0]==='OK'&&in_array($r[1],['OK','CONFLICT'],true),'coordinación salida y ocupación');
    $ok($s['viajes']->obtener($id3)['estado']==='EN_CURSO','salida final tras carrera');
    $id4=$s['viajes']->preparar($admin,$entrada(5,5));$snapshot=$s['viajes']->obtener($id4);$db->exec("UPDATE ruta SET nombre='Nombre posterior de ensayo' WHERE id_ruta=$ruta");$db->exec("UPDATE parada p JOIN ruta_parada rp USING(id_parada) SET p.nombre=CONCAT(p.nombre,' posterior') WHERE rp.id_ruta=$ruta");
    $after=$s['viajes']->obtener($id4);$ok($snapshot['ruta']===$after['ruta']&&$snapshot['recorrido_historico']===$after['recorrido_historico'],'recorrido histórico inmutable frente a catálogo');
    foreach(['id_ruta'=>$ruta,'id_vehiculo'=>$vehiculos[5],'id_conductor'=>$conductores[5],'estado'=>'PREPARADO']as$c=>$f){$rows=$s['viajes']->listar(['vista'=>'todos',$c=>$f])['viajes'];$ok(count($rows)>0&&array_all($rows,fn($v)=>(string)$v[$c]===(string)$f),'filtro '.$c);}
    $ok($s['viajes']->listar(['fecha_desde'=>'2000-01-01','fecha_hasta'=>'2000-01-02'])['viajes']===[],'filtro periodo');
    $rechaza(fn()=>$s['viajes']->listar(['id_ruta'=>'1 OR 1=1']),'filtro manipulado');
    $demo=$plantilla;$demo['codigo']='ENSAYO_DEMO';$demo['demostrativa']='1';$demoId=$s['plantillas']->registrar($admin,$demo);
    $bad=$vdatos[7];unset($bad['estado']);$bad['id_plantilla']=(string)$demoId;$bad['configuracion_verificada']='1';$rechaza(fn()=>$s['vehiculos']->modificar($admin,$vehiculos[7],$bad),'plantilla demostrativa no verifica unidades');
    $id6=$s['viajes']->preparar($admin,$entrada(6,6));$db->exec('INSERT INTO mantenimiento(id_vehiculo,fecha_inicio,descripcion) VALUES('.$vehiculos[6].",'2026-01-01','Mantenimiento posterior a preparación')");
    $rechaza(fn()=>$s['viajes']->salir($admin,['id_viaje'=>$id6]),'mantenimiento sobrevenido bloquea salida');$ok($s['viajes']->obtener($id6)['estado']==='PREPARADO','salida fallida conserva preparación');
    $db->exec('UPDATE mantenimiento SET fecha_fin=fecha_inicio WHERE id_vehiculo='.$vehiculos[6]);$s['viajes']->cancelar($admin,$id6,'Ensayo finalizado');
    $db->exec("INSERT INTO ruta(codigo,nombre,id_tipo_servicio) VALUES('DIRECTO-S04','Directo de ensayo',".$directo.")");$rutaDirecta=(int)$db->lastInsertId();
    foreach([1,2]as$o){$parada=(int)$db->query('SELECT id_parada FROM ruta_parada WHERE id_ruta='.$ruta.' AND orden='.$o)->fetchColumn();$db->exec('INSERT INTO ruta_parada(id_ruta,id_parada,orden) VALUES('.$rutaDirecta.','.$parada.','.$o.')');}
    $entradaDirecta=$entrada(1,1);$entradaDirecta['id_ruta']=(string)$rutaDirecta;$idDirecto=$s['viajes']->preparar($admin,$entradaDirecta);$ok(count($s['disponibilidad']->consultar($idDirecto,1,2)['disponibles'])===2,'servicio directo controla capacidad');$rechaza(fn()=>$s['disponibilidad']->consultar($idDirecto,1,3),'directo sin destinos ajenos');
    $hoy=substr((new RelojOperacion())->ahora(),0,10);$tarifas=new SFATSA\Services\TarifaService(new SFATSA\Repositories\PdoTarifaRepository($db),new PdoCatalogoOperacionRepository($db),new OperacionSprint03Service(new PdoGestionUsuarioRepository($db)),new RelojOperacion());
    $tarifaEntrada=['id_ruta'=>(string)$ruta,'id_origen_ruta_parada'=>(string)$rp[0],'id_destino_ruta_parada'=>(string)$rp[1],'importe'=>'12.35','fecha_inicial'=>$hoy,'fecha_final'=>$hoy];
    $tarifaNueva=$tarifas->registrar($admin,$tarifaEntrada);$ok($tarifas->obtener($tarifaNueva)['importe']==='12.35','regresión tarifa monetaria exacta');$rechaza(fn()=>$tarifas->registrar($admin,$tarifaEntrada),'regresión tarifa superpuesta');$badTarifa=$tarifaEntrada;$badTarifa['importe']='12.355';$rechaza(fn()=>$tarifas->registrar($admin,$badTarifa),'regresión decimales inválidos');
    $store=new class implements SFATSA\Security\SessionStore {private array $d=[];public function obtener(string $c):mixed{return $this->d[$c]??null;}public function guardar(string $c,mixed $v):void{$this->d[$c]=$v;}public function quitar(string $c):void{unset($this->d[$c]);}public function limpiar():void{$this->d=[];}public function regenerar():void{}public function destruir():void{$this->d=[];}};
    $csrf=new CsrfService($store);$vista=new SFATSA\Http\Vista();$auth=new AutorizacionService();$actorfn=fn($rol,$id)=>new SFATSA\Models\UsuarioAutenticado($id,'ENSAYO','S04','ensayo',$rol);
    $control=fn($rol,$actor)=>new SFATSA\Controllers\ViajeController(fn()=>$actorfn($rol,$actor),fn()=>$s['viajes'],$csrf,$store,$vista,$auth,fn()=>$s['disponibilidad']);
    $cc=$control('CAJERO',$cajero);$ok($cc->listar(['vista'=>'todos']) ->estado===200,'cajero consulta preparados');$ok($cc->nuevo()->estado===403,'cajero no prepara');$ok($cc->salir(['csrf'=>$csrf->token(),'confirmacion'=>'1'],['id'=>$id4])->estado===403,'cajero no sale');$ok($cc->detalle(['id'=>$id])->estado===403,'cajero no consulta finalizados');
    $ac=$control('ADMINISTRADOR',$admin);$ok($ac->salir(['csrf'=>'invalido','confirmacion'=>'1'],['id'=>$id4])->estado===403,'CSRF salida');$ok($ac->detalle(['id'=>$id4])->estado===200,'detalle y mapa renderizados');$ok($ac->nuevo()->estado===200,'formulario preparación renderizado');$ok($ac->confirmarSalida(['id'=>$id4])->estado===200,'confirmación salida renderizada');
    $pc=new SFATSA\Controllers\PlantillaController(fn()=>$actorfn('ADMINISTRADOR',$admin),fn()=>$s['plantillas'],$csrf,$store,$vista,$auth);$ok($pc->listar()->estado===200&&$pc->nuevo()->estado===200,'vistas de plantillas');$ok($pc->registrar(['csrf'=>'invalido'])->estado===403,'CSRF plantilla');
    $export=dirname($cfg['datadir']).'/ui';mkdir($export);$pages=['viajes'=>$ac->listar(['vista'=>'todos']),'detalle'=>$ac->detalle(['id'=>$id4]),'preparar'=>$ac->nuevo(),'salida'=>$ac->confirmarSalida(['id'=>$id4]),'plantillas'=>$pc->listar(),'editor'=>$pc->nuevo(['id'=>$pid2]),'cajero'=>$cc->listar()];
    foreach($pages as$name=>$response){$ok($response->estado===200,'vista '.$name);file_put_contents($export.'/'.$name.'.html',$response->cuerpo);}
    $st=$db->prepare('SELECT id_viaje,salida_real,llegada_real,capacidad_al_salir,estado FROM viaje WHERE id_viaje IN ('.implode(',',array_column($historicos,'id_viaje')).') ORDER BY id_viaje');$st->execute();$ok($st->fetchAll()===$historicos,'cuatro viajes históricos intactos tras pruebas');
    // Fresh-install rehearsal in the SAME isolated instance only.
    $install=file_get_contents(dirname(__DIR__).'/database/install.sql');$install=preg_replace('/\b(CREATE DATABASE|USE) sfatza\b/','$1 sfatza_s04_install',$install);$install=preg_replace('/^--.*$/m','',$install);
    foreach(explode(';',$install)as$sql){if(trim($sql)!==''){$db->exec($sql);}}
    $ok((int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")->fetchColumn()===17,'instalación nueva completa');
    require_once dirname(__DIR__).'/app/Console/InstaladorEsquema.php';
    $db->exec('CREATE DATABASE sfatsa_s04_prefijo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');$db->exec('USE sfatsa_s04_prefijo');
    SFATSA\Console\InstaladorEsquema::instalar($db,dirname(__DIR__).'/database/install.sql');
    $ok((int)$db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()")->fetchColumn()===17,'instalación portable en base con prefijo');
    $rechaza(fn()=>SFATSA\Console\InstaladorEsquema::instalar($db,dirname(__DIR__).'/database/install.sql'),'instalador no sobreescribe base existente');
    $ok((int)$db->query("SELECT COUNT(*) FROM tipo_servicio WHERE codigo IN ('DIRECTO','PARADAS_CONTINUAS') AND controla_capacidad=1")->fetchColumn()===2,'catálogos instalados coherentes');
    $ok($db->query("SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='conductor' AND COLUMN_NAME='numero_licencia'")->fetchColumn()==='NO','licencia reconciliada');
    $ok((int)$db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='ruta' AND COLUMN_NAME='id_tipo_servicio') OR (TABLE_NAME='parada' AND COLUMN_NAME='nombre_normalizado'))")->fetchColumn()===2,'instalador incluye 004 y 005');
    echo json_encode(['resultado'=>'APROBADO','comprobaciones'=>$n,'carreras_reales'=>3,'vistas'=>count($pages),'ui'=>$export,'migraciones'=>hash('sha256',implode('',array_map(fn($f)=>file_get_contents($f),glob(dirname(__DIR__).'/database/migrations/20261202_*.up.sql'))))],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){if(isset($db)&&$db->inTransaction()){$db->rollBack();}fwrite(STDERR,'Sprint IV falló en '.($paso??'inicialización').': '.($e instanceof PDOException?'persistencia':($e instanceof RuntimeException&&!$e instanceof ErrorGestionSprint03?$e->getMessage():get_class($e)))."\n");exit(1);}
