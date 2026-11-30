<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ini_set('display_errors','0');ini_set('log_errors','0');ini_set('zend.exception_ignore_args','1');
require_once dirname(__DIR__).'/app/bootstrap-web.php';
use SFATSA\Repositories\{PdoTarifaRepository,PdoCatalogoOperacionRepository,PdoGestionUsuarioRepository};
use SFATSA\Services\{TarifaService,OperacionSprint03Service,RelojOperacion,ErrorGestionSprint03};
$pdo=null;$creada=false;$checks=0;$exit=0;
$assert=static function(bool $ok)use(&$checks){if(!$ok)throw new RuntimeException('Comprobación mínima fallida.');$checks++;};
try{
    $cfg=json_decode((string)fgets(STDIN),true,32,JSON_THROW_ON_ERROR);$id=$cfg['id']??'';
    if(!is_string($id)||preg_match('/\A[a-f0-9]{32}\z/',$id)!==1||($cfg['pipe']??'')!=='SFATSA_S03_'.$id){throw new RuntimeException('Identidad inválida.');}
    $raiz=realpath(sys_get_temp_dir().'/sfatsa-s03-'.$id);$datos=realpath($cfg['datadir']);
    if(!$raiz||!$datos||realpath($raiz.'/data')!==$datos||trim(file_get_contents($raiz.'/identidad.txt'))!==$id){throw new RuntimeException('Temporal inválido.');}
    $pdo=new PDO('mysql:host=.;unix_socket=\\\\.\\pipe\\'.$cfg['pipe'].';charset=utf8mb4','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    $i=$pdo->query('SELECT DATABASE() db,@@socket pipe,@@port port,@@skip_networking sin_tcp,@@datadir datos,@@foreign_key_checks fk,@@check_constraint_checks ck')->fetch();
    if($i['db']!==null||$i['pipe']!==$cfg['pipe']||(int)$i['port']!==0||(int)$i['sin_tcp']!==1||realpath($i['datos'])!==$datos||(int)$i['fk']!==1||(int)$i['ck']!==1){throw new RuntimeException('Instancia no aislada.');}
    $base='sfatsa_s03_ensayo_'.$id;
    $sql=preg_replace('/^--.*$/m','',(string)file_get_contents(dirname(__DIR__).'/database/install.sql'));
    $sql=str_replace(['CREATE DATABASE sfatza','USE sfatza'],['CREATE DATABASE `'.$base.'`','USE `'.$base.'`'],$sql);
    foreach(explode(';',$sql)as$s){if(trim($s)!==''){$pdo->exec($s);$creada=true;}}
    if($pdo->query('SELECT DATABASE()')->fetchColumn()!==$base){throw new RuntimeException('Base de ensayo inválida.');}
    $pdo->exec('ALTER TABLE ruta ADD id_tipo_servicio TINYINT UNSIGNED NOT NULL');
    $pdo->exec("INSERT INTO usuario(id_usuario,id_rol,nombres,apellidos,usuario,hash_contrasena) VALUES(1,1,'DEMO','ENSAYO','demo','NO_ES_CREDENCIAL')");
    $pdo->exec("INSERT INTO ruta(id_ruta,codigo,nombre,id_tipo_servicio) VALUES(1,'C','CONTINUA',2),(2,'D','DIRECTA',1)");
    $pdo->exec("INSERT INTO parada(id_parada,nombre) VALUES(1,'ORIGEN'),(2,'INTERMEDIA'),(3,'DESTINO')");
    $pdo->exec('INSERT INTO ruta_parada(id_ruta_parada,id_ruta,id_parada,orden) VALUES(11,1,1,1),(12,1,2,2),(13,1,3,3),(21,2,1,1),(22,2,3,2)');
    $t=new TarifaService(new PdoTarifaRepository($pdo),new PdoCatalogoOperacionRepository($pdo),new OperacionSprint03Service(new PdoGestionUsuarioRepository($pdo)),new RelojOperacion(static fn()=>new DateTimeImmutable('2031-01-01T12:00:00-06:00')));
    $periodo=['fecha_inicial'=>'2031-01-01','fecha_final'=>'2031-01-31'];
    $directa=$t->registrar(1,$periodo+['id_ruta'=>2,'id_origen_ruta_parada'=>21,'id_destino_ruta_parada'=>22,'importe'=>'23.5']);$assert($t->obtener($directa)['importe']==='23.50');
    $fila=static fn($o,$d,$p)=>['id_origen_ruta_parada'=>$o,'id_destino_ruta_parada'=>$d,'importe'=>$p];
    $ids=$t->registrarLote(1,$periodo+['id_ruta'=>1,'trayectos'=>[$fila(11,12,'20'),$fila(11,13,'30.25')]]);$assert(count($ids)===2);
    $assert(count($t->trayectos(1)['trayectos'])===3);
    foreach([[$fila(12,13,'10'),$fila(11,12,'25')],[$fila(12,13,'10'),$fila(13,11,'25')]]as$n=>$lote){
        try{$t->registrarLote(1,$periodo+['id_ruta'=>1,'trayectos'=>$lote]);throw new RuntimeException('Faltó rechazo.');}catch(ErrorGestionSprint03 $e){$assert($e->estado===($n===0?409:422));}
        $assert((int)$pdo->query('SELECT COUNT(*) FROM tarifa')->fetchColumn()===3);
        $assert((int)$pdo->query('SELECT COUNT(*) FROM tarifa WHERE id_origen_ruta_parada=12 AND id_destino_ruta_parada=13')->fetchColumn()===0);
    }
    echo "Verificación mínima: $checks comprobaciones aprobadas; directa, lote válido y errores sin inserciones parciales. Instancia aislada sin TCP.\n";
}catch(Throwable){fwrite(STDERR,"Falló la verificación mínima aislada; sin detalles privados.\n");$exit=1;}
finally{if($pdo!==null&&$pdo->inTransaction())$pdo->rollBack();if($creada&&$pdo!==null){$actual=$pdo->query('SELECT DATABASE(),@@socket')->fetch(PDO::FETCH_NUM);if($actual[0]!==$base||$actual[1]!==$cfg['pipe'])throw new RuntimeException('No se permite retirar la base.');$pdo->exec('DROP DATABASE `'.$base.'`');}}
exit($exit);
