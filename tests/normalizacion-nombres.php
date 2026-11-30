<?php

declare(strict_types=1);

// Únicamente repositorios en memoria: no abre PDO, no lee .env y no modifica datos reales.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/bootstrap-web.php';
require_once __DIR__ . '/Support/GestionUsuariosFicticia.php';
require_once __DIR__ . '/Support/ConductoresFicticios.php';
require_once __DIR__ . '/Support/HU04Ficticios.php';

use SFATSA\Services\{ConductorService, ErrorGestionConductores, ErrorGestionHU04, ErrorGestionUsuarios,
    NormalizacionNombres, OperacionAdministrativaService, ParadaService, RutaService, UsuarioService};

$checks = 0;
$assert = static function (bool $ok) use (&$checks): void {
    if (!$ok) throw new RuntimeException('Normalización: fallo en línea ' . debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line']);
    $checks++;
};
$rechazar = static function (Closure $accion, string $tipo) use ($assert): void {
    try { $accion(); throw new RuntimeException('Faltó el rechazo.'); }
    catch (Throwable $error) { $assert($error instanceof $tipo && $error->estado === 422); }
};

foreach ([
    ["  José\u{00A0}  María  ", 'JOSÉ MARÍA'],
    ["\tMaría\u{2003}\u{2003}de la\nPeña  ", 'MARÍA DE LA PEÑA'],
    ['  Güémez Muñoz  ', 'GÜÉMEZ MUÑOZ'],
    [" O'Connor  Jean-Luc ", "O'CONNOR JEAN-LUC"],
    ["Jose\u{0301}  Mun\u{0303}oz", 'JOSÉ MUÑOZ'],
] as [$entrada, $esperado]) {
    $assert(NormalizacionNombres::convertir($entrada) === $esperado);
}

$usuarios = new GestionUsuariosFicticia(); $antes = $usuarios->filas;
$u = new UsuarioService($usuarios);
$entrada = ['nombres' => '  José  Güémez ', 'apellidos' => ' Muñoz  de la Peña ', 'usuario' => 'Cuenta.Mixta',
    'id_rol' => '13', 'contrasena' => 'Clave Mixta-Á-123', 'confirmacion' => 'Clave Mixta-Á-123'];
$u->registrar(41, $entrada); $primero = $usuarios->filas[46];
$assert($primero['nombres'] === 'JOSÉ GÜÉMEZ' && $primero['apellidos'] === 'MUÑOZ DE LA PEÑA');
$assert($primero['usuario'] === 'Cuenta.Mixta' && password_verify($entrada['contrasena'], $primero['hash_contrasena']));
$assert(array_intersect_key($usuarios->filas, $antes) === $antes);
$u->registrar(41, array_replace($entrada, ['usuario' => 'Otra.Cuenta']));
$assert($usuarios->filas[47]['nombres'] === $primero['nombres'] && count($usuarios->filas) === 7);
$u->modificar(41, 46, array_replace($entrada, ['nombres' => '  irma  üna ', 'apellidos' => ' ñáñez ']));
$assert($usuarios->filas[46]['nombres'] === 'IRMA ÜNA' && $usuarios->filas[46]['apellidos'] === 'ÑÁÑEZ');
$assert($usuarios->filas[46]['hash_contrasena'] === $primero['hash_contrasena'] && $usuarios->filas[46]['usuario'] === 'Cuenta.Mixta');
$rechazar(fn () => $u->registrar(41, array_replace($entrada, ['usuario' => 'otra.nueva', 'nombres' => str_repeat('ß', 61)])), ErrorGestionUsuarios::class);

$conductores = new ConductoresFicticios(); $existentes = $conductores->filas;
$c = new ConductorService($conductores, new OperacionAdministrativaService(new AdministracionConductoresFicticia($usuarios, $conductores)));
$datos = ['nombres' => '  Ana María ', 'apellidos' => ' De  la Peña ', 'numero_licencia' => 'NORM0000000001', 'telefono' => null];
$c->registrar(41, $datos);
$c->registrar(41, array_replace($datos, ['numero_licencia' => 'NORM0000000002']));
$assert($conductores->filas[14]['nombres'] === 'ANA MARÍA' && $conductores->filas[14]['apellidos'] === 'DE LA PEÑA');
$assert($conductores->filas[15]['nombres'] === $conductores->filas[14]['nombres'] && count($conductores->filas) === 5);
$assert(array_intersect_key($conductores->filas, $existentes) === $existentes);
$rechazar(fn () => $c->registrar(41, array_replace($datos, ['numero_licencia' => 'NORM0000000003', 'nombres' => str_repeat('ß', 61)])), ErrorGestionConductores::class);

$d = new DatosHU04Ficticios(); $foto = $d->foto();
$ops = new OperacionAdministrativaService(new AdministracionHU04Ficticia($usuarios, $d));
$paradas = new ParadasHU04Ficticias($d); $p = new ParadaService($paradas, $ops);
$id = $p->registrar(41, ['nombre' => '  San  Sebastián  Etla ', 'referencia' => 'Frente al árbol']);
$assert($d->paradas[$id]['nombre'] === 'SAN SEBASTIÁN ETLA' && $d->paradas[$id]['referencia'] === 'Frente al árbol');
try { $p->registrar(41, ['nombre' => 'san sebastián etla']); throw new RuntimeException('Faltó duplicado de parada.'); }
catch (ErrorGestionHU04 $e) { $assert($e->estado === 409); }
$r = new RutaService(new RutasHU04Ficticias($d), $paradas, new AsociacionesHU04Ficticias($d), $ops, new TiposHU04Ficticios($d));
$ruta = ['codigo' => 'NORM-01', 'nombre' => '  Oaxaca  –  Güila ', 'id_tipo_servicio' => 1, 'origen' => 1, 'destino' => 2];
$idR = $r->registrar(41, $ruta, '1');
$idR2 = $r->registrar(41, array_replace($ruta, ['codigo' => 'NORM-02', 'origen' => 2, 'destino' => 1]), '1');
$assert($d->rutas[$idR]['nombre'] === 'OAXACA – GÜILA');
$assert($d->rutas[$idR2]['nombre'] === $d->rutas[$idR]['nombre'] && count($d->rutas) === 2);
$assert(array_intersect_key($d->paradas, $foto[0]) === $foto[0]);
echo "Normalización de nombres: {$checks} comprobaciones correctas; Unicode, límites, identidad y duplicados.\n";
