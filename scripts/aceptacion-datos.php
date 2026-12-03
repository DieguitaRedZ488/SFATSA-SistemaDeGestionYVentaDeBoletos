<?php
declare(strict_types=1);
// Herramienta local explícita: nunca usa la cuenta web para DDL ni toca el hosting.
ini_set('display_errors','0'); ini_set('log_errors','0'); ini_set('zend.exception_ignore_args','1');
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/sprint06-migrar.php';
require_once dirname(__DIR__).'/app/bootstrap-web.php';
require_once dirname(__DIR__).'/app/Console/InstaladorEsquema.php';
use SFATSA\Repositories\{PdoGestionUsuarioRepository,PdoPlantillaRepository,PdoViajeRepository,PdoCatalogoOperacionRepository,PdoVehiculoRepository,PdoVentaRepository};
use SFATSA\Services\{RelojOperacion,OperacionSprint03Service,OperacionAdministrativaService,PlantillaService,VehiculoService,ViajeService,VentaService,CancelacionService,ConsultaComercialService};
function guardarAceptacion(string $path,array $data): void {if(file_put_contents($path,json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),LOCK_EX)===false){throw new RuntimeException('No se guardó el recibo privado.');}}
try{
 $modo=$argv[1]??''; $dir=directorioPrivadoDemo($argv[2]??'');
 if(!in_array($modo,['--verificar-restauracion','--preparar','--verificar'],true)){throw new RuntimeException('Modo no permitido.');}
 $meta=json_decode(file_get_contents($dir.'/respaldo06.json'),true,64,JSON_THROW_ON_ERROR);
 if(!hash_equals($meta['sha256'],hash_file('sha256',$dir.'/sfatza-pre-sprint06.sql'))){throw new RuntimeException('Respaldo no verificable.');}
 if($modo==='--verificar-restauracion'){
  $cfg=json_decode(trim(stream_get_contents(STDIN)),true,32,JSON_THROW_ON_ERROR);$db=conexionRestauracionDemo($cfg);
  if(snapshot06($db)!==$meta['snapshot']||esquema06($db)!==$meta['estructura']){throw new RuntimeException('La restauración difiere del respaldo.');}
  guardarAceptacion($dir.'/restauracion-aceptacion.json',['respaldo'=>$meta['sha256'],'tablas'=>18,'claves_foraneas'=>34,'fecha_utc'=>gmdate('c')]);echo "Restauración aislada verificada: 18 tablas, datos y esquema coincidentes.\n";exit;
 }
 $ver=json_decode(file_get_contents($dir.'/restauracion-aceptacion.json'),true,32,JSON_THROW_ON_ERROR);
 if(($ver['respaldo']??'')!==$meta['sha256']){throw new RuntimeException('Falta restauración verificada.');}
 $original=local06();if(snapshot06($original)!==$meta['snapshot']||esquema06($original)!==$meta['estructura']){throw new RuntimeException('Cambió la base original; genere un respaldo nuevo.');}
 $base='sfatza_aceptacion';$cfg=hu04ConexionXampp();$cfg['database']=$base;$etapa='conexión';
 $ledger=$dir.'/aceptacion.json';
 if($modo==='--verificar'&&!is_file($ledger)){throw new RuntimeException('No hay preparación que verificar.');}
 if(!is_file($ledger)){
  if((int)$original->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='sfatza_aceptacion'")->fetchColumn()!==0){throw new RuntimeException('La base de aceptación ya existe sin recibo; no se sobrescribe.');}
  $original->exec('CREATE DATABASE sfatza_aceptacion CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
  $db=(new SFATSA\Repositories\ConnectionFactory($cfg))->create();SFATSA\Console\InstaladorEsquema::instalar($db,dirname(__DIR__).'/database/install.sql');
  $state=['version'=>1,'base'=>$base,'creado'=>date('c'),'respaldo'=>$meta['sha256'],'pasos'=>[],'cuentas'=>[]];
  foreach(['admin'=>'ADMINISTRADOR','checadora'=>'CHECADORA','cajero1'=>'CAJERO','cajero2'=>'CAJERO']as$nombre=>$rol){$state['cuentas'][$nombre]=['usuario'=>'demo_'.$nombre,'contrasena'=>'Aa!'.bin2hex(random_bytes(10)),'rol'=>$rol];}
  $state['db_password']=bin2hex(random_bytes(24));guardarAceptacion($ledger,$state);
 }else{$state=json_decode(file_get_contents($ledger),true,64,JSON_THROW_ON_ERROR);$db=(new SFATSA\Repositories\ConnectionFactory($cfg))->create();}
 if(($state['base']??'')!==$base||($state['version']??0)!==1){throw new RuntimeException('Recibo incompatible.');}
 if($modo==='--verificar'){
  if(empty($state['completo'])){throw new RuntimeException('Preparación incompleta.');}
  echo json_encode(['base'=>$base,'original_intacta'=>true,'tablas'=>count(esquema06($db)),'conteos'=>snapshot06($db)['cantidades']],JSON_UNESCAPED_SLASHES)."\n";exit;
 }
 if($modo!=='--preparar'){throw new RuntimeException('Use --preparar o --verificar.');}
 // Reejecutar no repone ni borra las modificaciones realizadas durante aceptación.
 if(!empty($state['completo'])){echo "Datos ya preparados; no se duplicaron ni restablecieron registros.\n";exit;}
 $once=function(string $nombre,callable $accion)use(&$state,$ledger,&$etapa){$etapa=$nombre;if(!array_key_exists($nombre,$state['pasos'])){$state['pasos'][$nombre]=$accion();guardarAceptacion($ledger,$state);}return $state['pasos'][$nombre];};
 $insert=function(string $sql,array $args=[])use($db):int{$q=$db->prepare($sql);$q->execute($args);return (int)$db->lastInsertId();};
 $ids=$once('catalogos',function()use($db,$state,$insert){
  $db->beginTransaction();try{$ids=[];
   foreach($state['cuentas']as$nombre=>$c){$ids[$nombre]=$insert("INSERT INTO usuario(id_rol,nombres,apellidos,usuario,hash_contrasena) SELECT id_rol,'DEMO ACEPTACIÓN',?, ?, ? FROM rol WHERE nombre=?",[strtoupper(str_replace(['1','2'],[' UNO',' DOS'],$nombre)),$c['usuario'],password_hash($c['contrasena'],PASSWORD_DEFAULT),$c['rol']]);}
   $tipos=$db->query('SELECT codigo,id_tipo_servicio FROM tipo_servicio')->fetchAll(PDO::FETCH_KEY_PAIR);$ids['tipos']=$tipos;$ids['rutas']=[];
   foreach(['DIRECTO'=>['DEMO-DIR','DEMO · Servicio directo',2],'PARADAS_CONTINUAS'=>['DEMO-CON','DEMO · Servicio continuo',4]]as$tipo=>[$codigo,$nombre,$n]){
    $r=$insert('INSERT INTO ruta(codigo,nombre,id_tipo_servicio) VALUES(?,?,?)',[$codigo,$nombre,$tipos[$tipo]]);$ids['rutas'][$tipo]=$r;$rp=[];
    for($i=1;$i<=$n;$i++){$p=$insert('INSERT INTO parada(nombre,referencia) VALUES(?,?)',['DEMO '.$codigo.' · Parada '.$i,'Dato ficticio de aceptación']);$rp[]=$insert('INSERT INTO ruta_parada(id_ruta,id_parada,orden) VALUES(?,?,?)',[$r,$p,$i]);}
    for($o=0;$o<$n-1;$o++){for($d=$o+1;$d<$n;$d++){$insert('INSERT INTO tarifa(id_tipo_servicio,id_origen_ruta_parada,id_destino_ruta_parada,importe,vigente_desde,vigente_hasta) VALUES(?,?,?,?,?,?)',[$tipos[$tipo],$rp[$o],$rp[$d],number_format(25*($d-$o),2,'.',''),'2026-01-01 00:00:00','2030-12-31 23:59:59']);}}
    foreach([['2025-01-01','2025-12-31'],['2031-01-01','2031-12-31']]as[$a,$b]){$insert('INSERT INTO tarifa(id_tipo_servicio,id_origen_ruta_parada,id_destino_ruta_parada,importe,vigente_desde,vigente_hasta) VALUES(?,?,?,?,?,?)',[$tipos[$tipo],$rp[0],$rp[$n-1],'99.00',$a.' 00:00:00',$b.' 23:59:59']);}
   }
   $db->commit();return $ids;
  }catch(Throwable $e){$db->rollBack();throw $e;}
 });
 $u=new PdoGestionUsuarioRepository($db);$p=new PdoPlantillaRepository($db);$j=new PdoViajeRepository($db);$clock=new RelojOperacion();$ops=new OperacionSprint03Service($u);
 $plantillas=new PlantillaService($p,$ops,$clock);$vehiculos=new VehiculoService(new PdoVehiculoRepository($db),new OperacionAdministrativaService($u),$p);$viajes=new ViajeService($j,new PdoCatalogoOperacionRepository($db),$ops,$clock,$p);
 $templates=[];
 foreach([4,6,8,12]as$cap){$templates[$cap]=$once('plantilla_'.$cap,function()use($plantillas,$ids,$cap){$map=[['fila'=>1,'columna'=>1,'tipo'=>'CONDUCTOR'],['fila'=>1,'columna'=>3,'tipo'=>'PUERTA']];for($n=1;$n<=$cap;$n++){$map[]=['fila'=>2+intdiv($n-1,$cap===6?3:2),'columna'=>$cap===6?[1,3,4][($n-1)%3]:($n%2?1:3),'tipo'=>'ASIENTO','numero'=>$n];}return $plantillas->registrar($ids['admin'],['codigo'=>'DEMO_ACEP_'.$cap,'nombre'=>'DEMO ACEPTACIÓN · '.$cap.' lugares ficticios','marca'=>'DEMO','modelo'=>'FICTICIO '.$cap,'capacidad'=>(string)$cap,'distribucion'=>json_encode($map,JSON_THROW_ON_ERROR),'demostrativa'=>'0']);});}
 $resources=[];
 for($i=1;$i<=9;$i++){$resources[$i]=$once('recurso_'.$i,function()use($db,$vehiculos,$ids,$templates,$insert,$i){$cap=$i%2?8:12;$economico='DEMO-ACEP-'.$i;
   $q=$db->prepare('SELECT id_vehiculo FROM vehiculo WHERE numero_economico=?');$q->execute([$economico]);$v=(int)$q->fetchColumn();if(!$v){$vehiculos->registrar($ids['admin'],['numero_economico'=>$economico,'placa'=>'SFD-00'.$i.'-A','descripcion'=>'DEMO ACEPTACIÓN · unidad ficticia, no pertenece a la flota','capacidad'=>(string)$cap,'estado'=>$i===8?'INACTIVO':'ACTIVO','marca'=>'DEMO','modelo'=>'FICTICIO '.$cap,'anio'=>'2026','id_plantilla'=>(string)$templates[$cap],'configuracion_verificada'=>'1'],'1');$q->execute([$economico]);$v=(int)$q->fetchColumn();}
   $licencia=sprintf('DEMOACEP%06d',$i);$q=$db->prepare('SELECT id_conductor FROM conductor WHERE numero_licencia=?');$q->execute([$licencia]);$c=(int)$q->fetchColumn();if(!$c){$c=$insert('INSERT INTO conductor(nombres,apellidos,numero_licencia,activo) VALUES(?,?,?,?)',['DEMO ACEPTACIÓN','CONDUCTOR '.['','UNO','DOS','TRES','CUATRO','CINCO','SEIS','SIETE','OCHO','NUEVE'][$i],$licencia,$i===8?0:1]);}
   if($i===9){$q=$db->prepare('SELECT COUNT(*) FROM mantenimiento WHERE id_vehiculo=?');$q->execute([$v]);if(!(int)$q->fetchColumn()){$insert('INSERT INTO mantenimiento(id_vehiculo,fecha_inicio,descripcion) VALUES(?,?,?)',[$v,'2026-01-01 00:00:00','DEMO · Mantenimiento vigente']);}}
   return ['vehiculo'=>$v,'conductor'=>$c];
 });}
 $trips=[];for($i=1;$i<=5;$i++){$trips[$i]=$once('viaje_'.$i,function()use($db,$viajes,$ids,$resources,$i){$q=$db->prepare('SELECT id_viaje FROM viaje WHERE id_vehiculo=? ORDER BY id_viaje LIMIT 1');$q->execute([$resources[$i]['vehiculo']]);$existing=(int)$q->fetchColumn();return $existing?:$viajes->preparar($ids['checadora'],['id_ruta'=>(string)$ids['rutas'][$i===2?'DIRECTO':'PARADAS_CONTINUAS'],'id_vehiculo'=>(string)$resources[$i]['vehiculo'],'id_conductor'=>(string)$resources[$i]['conductor']]);});}
 $repo=new PdoVentaRepository($db);$saleService=new VentaService($repo,$clock);$cancel=new CancelacionService($repo,$clock);$consulta=new ConsultaComercialService($repo);$cred=['autorizador'=>$state['cuentas']['admin']['usuario'],'autorizacion_clave'=>$state['cuentas']['admin']['contrasena']];
 foreach(['efectivo'=>[1,1,[1,2],1,4,1],'tarjeta'=>[2,2,[1],1,2,2],'transferencia'=>[1,1,[3],1,4,3],'pendiente'=>[3,1,[1],1,4,1],'devuelta'=>[3,2,[2],1,4,2],'curso'=>[4,1,[1],1,4,1],'finalizado'=>[5,2,[1],1,4,3],'tramo_ab'=>[1,1,[4],1,2,1],'tramo_bc'=>[1,2,[4],2,3,2]]as$nombre=>[$t,$c,$seats,$o,$d,$m]){
  $once('venta_'.$nombre,function()use($db,$saleService,$ids,$trips,$nombre,$t,$c,$seats,$o,$d,$m){$actor=$ids['cajero'.$c];$key=hash('sha256','SFATSA_ACEPTACION_V1_'.$nombre);$q=$db->prepare('SELECT folio_venta FROM venta WHERE id_cajero=? AND solicitud_clave=?');$q->execute([$actor,$key]);$exist=$q->fetchColumn();if($exist){return $exist;}$revision=$saleService->revisar(['id_viaje'=>(string)$trips[$t],'origen'=>(string)$o,'destino'=>(string)$d,'asientos'=>array_map('strval',$seats),'id_metodo_pago'=>(string)$m,'recibido'=>$m===1?'500.00':'','referencia'=>$m!==1?'DEMO ACEPTACIÓN '.$nombre:'']);return $saleService->confirmar($actor,$revision,$key)['folio_venta'];});
 }
 foreach(['pendiente','devuelta']as$nombre){$once('cancelacion_'.$nombre,function()use($consulta,$cancel,$ids,$state,$nombre,$cred){$folio=$state['pasos']['venta_'.$nombre];if($consulta->detalle($ids['admin'],$folio)['estado']!=='CANCELADA'){$cancel->cancelar($ids['admin'],$folio,'DEMO · Cancelación para aceptación',$cred);}return true;});}
 $once('reembolso',function()use($consulta,$cancel,$ids,$state,$cred){$folio=$state['pasos']['venta_devuelta'];if(!$consulta->detalle($ids['admin'],$folio)['id_reembolso']){$cancel->reembolsar($ids['cajero2'],$folio,['id_metodo_pago'=>'3','motivo'=>'DEMO · Devolución efectuada','referencia'=>'DEMO-REEMBOLSO','entregado'=>'1'],$cred);}return true;});
 $once('estados',function()use($viajes,$ids,$trips,$consulta,$cancel,$cred){foreach([4,5]as$i){if($viajes->obtener($trips[$i])['estado']==='PREPARADO'){$viajes->salir($ids['checadora'],['id_viaje'=>$trips[$i]]);}}if($viajes->obtener($trips[5])['estado']==='EN_CURSO'){$viajes->llegar($ids['checadora'],$trips[5]);}if($viajes->obtener($trips[3])['estado']==='PREPARADO'){$preview=$consulta->viaje($ids['admin'],$trips[3]);$cancel->cancelarViaje($ids['admin'],$trips[3],'DEMO · Avería ficticia',$preview['huella'],$cred);}return true;});
 $etapa='configuración privada';
 if(!is_file($dir.'/env-original.txt')){copy(dirname(__DIR__).'/.env',$dir.'/env-original.txt');}
 $sqlUser="'sfatsa_aceptacion_app'@'localhost'";
 $exists=$original->query("SELECT COUNT(*) FROM mysql.user WHERE User='sfatsa_aceptacion_app' AND Host='localhost'")->fetchColumn();
 if(!(int)$exists){$original->exec('CREATE USER '.$sqlUser.' IDENTIFIED BY '.$original->quote($state['db_password']));$original->exec('GRANT SELECT,INSERT,UPDATE,DELETE ON sfatza_aceptacion.* TO '.$sqlUser);}
 $webCfg=$cfg;$webCfg['username']='sfatsa_aceptacion_app';$webCfg['password']=$state['db_password'];$web=(new SFATSA\Repositories\ConnectionFactory($webCfg))->create();$grants=$web->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);foreach($grants as$g){if(str_contains($g,'ALL PRIVILEGES')||str_contains($g,'GRANT OPTION')){throw new RuntimeException('Cuenta web con privilegios excesivos.');}}
 if(snapshot06($original)!==$meta['snapshot']||esquema06($original)!==$meta['estructura']){throw new RuntimeException('La base original cambió.');}
 $env="APP_URL=http://sfatsa.test\nAPP_ENV=acceptance\nDB_HOST=127.0.0.1\nDB_PORT=3306\nDB_DATABASE=sfatza_aceptacion\nDB_CHARSET=utf8mb4\nDB_USERNAME=sfatsa_aceptacion_app\nDB_PASSWORD=".$state['db_password']."\n";
 file_put_contents(dirname(__DIR__).'/.env',$env,LOCK_EX);
 $state['completo']=true;$state['conteos']=snapshot06($db)['cantidades'];guardarAceptacion($ledger,$state);
 $accesos="SFATSA · ACCESO LOCAL DE ACEPTACIÓN\nhttp://sfatsa.test/\nDatos ficticios; no compartir ni subir al hosting.\n\n";
 foreach($state['cuentas']as$c){$accesos.=$c['rol']."\nUsuario: ".$c['usuario']."\nContraseña: ".$c['contrasena']."\n\n";}
 file_put_contents($dir.'/accesos-locales.txt',$accesos,LOCK_EX);
 echo json_encode(['base'=>$base,'original_intacta'=>true,'accesos_privados'=>$ledger,'conteos'=>$state['conteos']],JSON_UNESCAPED_SLASHES)."\n";
}catch(Throwable $e){fwrite(STDERR,'Preparación detenida en '.($etapa??'verificación').': '.($e instanceof PDOException?'error de persistencia; no se muestran datos privados':$e->getMessage())."\n");exit(1);}
