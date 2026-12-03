<?php
declare(strict_types=1);
ini_set('display_errors','0');ini_set('log_errors','0');ini_set('zend.exception_ignore_args','1');
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/sprint05-migrar.php';
require_once dirname(__DIR__).'/app/Repositories/ConnectionFactory.php';

function snapshot06(PDO $db,?array $columnas=null): array
{
    if($columnas===null){$columnas=[];foreach($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)as$t){if(!preg_match('/\A[a-z_]+\z/',$t)){throw new RuntimeException('Tabla no prevista.');}$columnas[$t]=$db->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_COLUMN);}}
    ksort($columnas);$hashes=[];$cantidades=[];
    foreach($columnas as$t=>$cols){if(!preg_match('/\A[a-z_]+\z/',$t)){throw new RuntimeException('Tabla inválida.');}foreach($cols as$c){if(!preg_match('/\A[a-z_]+\z/',$c)){throw new RuntimeException('Columna inválida.');}}
        $rows=$db->query('SELECT `'.implode('`,`',$cols).'` FROM `'.$t.'`')->fetchAll(PDO::FETCH_ASSOC);$encoded=array_map(fn($r)=>json_encode($r,JSON_THROW_ON_ERROR),$rows);sort($encoded,SORT_STRING);$hashes[$t]=hash('sha256',implode("\n",$encoded));$cantidades[$t]=count($rows);
    }return ['columnas'=>$columnas,'hashes'=>$hashes,'cantidades'=>$cantidades];
}
function esquema06(PDO $db): array
{
    $s=[];foreach($db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN)as$t){if(!preg_match('/\A[a-z_]+\z/',$t)){throw new RuntimeException('Tabla inválida.');}$s[$t]=hash('sha256',$db->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1]);}ksort($s);return $s;
}
function migracion06(): string {return dirname(__DIR__).'/database/migrations/20261202_009_sprint06.up.sql';}
function migrar06(PDO $db): void
{
    if($db->query("SHOW COLUMNS FROM venta LIKE 'id_usuario_solicitud_cancelacion'")->fetch()){throw new RuntimeException('009 ya iniciada/aplicada; inspeccionar antes de repetir.');}
    $collation=$db->query("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='venta' AND COLUMN_NAME='folio_venta'")->fetchColumn();
    if(!is_string($collation)||!preg_match('/\Autf8mb4_[a-z0-9_]+\z/',$collation)){throw new RuntimeException('Collation incompatible.');}
    $sql=str_replace('COLLATE=utf8mb4_unicode_ci','COLLATE='.$collation,file_get_contents(migracion06()));$sql=preg_replace('/^--.*$/m','',$sql);
    foreach(explode(';',$sql)as$q){if(trim($q)!==''){$db->exec($q);}}
}
function local06(): PDO {return (new SFATSA\Repositories\ConnectionFactory(hu04ConexionXampp()))->create();}
function drenar06(PDO $db): void
{
    $db->beginTransaction();$db->query("SELECT id_rol FROM rol WHERE nombre='ADMINISTRADOR' FOR UPDATE")->fetchAll();$db->query('SELECT id_usuario FROM usuario ORDER BY id_usuario FOR UPDATE')->fetchAll();$db->commit();
}
if(realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__){try{
    $modo=$argv[1]??'';$dir=directorioPrivadoDemo($argv[2]??'');$archivo=$dir.'/sfatza-pre-sprint06.sql';$marker=dirname(__DIR__).'/database/.sprint04-maintenance';
    if($modo==='--respaldar'){
        if(is_file($archivo)||is_file($marker)){throw new RuntimeException('Existe respaldo o mantenimiento previo.');}
        $db=local06();$cnf=$dir.'/conexion-efimera.cnf';
        try{
            if(file_put_contents($marker,'Respaldo Sprint VI',LOCK_EX)===false){throw new RuntimeException('No se pudo establecer mantenimiento.');}drenar06($db);$antes=snapshot06($db);$estructura=esquema06($db);
            $identidad=$db->query('SELECT @@datadir AS directorio,@@port AS puerto,VERSION() AS version')->fetch();
            if((int)$identidad['puerto']!==3306||count($estructura)!==18){throw new RuntimeException('Instancia o esquema no previsto.');}
            $cfg=hu04ConexionXampp();$esc=fn($v)=>'"'.str_replace(['\\','"'],['\\\\','\\"'],$v).'"';
            file_put_contents($cnf,"[client]\nhost=127.0.0.1\nport=3306\nprotocol=TCP\nuser=".$esc($cfg['username'])."\npassword=".$esc($cfg['password'])."\n");
            procesoDemo(['C:/Program Files/MariaDB 12.0/bin/mariadb-dump.exe','--defaults-file='.$cnf,'--single-transaction','--skip-lock-tables','--routines','--events','--triggers','--hex-blob','--databases','sfatza','--result-file='.$archivo],null,$dir.'/respaldo-diagnostico.txt');
            if(snapshot06($db)!==$antes||esquema06($db)!==$estructura||filesize($archivo)<1000){throw new RuntimeException('El respaldo no coincide.');}
            file_put_contents($dir.'/respaldo06.json',json_encode(['sha256'=>hash_file('sha256',$archivo),'snapshot'=>$antes,'estructura'=>$estructura,'identidad'=>$identidad,'fecha_utc'=>gmdate('c')],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
            echo json_encode(['respaldo'=>$archivo,'sha256'=>hash_file('sha256',$archivo),'tablas'=>18],JSON_UNESCAPED_SLASHES)."\n";
        }finally{if(is_file($cnf)){unlink($cnf);}if(is_file($marker)){unlink($marker);}}
    }elseif(in_array($modo,['--ensayar','--aplicar-local'],true)){
        $meta=json_decode(file_get_contents($dir.'/respaldo06.json'),true,64,JSON_THROW_ON_ERROR);$hash=hash_file('sha256',migracion06());
        if(!hash_equals($meta['sha256'],hash_file('sha256',$archivo))){throw new RuntimeException('Huella de respaldo incompatible.');}
        if($modo==='--ensayar'){$cfg=json_decode(trim(stream_get_contents(STDIN)),true,32,JSON_THROW_ON_ERROR);$db=conexionRestauracionDemo($cfg);}
        else{
            $r=json_decode(file_get_contents($dir.'/ensayo06.json'),true,32,JSON_THROW_ON_ERROR);$p=json_decode(file_get_contents($dir.'/pruebas06.json'),true,32,JSON_THROW_ON_ERROR);
            if(($r['migracion']??'')!==$hash||($r['respaldo']??'')!==$meta['sha256']||strtotime($r['fecha_utc'])<time()-43200||($p['resultado']??'')!=='APROBADO'||($p['migracion']??'')!==$hash){throw new RuntimeException('Falta ensayo reciente o pruebas aprobadas de esta migración.');}
            $db=local06();$identidad=$db->query('SELECT @@datadir AS directorio,@@port AS puerto,VERSION() AS version')->fetch();if($identidad!==$meta['identidad']||is_file($marker)){throw new RuntimeException('Instancia cambió o existe mantenimiento previo.');}
            if(file_put_contents($marker,'Migración Sprint VI',LOCK_EX)===false){throw new RuntimeException('No se pudo establecer mantenimiento.');}drenar06($db);
        }
        if(snapshot06($db)!==$meta['snapshot']||esquema06($db)!==$meta['estructura']){if($modo==='--aplicar-local'){unlink($marker);}throw new RuntimeException('Cambió el contenido o la estructura desde el respaldo. Repetir respaldo y ensayo.');}
        migrar06($db);
        if(snapshot06($db,$meta['snapshot']['columnas'])!==$meta['snapshot']){throw new RuntimeException('Revisar preservación; no retirar mantenimiento.');}
        $recibo=['migracion'=>$hash,'respaldo'=>$meta['sha256'],'fecha_utc'=>gmdate('c'),'registros_originales_conservados'=>true,'tablas'=>count(esquema06($db)),'claves_foraneas'=>(int)$db->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()")->fetchColumn()];
        file_put_contents($dir.($modo==='--ensayar'?'/ensayo06.json':'/aplicada06.json'),json_encode($recibo,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        if($modo==='--aplicar-local'){unlink($marker);}echo json_encode($recibo)."\n";
    }else{throw new RuntimeException('Modo no permitido.');}
}catch(Throwable $e){fwrite(STDERR,$e instanceof PDOException?'Operación SQL detenida. Inspeccionar antes de repetir.':($e instanceof RuntimeException?$e->getMessage():'Operación detenida.'));exit(1);}}
