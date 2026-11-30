<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/scripts/datos-demostracion-sprint03.php';
$checks = 0;
$assert = static function (bool $ok) use (&$checks): void {
    if (!$ok) { throw new RuntimeException('Aserción fallida en línea ' . debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line']); }
    $checks++;
};
$pdo = null;
try {
    $assert(opcionesRespaldoDemo(false) === ['--routines', '--triggers', '--events']);
    $assert(opcionesRespaldoDemo(true) === ['--skip-routines', '--skip-triggers', '--skip-events']);
    try { ejecutarHerramientaDemo(['demo', '--plan', '--solo-tablas']); throw new LogicException('La restricción de alcance debe acompañar un respaldo.'); }
    catch (RuntimeException) { $assert(true); }
    try { ejecutarHerramientaDemo(['demo', '--respaldar=x', '--solo-tablas=si']); throw new LogicException('El alcance debe ser una opción explícita sin valor.'); }
    catch (RuntimeException) { $assert(true); }
    $cfg = json_decode((string) fgets(STDIN), true, 32, JSON_THROW_ON_ERROR);
    $pdo = conexionRestauracionDemo($cfg, false);
    $assert($pdo->query('SELECT DATABASE()')->fetchColumn() === null);
    $assert((int) $pdo->query('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=\'sfatza\'')->fetchColumn() === 0);
    // Solo el servidor recién creado, sin TCP y con su directorio GUID verificado.
    $sql = preg_replace('/^--.*$/m', '', (string) file_get_contents(dirname(__DIR__) . '/database/install.sql'));
    foreach (explode(';', $sql) as $sentencia) { if (trim($sentencia) !== '') { $pdo->exec($sentencia); } }
    $pdo->exec('ALTER TABLE ruta ADD id_tipo_servicio TINYINT UNSIGNED NOT NULL,ADD CONSTRAINT fk_ruta_tipo_servicio FOREIGN KEY(id_tipo_servicio) REFERENCES tipo_servicio(id_tipo_servicio)');
    $pdo->exec("ALTER TABLE parada ADD nombre_normalizado VARCHAR(360) GENERATED ALWAYS AS (UPPER(TRIM(REGEXP_REPLACE(nombre,'[[:space:]]+',' ')))) PERSISTENT,ADD UNIQUE KEY nombre(nombre_normalizado)");
    $pdo->exec("INSERT INTO usuario(id_usuario,id_rol,nombres,apellidos,usuario,hash_contrasena) VALUES(1,1,'ADMIN','FICTICIO','admin_fixture','sin_credencial_utilizable')");
    $pdo->exec("INSERT INTO conductor(nombres,apellidos,numero_licencia) VALUES('CONSERVAR','INTACTO','CONSERVAR00001')");
    $pdo = conexionRestauracionDemo($cfg);
    $carga = new DatosDemostracionSprint03($pdo);
    $antes = $carga->instantanea(); $plan = $carga->ejecutar(false);
    $assert($carga->instantanea() === $antes);
    $assert($plan['nuevos'] === ['conductor' => 10, 'vehiculo' => 10, 'parada' => 21, 'ruta' => 8, 'ruta_parada' => 26, 'tarifa' => 24]);
    try { $carga->ejecutar(true, 99999); throw new LogicException('Faltó rechazar actor inexistente.'); }
    catch (RuntimeException) { $assert($carga->instantanea() === $antes); }
    $pdo->exec("INSERT INTO vehiculo(numero_economico,placa,descripcion,capacidad) VALUES('S03-DEMO-05','ERR-05-AA','CONSERVAR',20)");
    $conflicto = $carga->instantanea();
    try { $carga->ejecutar(true, 1); throw new LogicException('Faltó rechazar conflicto.'); }
    catch (RuntimeException) { $assert($carga->instantanea() === $conflicto && !$pdo->inTransaction()); }
    $pdo->exec("DELETE FROM vehiculo WHERE numero_economico='S03-DEMO-05'");
    $primera = $carga->ejecutar(true, 1); $despues = $carga->instantanea();
    $assert($primera['nuevos'] === $plan['nuevos']);
    $assert($despues['cantidades']['usuario'] === $antes['cantidades']['usuario']);
    $assert($despues['cantidades']['conductor'] === 11);
    foreach (['viaje','boleto','venta','reembolso','mantenimiento','rol','metodo_pago','tipo_servicio'] as $tabla) {
        $assert($despues['cantidades'][$tabla] === $antes['cantidades'][$tabla]);
    }
    $assert($despues['estructura'] === $antes['estructura']);
    $assert((int) $pdo->query("SELECT COUNT(*) FROM conductor WHERE nombres='CONSERVAR' AND apellidos='INTACTO' AND numero_licencia='CONSERVAR00001'")->fetchColumn() === 1);
    $assert((int) $pdo->query("SELECT COUNT(*) FROM conductor WHERE BINARY nombres='ÍÑIGO' AND BINARY apellidos='RAMÍREZ PEÑA'")->fetchColumn() === 1);
    $assert((int) $pdo->query("SELECT COUNT(*) FROM conductor WHERE numero_licencia NOT REGEXP '^[A-Z0-9]{14}$' AND numero_licencia LIKE 'S03DEMO%'")->fetchColumn() === 0);
    $assert((int) $pdo->query("SELECT COUNT(*) FROM vehiculo WHERE CHAR_LENGTH(placa)<>9 OR placa NOT REGEXP '^[A-Z0-9]+-[A-Z0-9]+-[A-Z0-9]+$' OR capacidad NOT BETWEEN 1 AND 30")->fetchColumn() === 0);
    $assert((int) $pdo->query("SELECT COUNT(*) FROM (SELECT r.id_ruta,t.nombre,COUNT(*) puntos FROM ruta r JOIN tipo_servicio t USING(id_tipo_servicio) JOIN ruta_parada rp USING(id_ruta) GROUP BY r.id_ruta,t.nombre HAVING puntos>5 OR puntos<2 OR (t.nombre='DIRECTO' AND puntos<>2)) x")->fetchColumn() === 0);
    $assert((int) $pdo->query('SELECT COUNT(*) FROM tarifa t JOIN ruta_parada o ON o.id_ruta_parada=t.id_origen_ruta_parada JOIN ruta_parada d ON d.id_ruta_parada=t.id_destino_ruta_parada JOIN ruta r ON r.id_ruta=o.id_ruta WHERE o.id_ruta<>d.id_ruta OR o.orden>=d.orden OR t.id_tipo_servicio<>r.id_tipo_servicio OR importe<=0')->fetchColumn() === 0);
    $assert((int) $pdo->query('SELECT COUNT(*) FROM tarifa a JOIN tarifa b ON a.id_tarifa<b.id_tarifa AND a.id_tipo_servicio=b.id_tipo_servicio AND a.id_origen_ruta_parada=b.id_origen_ruta_parada AND a.id_destino_ruta_parada=b.id_destino_ruta_parada AND a.vigente_desde<=b.vigente_hasta AND b.vigente_desde<=a.vigente_hasta')->fetchColumn() === 0);
    $hoy = new DateTimeImmutable('today', new DateTimeZone('America/Mexico_City'));
    foreach ([['vigente_hasta<?', $hoy->format('Y-m-d') . ' 00:00:00'], ['vigente_desde>?', $hoy->format('Y-m-d') . ' 23:59:59']] as [$condicion, $fecha]) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM tarifa WHERE ' . $condicion); $st->execute([$fecha]); $assert((int) $st->fetchColumn() === 8);
    }
    $segunda = $carga->ejecutar(true, 1); $assert(array_sum($segunda['nuevos']) === 0);
    $assert($carga->instantanea() === $despues);
    $assert(count($carga->auditarRutas()) === 8);
    $assert(count(array_filter($carga->auditarRutas(), static fn (array $r): bool => $r['avisos'] !== [])) === 0);
    $pdo->exec("INSERT INTO conductor(nombres,apellidos,numero_licencia) VALUES('OTRO','NUEVO','OTRO0000000001')");
    try { $carga->ejecutar(true, 1, $despues); throw new LogicException('Faltó rechazar respaldo desactualizado.'); }
    catch (RuntimeException) { $assert(!$pdo->inTransaction()); }
    echo "Datos de demostración: $checks comprobaciones aprobadas; plan sin escritura, rollback, integridad, clasificación e idempotencia. Instancia aislada sin TCP.\n";
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) { $pdo->rollBack(); }
    fwrite(STDERR, 'FALLO datos de demostración: ' . get_class($e) . ' línea ' . $e->getLine() . '. Sin detalles privados.' . "\n");
    exit(1);
}
