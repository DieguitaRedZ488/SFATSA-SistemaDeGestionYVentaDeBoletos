<?php
declare(strict_types=1);
ini_set('display_errors','0');ini_set('log_errors','0');ini_set('zend.exception_ignore_args','1');
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/app/bootstrap-web.php';require_once dirname(__DIR__).'/scripts/sprint06-migrar.php';
try{
    $env=new SFATSA\Config\Environment(dirname(__DIR__).'/.env');$validar=require dirname(__DIR__).'/config/database.php';$cfg=$validar($env);if($cfg['host']!=='127.0.0.1'||$cfg['port']!==3306||$cfg['database']!=='sfatza'){throw new RuntimeException();}
    $db=(new SFATSA\Repositories\ConnectionFactory($cfg))->create();$db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();$n=0;$ok=function(bool $v)use(&$n){if(!$v){throw new RuntimeException();}$n++;};
    $meta=json_decode(file_get_contents(directorioPrivadoDemo($argv[1]??'').'/respaldo06.json'),true,64,JSON_THROW_ON_ERROR);$ok(snapshot06($db,$meta['snapshot']['columnas'])===$meta['snapshot']);$ok(count(esquema06($db))===18);$ok((int)$db->query('SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()')->fetchColumn()===34);
    foreach(['venta','pago','boleto','boleto_tramo','reembolso','plantilla_distribucion']as$t){$ok((int)$db->query("SELECT COUNT(*) FROM $t")->fetchColumn()===0);}
    $ok((int)$db->query('SELECT COUNT(*) FROM vehiculo')->fetchColumn()===17);$ok((int)$db->query('SELECT COUNT(*) FROM vehiculo WHERE configuracion_verificada=1 OR id_plantilla IS NOT NULL')->fetchColumn()===0);$ok((int)$db->query('SELECT COUNT(*) FROM viaje')->fetchColumn()===4);
    $grants=implode(' ',$db->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN));$ok(!preg_match('/\b(ALL PRIVILEGES|ALTER|CREATE|DROP|GRANT OPTION)\b/i',$grants));
    $u=$db->query("SELECT r.nombre AS rol,MIN(u.id_usuario) AS id FROM usuario u JOIN rol r USING(id_rol) WHERE u.activo=1 GROUP BY r.nombre")->fetchAll(PDO::FETCH_KEY_PAIR);$db->rollBack();
    $repo=new SFATSA\Repositories\PdoVentaRepository($db);$reportes=new SFATSA\Services\ReportesService($repo);$periodo=['desde'=>'2000-01-01','hasta'=>substr((new SFATSA\Services\RelojOperacion())->ahora(),0,10)];
    $r=$reportes->financiero((int)$u['ADMINISTRADOR'],$periodo);$ok($r['totales']===['cobrado'=>'0.00','devuelto'=>'0.00','neto'=>'0.00','pendiente'=>'0.00']);$ok($r['contadores']===['ventas'=>0,'emitidos'=>0,'cancelados'=>0]);$ok($reportes->financiero((int)$u['CAJERO'],$periodo,true)['totales']['neto']==='0.00');$op=$reportes->operativo((int)$u['CHECADORA'],$periodo);$ok($op['total']===4);$ok(count($op['filas'])===4);$ok(count(array_filter($op['filas'],fn($j)=>$j['maxima']===null))===4);
    $ok((new SFATSA\Services\ConsultaComercialService($repo))->listar((int)$u['CAJERO'],$periodo)['total']===0);SFATSA\Config\Aplicacion::configurar($env);$dto=new SFATSA\Models\UsuarioAutenticado((int)$u['ADMINISTRADOR'],'Verificación','Lectura','lectura','ADMINISTRADOR');$html=(new SFATSA\Http\Vista())->renderizar('reportes/financiero',$r+['usuario'=>$dto,'token'=>str_repeat('0',64)]);$ok(str_contains($html,'No hay movimientos'));$ok(str_contains($html,'Reporte financiero'));
    echo "Sprint VI local: $n comprobaciones de solo lectura aprobadas; registros y privilegios web conservados.\n";
}catch(Throwable){if(isset($db)&&$db->inTransaction()){$db->rollBack();}fwrite(STDERR,"Se detuvo la comprobación local de solo lectura.\n");exit(1);}
