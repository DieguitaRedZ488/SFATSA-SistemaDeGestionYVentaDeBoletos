<?php
declare(strict_types=1);
// CLI-only local migration. Credentials never enter argv or diagnostic output.
ini_set('display_errors','0');ini_set('log_errors','0');ini_set('zend.exception_ignore_args','1');
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/datos-demostracion-sprint03.php';

function hu04Snapshot(PDO $db,?array $originales=null): array
{
    $columnas=$originales??[];$hashes=[];$cantidades=[];
    if($originales===null){foreach(DatosDemostracionSprint03::TABLAS as$t){$columnas[$t]=$db->query("SHOW COLUMNS FROM `$t`")->fetchAll(PDO::FETCH_COLUMN);}}
    foreach($columnas as$t=>$cols){
        if(!preg_match('/^[a-z_]+$/D',$t)){throw new RuntimeException('Tabla no válida.');}
        // Capacity policy is the only intentional change to existing business values.
        $cols=array_values(array_diff($cols,$t==='tipo_servicio'?['controla_capacidad']:[]));
        foreach($cols as$c){if(!preg_match('/^[a-z_]+$/D',$c)){throw new RuntimeException('Columna no válida.');}}
        $rows=$db->query('SELECT `'.implode('`,`',$cols).'` FROM `'.$t.'`')->fetchAll(PDO::FETCH_ASSOC);
        $encoded=array_map(fn($r)=>json_encode($r,JSON_THROW_ON_ERROR),$rows);sort($encoded,SORT_STRING);
        $hashes[$t]=hash('sha256',implode("\n",$encoded));$cantidades[$t]=count($rows);
    }
    return ['columnas'=>$columnas,'hashes'=>$hashes,'cantidades'=>$cantidades];
}
function hu04EjecutarSql(PDO $db,string $archivo): void
{
    $sql=file_get_contents($archivo);
    if(basename($archivo)==='20261202_006_sprint04.up.sql'){
        $collation=$db->query("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='boleto' AND COLUMN_NAME='folio_boleto'")->fetchColumn();
        if(!is_string($collation)||!preg_match('/\Autf8mb4_[a-z0-9_]+\z/',$collation)){throw new RuntimeException('Collation de boletos no compatible.');}
        $sql=str_replace('COLLATE=utf8mb4_unicode_ci','COLLATE='.$collation,$sql);
    }
    $sql=preg_replace('/^--.*$/m','',$sql);
    foreach(explode(';',$sql)as$sentencia){if(trim($sentencia)!==''){$db->exec($sentencia);}}
}
function hu04Migrar(PDO $db): void
{
    if($db->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='plantilla_distribucion'")->fetchColumn()>0){throw new RuntimeException('006 ya iniciada o aplicada. Inspeccionar antes de repetir.');}
    if((int)$db->query('SELECT COUNT(*) FROM boleto')->fetchColumn()!==0){throw new RuntimeException('Hay boletos previos: requieren una migración histórica específica.');}
    if((int)$db->query('SELECT COUNT(*) FROM conductor WHERE numero_licencia IS NULL')->fetchColumn()!==0){throw new RuntimeException('Hay licencias pendientes; no se inventan valores.');}
    foreach(['id_vehiculo','id_conductor']as$c){if($db->query("SELECT $c FROM viaje WHERE estado='EN_CURSO' AND $c IS NOT NULL GROUP BY $c HAVING COUNT(*)>1 LIMIT 1")->fetch()){throw new RuntimeException('Recursos incompatibles en viajes existentes.');}}
    $tiene=(int)$db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='ruta' AND COLUMN_NAME='id_tipo_servicio'")->fetchColumn();
    if(!$tiene){if((int)$db->query('SELECT COUNT(*) FROM ruta')->fetchColumn()>0){throw new RuntimeException('Clasifique manualmente el servicio de las rutas existentes.');}$db->exec('ALTER TABLE ruta ADD id_tipo_servicio tinyint unsigned NOT NULL, ADD FOREIGN KEY(id_tipo_servicio) REFERENCES tipo_servicio(id_tipo_servicio) ON DELETE RESTRICT ON UPDATE RESTRICT');}
    $tiene=(int)$db->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='parada' AND COLUMN_NAME='nombre_normalizado'")->fetchColumn();
    if(!$tiene){if($db->query("SELECT 1 FROM parada GROUP BY UPPER(TRIM(REGEXP_REPLACE(nombre,'[[:space:]]+',' '))) HAVING COUNT(*)>1 LIMIT 1")->fetch()){throw new RuntimeException('Paradas duplicadas: revisión manual requerida.');}$db->exec("ALTER TABLE parada ADD nombre_normalizado varchar(360) GENERATED ALWAYS AS (UPPER(TRIM(REGEXP_REPLACE(nombre,'[[:space:]]+',' ')))) STORED, ADD UNIQUE KEY nombre(nombre_normalizado)");}
    hu04EjecutarSql($db,dirname(__DIR__).'/database/migrations/20261202_006_sprint04.up.sql');
}
function hu04ProbarExclusion(PDO $db): void
{
    $db->exec('CREATE TEMPORARY TABLE ensayo_exclusion LIKE boleto_tramo');
    $db->exec("INSERT INTO ensayo_exclusion(folio_boleto,id_viaje,numero_asiento,orden_tramo) VALUES('A',1,1,1),('B',1,1,2)");
    $rechazo=false;try{$db->exec("INSERT INTO ensayo_exclusion(folio_boleto,id_viaje,numero_asiento,orden_tramo) VALUES('C',1,1,1)");}catch(PDOException $e){if((int)($e->errorInfo[1]??0)===1062){$rechazo=true;}else{throw $e;}}
    if(!$rechazo){throw new RuntimeException('Falló la exclusión por segmento.');}
    $db->exec("UPDATE ensayo_exclusion SET estado='CANCELADO' WHERE folio_boleto='A'");
    $db->exec("INSERT INTO ensayo_exclusion(folio_boleto,id_viaje,numero_asiento,orden_tramo) VALUES('C',1,1,1)");
    $db->exec('DROP TEMPORARY TABLE ensayo_exclusion');
}
function hu04ConexionXampp(): array
{
    $archivo='C:/xampp/phpMyAdmin/config.inc.php';
    if(PHP_OS_FAMILY!=='Windows'||!is_file($archivo)){throw new RuntimeException('No existe la configuración administrativa local de XAMPP.');}
    $cfg=[];require $archivo;$candidatos=[];
    foreach(($cfg['Servers']??[])as$servidor){
        if(($servidor['auth_type']??'')==='config'&&in_array($servidor['host']??'localhost',['','localhost','127.0.0.1'],true)&&in_array((string)($servidor['port']??'3306'),['','3306'],true)&&isset($servidor['user'],$servidor['password'])&&$servidor['user']!==''&&$servidor['password']!==''){
            $candidatos[]=['host'=>'127.0.0.1','port'=>3306,'database'=>'sfatza','charset'=>'utf8mb4','username'=>$servidor['user'],'password'=>$servidor['password']];
        }
    }
    if(count($candidatos)!==1){throw new RuntimeException('No hay una conexión administrativa local inequívoca.');}
    return $candidatos[0];
}
if(realpath((string)($_SERVER['SCRIPT_FILENAME']??''))===__FILE__){
    try{
        $modo=$argv[1]??'';$dir=directorioPrivadoDemo($argv[2]??'');
        $sql=$dir.'/sfatza-pre-demo.sql';$meta=json_decode(file_get_contents($dir.'/respaldo.json'),true,64,JSON_THROW_ON_ERROR);
        if(!hash_equals($meta['sha256'],hash_file('sha256',$sql))){throw new RuntimeException('Huella del respaldo incompatible.');}
        $archivos=glob(dirname(__DIR__).'/database/migrations/20261202_*.up.sql');$migrationHash=hash('sha256',implode('',array_map(fn($f)=>file_get_contents($f),$archivos)));
        if($modo==='--ensayar'){
            $cfg=json_decode(trim(stream_get_contents(STDIN)),true,32,JSON_THROW_ON_ERROR);$db=conexionRestauracionDemo($cfg);
            $base=(new DatosDemostracionSprint03($db))->instantanea();
            if($base['estructura']!==$meta['instantanea']['estructura']||$base['cantidades']!==$meta['instantanea']['cantidades']){throw new RuntimeException('La restauración no coincide.');}
            $snapshot=hu04Snapshot($db);hu04Migrar($db);hu04ProbarExclusion($db);
            hu04EjecutarSql($db,dirname(__DIR__).'/database/migrations/20261202_007_ocupacion_por_tramo.up.sql');
            if(hu04Snapshot($db,$snapshot['columnas'])!==$snapshot){throw new RuntimeException('Se alteraron registros originales.');}
            $recibo=['sha256'=>$meta['sha256'],'migraciones'=>$migrationHash,'snapshot'=>$snapshot,'fecha_utc'=>gmdate('c'),'aislamiento'=>$cfg['id'],'exclusion'=>true,'restauracion'=>true];
            file_put_contents($dir.'/sprint04-ensayo.json',json_encode($recibo,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
            echo "Restauración, preservación de registros y migraciones 006/007 verificadas.\n";
        }elseif($modo==='--aplicar-local'){
            $recibo=json_decode(file_get_contents($dir.'/sprint04-ensayo.json'),true,64,JSON_THROW_ON_ERROR);
            $pruebas=json_decode(file_get_contents($dir.'/sprint04-pruebas.json'),true,32,JSON_THROW_ON_ERROR);
            if(($pruebas['resultado']??'')!=='APROBADO'||($pruebas['migraciones']??'')!==$migrationHash){throw new RuntimeException('Faltan pruebas funcionales aprobadas para estas migraciones.');}
            if(($recibo['sha256']??'')!==$meta['sha256']||($recibo['migraciones']??'')!==$migrationHash||empty($recibo['exclusion'])||strtotime($recibo['fecha_utc'])<time()-43200){throw new RuntimeException('Se necesita un ensayo reciente de estas mismas migraciones.');}
            require_once dirname(__DIR__).'/config/Environment.php';require_once dirname(__DIR__).'/app/Repositories/ConnectionFactory.php';$validar=require dirname(__DIR__).'/config/database.php';$entorno=dirname(__DIR__).'/.env';
            if(isset($argv[3])&&$argv[3]!=='--xampp-privada'){if(!str_starts_with($argv[3],'--conexion-privada=')){throw new RuntimeException('Argumento no permitido.');}$entorno=substr($argv[3],strlen('--conexion-privada='));if(!is_file($entorno)){throw new RuntimeException('No existe el archivo privado de conexión.');}}
            $envMigracion=new SFATSA\Config\Environment($entorno);
            if(($argv[3]??'')==='--xampp-privada'){$cfg=hu04ConexionXampp();}
            elseif(isset($argv[3])){
                // An explicitly supplied maintenance account may be administrative; never reuse it on the web.
                $cfg=['host'=>$envMigracion->get('DB_HOST','127.0.0.1'),'port'=>(int)$envMigracion->get('DB_PORT','3306'),'database'=>$envMigracion->get('DB_DATABASE','sfatza'),'charset'=>$envMigracion->get('DB_CHARSET','utf8mb4'),'username'=>$envMigracion->get('DB_USERNAME'),'password'=>$envMigracion->get('DB_PASSWORD')];
                if(!is_string($cfg['username'])||!preg_match('/\A[a-zA-Z0-9_]{1,80}\z/',$cfg['username'])||!is_string($cfg['password'])||str_contains($cfg['password'],"\0")||$cfg['charset']!=='utf8mb4'){throw new RuntimeException('Conexión privada de migración no válida.');}
            }else{$cfg=$validar($envMigracion);}
            if($cfg['host']!=='127.0.0.1'||$cfg['port']!==3306||$cfg['database']!=='sfatza'){throw new RuntimeException('Solo se permite la base local autorizada.');}
            $db=(new SFATSA\Repositories\ConnectionFactory($cfg))->create();
            $identidad=(new DatosDemostracionSprint03($db))->identidad();
            if((int)$identidad['puerto']!==3306||realpath($identidad['directorio'])!==realpath($meta['instantanea']['identidad']['directorio'])){throw new RuntimeException('La conexión administrativa no corresponde a la instancia respaldada.');}
            $privilegios=$db->query("SELECT PRIVILEGE_TYPE FROM information_schema.USER_PRIVILEGES UNION SELECT PRIVILEGE_TYPE FROM information_schema.SCHEMA_PRIVILEGES WHERE TABLE_SCHEMA=DATABASE()")->fetchAll(PDO::FETCH_COLUMN);
            if(array_diff(['SELECT','UPDATE','CREATE','ALTER','INDEX','REFERENCES'],$privilegios)!==[]){throw new RuntimeException('La cuenta local carece de permisos de migración. Use una conexión administrativa privada; no amplíe la cuenta web.');}
            if(hu04Snapshot($db)!==$recibo['snapshot']){throw new RuntimeException('Los datos cambiaron desde el respaldo. Repetir respaldo y ensayo.');}
            if((new DatosDemostracionSprint03($db))->instantanea()['estructura']!==$meta['instantanea']['estructura']){throw new RuntimeException('Cambió el esquema.');}
            // The application maintenance marker prevents new web requests during implicit-commit DDL.
            $marker=dirname(__DIR__).'/database/.sprint04-maintenance';
            if(file_put_contents($marker,'Migración local Sprint IV',LOCK_EX)===false){throw new RuntimeException('No se pudo establecer mantenimiento.');}
            // Existing writers finish before the schema change. Verify unchanged data once more.
            $db->beginTransaction();$db->query("SELECT id_rol FROM rol WHERE nombre='ADMINISTRADOR' FOR UPDATE")->fetch();
            if(hu04Snapshot($db)!==$recibo['snapshot']){throw new RuntimeException('Cambió el contenido antes del DDL.');}$db->commit();
            hu04Migrar($db);hu04EjecutarSql($db,dirname(__DIR__).'/database/migrations/20261202_007_ocupacion_por_tramo.up.sql');
            if(hu04Snapshot($db,$recibo['snapshot']['columnas'])!==$recibo['snapshot']){throw new RuntimeException('Revisar preservación: se mantiene mantenimiento.');}
            file_put_contents($dir.'/sprint04-aplicada.json',json_encode(['fecha_utc'=>gmdate('c'),'migraciones'=>$migrationHash,'registros_originales_conservados'=>true],JSON_PRETTY_PRINT));unlink($marker);
            echo "Migraciones locales aplicadas; registros originales conservados. Hosting sin cambios.\n";
        }else{throw new RuntimeException('Use --ensayar o --aplicar-local y el directorio privado.');}
    }catch(Throwable $e){fwrite(STDERR,$e instanceof PDOException?'La operación SQL se detuvo; no repetir sin inspección.':($e instanceof RuntimeException?$e->getMessage():'Se detuvo la migración.'));exit(1);}
}
