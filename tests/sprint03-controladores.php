<?php

declare(strict_types=1);

// Controladores, rutas y vistas reales; servicios con repositorios exclusivamente en memoria.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/bootstrap-web.php';
require_once __DIR__ . '/Support/GestionUsuariosFicticia.php';
require_once __DIR__ . '/Support/OperacionFicticia.php';

use SFATSA\Controllers\TarifaController;
use SFATSA\Http\{IntegracionSprint03, Vista};
use SFATSA\Models\UsuarioAutenticado;
use SFATSA\Services\{AutorizacionService, CsrfService, OperacionSprint03Service, RelojOperacion, TarifaService};

$checks = 0;
$assert = static function (bool $ok) use (&$checks): void {
    if (!$ok) throw new RuntimeException('Controladores Sprint III: fallo en línea ' . debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]['line']);
    $checks++;
};
$doc = static function (string $html): DOMXPath {
    $documento = new DOMDocument(); @$documento->loadHTML('<?xml encoding="UTF-8">' . $html);
    return new DOMXPath($documento);
};

try {
    $usuarios = new GestionUsuariosFicticia(); $catalogos = new CatalogosOperacionFicticios();
    $repo = new TarifasOperacionFicticias(); $store = new SesionGestionFicticia(); $csrf = new CsrfService($store);
    $reloj = new RelojOperacion(static fn () => new DateTimeImmutable('2026-12-01T01:05:00Z'));
    $servicio = new TarifaService($repo, $catalogos, new OperacionSprint03Service($usuarios), $reloj);
    $actor = new UsuarioAutenticado(41, 'Persona', 'Prueba', 'admin', 'ADMINISTRADOR');
    $fabricaciones = 0;
    $actual = static function () use (&$actor) { return $actor; };
    $crear = static function () use ($servicio, &$fabricaciones): TarifaService { $fabricaciones++; return $servicio; };
    $controller = new TarifaController($actual, $crear, $csrf, $store, new Vista(), new AutorizacionService());
    $routes = require dirname(__DIR__) . '/routes/web.php';
    $datos = ['id_ruta' => 1, 'id_tipo_servicio' => 1, 'id_origen_ruta_parada' => 11, 'id_destino_ruta_parada' => 12,
        'importe' => '23.50', 'fecha_inicial' => '2026-11-30', 'fecha_final' => '2026-12-01'];
    $id = $servicio->registrar(41, $datos); $tarifa = $servicio->obtener($id); $foto = $repo->filas;
    $token = $csrf->token();
    $post = ['csrf' => $token, 'version' => $tarifa['version'], 'confirmacion' => '1'];

    // La fecha nueva sale del reloj CDMX, aunque PHP o la fuente estén en UTC.
    $respuesta = $controller->nuevo(); $x = $doc($respuesta->cuerpo);
    $assert($respuesta->estado === 200);
    $assert($x->query('//input[@name="fecha_inicial" and @value="2026-11-30" and @min="2026-11-30"]')->length === 1);
    $assert($x->query('//input[@id="servicio_informativo" and @readonly and not(@name)]')->length === 1);
    $assert($x->query('//input[@name="id_tipo_servicio" and @type="hidden"]')->length === 1);
    $assert($x->query('//select[@name="id_tipo_servicio"]')->length === 0);
    $assert($repo->filas === $foto);
    $x = $doc($controller->editar(['id' => $id])->cuerpo);
    $assert($x->query('//input[@id="servicio_informativo" and @readonly and @value="Directo"]')->length === 1);
    $assert($x->query('//input[@name="id_tipo_servicio" and @type="hidden" and @value="1"]')->length === 1);

    // GET es sólo confirmación: incluso parámetros que imitan un POST no eliminan.
    $respuesta = IntegracionSprint03::atender($routes, 'tarifas.eliminar', 'GET', ['id' => $id] + $post, [], static fn () => $controller);
    $x = $doc($respuesta->cuerpo);
    $assert($respuesta->estado === 200 && $repo->filas === $foto);
    $assert($x->query('//form[@method="post" and contains(@action,"tarifas.eliminar")]')->length === 1);
    $assert($x->query('//input[@name="csrf" and @type="hidden"]')->length >= 1);
    $assert($x->query('//input[@name="version" and @value="' . $tarifa['version'] . '"]')->length === 1);
    $assert($x->query('//input[@name="confirmacion" and @type="checkbox" and @required]')->length === 1);
    foreach (['DELETE', 'PUT', 'PATCH'] as $metodo) {
        $respuesta = IntegracionSprint03::atender($routes, 'tarifas.eliminar', $metodo, ['id' => $id], $post,
            static fn () => throw new RuntimeException('No construir controlador para método inválido.'));
        $assert($respuesta->estado === 405 && $repo->filas === $foto);
    }

    // CSRF se comprueba antes de fabricar el servicio o consultar el registro.
    $antes = $fabricaciones;
    foreach ([[], ['csrf' => 'inválido'], ['csrf' => ['inválido']]] as $entrada) {
        $respuesta = $controller->eliminar($entrada, ['id' => $id]);
        $assert($respuesta->estado === 403 && $repo->filas === $foto && $fabricaciones === $antes);
    }
    foreach ([null, '0', 1, [], false] as $confirmacion) {
        $respuesta = $controller->eliminar(array_replace($post, ['confirmacion' => $confirmacion]), ['id' => $id]);
        $assert($respuesta->estado === 422 && $repo->filas === $foto);
    }
    foreach ([null, '', str_repeat('0', 64), []] as $version) {
        $respuesta = $controller->eliminar(array_replace($post, ['version' => $version]), ['id' => $id]);
        $assert($respuesta->estado === 409 && $repo->filas === $foto);
    }
    $repo->filas[$id]['importe'] = '24.00'; $concurrente = $repo->filas;
    $assert($controller->eliminar($post, ['id' => $id])->estado === 409 && $repo->filas === $concurrente);
    $repo->filas = $foto;
    $respuesta = $controller->eliminar($post + ['importe' => '0.01'], ['id' => $id]);
    $assert($respuesta->estado === 422 && $repo->filas === $foto);
    $assert($controller->eliminar($post, ['id' => []])->estado === 400 && $repo->filas === $foto);

    // CHECADORA y CAJERO no adquieren permisos de tarifas por conocer la URL o token.
    foreach ([[43, 'CHECADORA'], [42, 'CAJERO']] as [$idActor, $rol]) {
        $actor = new UsuarioAutenticado($idActor, 'Persona', 'Prueba', 'operador', $rol); $antes = $fabricaciones;
        $assert($controller->confirmarEliminacion(['id' => $id])->estado === 403);
        $assert($controller->eliminar($post, ['id' => $id])->estado === 403);
        $assert($repo->filas === $foto && $fabricaciones === $antes);
    }
    $actor = null; $antes = $fabricaciones;
    $assert($controller->confirmarEliminacion(['id' => $id])->estado === 303);
    $assert($controller->eliminar($post, ['id' => $id])->estado === 303);
    $assert($repo->filas === $foto && $fabricaciones === $antes);

    $actor = new UsuarioAutenticado(41, 'Persona', 'Prueba', 'admin', 'ADMINISTRADOR');
    $repo->boletos[$id] = 'CANCELADO';
    $respuesta = $controller->eliminar($post, ['id' => $id]);
    $assert($respuesta->estado === 409 && str_contains($respuesta->cuerpo, 'boletos asociados') && $repo->filas === $foto);
    unset($repo->boletos[$id]); $repo->dependenciasSeguras = false;
    $assert($controller->eliminar($post, ['id' => $id])->estado === 503 && $repo->filas === $foto);
    $repo->dependenciasSeguras = true;

    // Revocación real entre autorización de pantalla y escritura: el servicio revalida.
    $usuarios->filas[41]['id_rol'] = 13;
    $assert($controller->eliminar($post, ['id' => $id])->estado === 403 && $repo->filas === $foto);
    $usuarios->filas[41]['id_rol'] = 7;
    $usuarios->filas[41]['activo'] = 0;
    $assert($controller->eliminar($post, ['id' => $id])->estado === 403 && $repo->filas === $foto);
    $usuarios->filas[41]['activo'] = 1;

    $respuesta = IntegracionSprint03::atender($routes, 'tarifas.eliminar', 'POST', ['id' => $id], $post, static fn () => $controller);
    $assert($respuesta->estado === 303 && $respuesta->cabeceras['Location'] === '/?ruta=tarifas');
    $assert(!isset($repo->filas[$id]) && $repo->boletos === []);
    $assert($controller->eliminar($post, ['id' => $id])->estado === 404);
    $assert(!$usuarios->enTransaccion());
    echo "Controladores Sprint III: {$checks} comprobaciones correctas; eliminación, CSRF, roles, métodos y formulario sin datos reales.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'FALLO controladores Sprint III: ' . get_class($error) . ' ' . $error->getMessage() . ' en ' . $error->getLine() . "\n");
    exit(1);
}
