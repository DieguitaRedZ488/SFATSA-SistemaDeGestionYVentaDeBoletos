<?php
declare(strict_types=1);
ini_set('display_errors','0');ini_set('log_errors','0');ini_set('zend.exception_ignore_args','1');
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__).'/app/bootstrap-web.php';
require_once dirname(__DIR__).'/scripts/sprint05-migrar.php';
try{
    $validar=require dirname(__DIR__).'/config/database.php';$env=new SFATSA\Config\Environment(dirname(__DIR__).'/.env');$cfg=$validar($env);
    if($cfg['host']!=='127.0.0.1'||$cfg['port']!==3306||$cfg['database']!=='sfatza'){throw new RuntimeException();}
    $db=(new SFATSA\Repositories\ConnectionFactory($cfg))->create();$db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();$n=0;
    $ok=function(bool $v)use(&$n){if(!$v){throw new RuntimeException();}$n++;};
    $ok(count(esquema05($db))===18);$ok((int)$db->query("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()")->fetchColumn()===32);
    $meta=json_decode(file_get_contents(directorioPrivadoDemo($argv[1]??'').'/respaldo05.json'),true,64,JSON_THROW_ON_ERROR);
    $ok(snapshot05($db,$meta['snapshot']['columnas'])===$meta['snapshot']);
    foreach(['venta','pago','boleto','boleto_tramo']as$t){$ok((int)$db->query("SELECT COUNT(*) FROM $t")->fetchColumn()===0);}
    $ok((int)$db->query('SELECT COUNT(*) FROM vehiculo')->fetchColumn()===17);$ok((int)$db->query('SELECT COUNT(*) FROM vehiculo WHERE configuracion_verificada=1 OR id_plantilla IS NOT NULL')->fetchColumn()===0);
    $grants=$db->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN);$grantText=implode(' ',$grants);$ok(!preg_match('/\b(ALL PRIVILEGES|ALTER|CREATE|DROP|GRANT OPTION)\b/i',$grantText));
    $ventas=new SFATSA\Services\VentaService(new SFATSA\Repositories\PdoVentaRepository($db),new SFATSA\Services\RelojOperacion());$ok($ventas->preparados()===[]);$ok(count($ventas->metodos())===3);
    $u=$db->query("SELECT u.id_usuario,u.nombres,u.apellidos,u.usuario,r.nombre AS rol FROM usuario u JOIN rol r USING(id_rol) WHERE r.nombre='CAJERO' AND u.activo=1 LIMIT 1")->fetch();$ok(is_array($u));
    SFATSA\Config\Aplicacion::configurar($env);$dto=new SFATSA\Models\UsuarioAutenticado((int)$u['id_usuario'],$u['nombres'],$u['apellidos'],$u['usuario'],$u['rol']);
    $html=(new SFATSA\Http\Vista())->renderizar('ventas/listado',['usuario'=>$dto,'token'=>str_repeat('0',64),'viajes'=>[],'venta'=>null,'recientes'=>$ventas->recientes($dto->idUsuario)]);$ok(str_contains($html,'No hay viajes preparados'));$ok(str_contains($html,'Venta de boletos'));
    $ok(str_contains(SFATSA\Services\BoletoQrService::svg(str_repeat('0',64)),'<svg'));$ok($ventas->verificar(str_repeat('0',64))===null);
    $db->rollBack();echo "Sprint V local: $n comprobaciones de solo lectura aprobadas; datos originales y privilegios web conservados.\n";
}catch(Throwable){if(isset($db)&&$db->inTransaction()){$db->rollBack();}fwrite(STDERR,"Se detuvo la verificación local de solo lectura.\n");exit(1);}
