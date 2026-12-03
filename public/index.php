<?php

declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '0');
ini_set('zend.exception_ignore_args', '1');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");

try {
    if(is_file(dirname(__DIR__).'/database/.sprint04-maintenance')){http_response_code(503);header('Retry-After: 60');echo 'SFATSA: mantenimiento local en curso.';exit;}
    require_once dirname(__DIR__) . '/app/bootstrap-web.php';
    SFATSA\Config\Aplicacion::configurar(new SFATSA\Config\Environment(dirname(__DIR__).'/.env'));
    set_error_handler(static function (): never {
        throw new RuntimeException('No se pudo procesar la solicitud.');
    });
    $https = SFATSA\Config\Aplicacion::https() || isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== ''
        && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    $store = new SFATSA\Security\SesionPhp($https);
    $sesion = new SFATSA\Services\SesionService($store);
    $csrf = new SFATSA\Services\CsrfService($store);
    $conexion = null;
    $crearConexion = static function () use (&$conexion): PDO {
        if ($conexion === null) {
            require_once dirname(__DIR__) . '/config/Environment.php';
            $validarConfiguracion = require dirname(__DIR__) . '/config/database.php';
            $configuracion = $validarConfiguracion(new SFATSA\Config\Environment(dirname(__DIR__) . '/.env'));
            $conexion = (new SFATSA\Repositories\ConnectionFactory($configuracion))->create();
        }
        return $conexion;
    };
    $autenticacion = null;
    $crearAutenticacion = static function () use (&$autenticacion, $crearConexion): SFATSA\Services\AutenticacionService {
        $autenticacion ??= new SFATSA\Services\AutenticacionService(new SFATSA\Repositories\PdoUsuarioRepository($crearConexion()));
        return $autenticacion;
    };
    $controller = new SFATSA\Controllers\AutenticacionController(
        $sesion, $csrf, $crearAutenticacion, new SFATSA\Http\Vista(), new SFATSA\Services\AutorizacionService()
    );
    $routes = require dirname(__DIR__) . '/routes/web.php';
    $plantillasVehiculos = ['listado', 'formulario', 'confirmacion', 'estado', 'eliminar'];
    foreach ($plantillasVehiculos as $plantilla) {
        if (!is_file(dirname(__DIR__) . '/app/Views/vehiculos/' . $plantilla . '.php')) {
            foreach ([
                'vehiculos', 'vehiculos.registrar', 'vehiculos.revisar', 'vehiculos.confirmar',
                'vehiculos.cancelar', 'vehiculos.editar', 'vehiculos.estado', 'vehiculos.eliminar',
            ] as $rutaVehiculos) {
                unset($routes[$rutaVehiculos]);
            }
            break;
        }
    }
    $ruta = $_GET['ruta'] ?? 'login';
    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if(is_string($ruta) && in_array(explode('.',$ruta,2)[0],['operaciones','reportes'],true)){
        $crearRepo=static fn()=>new SFATSA\Repositories\PdoVentaRepository($crearConexion());
        $cc=new SFATSA\Controllers\ComercialController(static fn()=>$controller->usuarioActual(),static fn()=>new SFATSA\Services\ConsultaComercialService($crearRepo()),static fn()=>new SFATSA\Services\CancelacionService($crearRepo(),new SFATSA\Services\RelojOperacion()),static fn()=>new SFATSA\Services\ReportesService($crearRepo()),$csrf,$store,new SFATSA\Http\Vista());
        if(!isset($routes[$ruta])){$respuesta=new SFATSA\Http\Respuesta('Página no encontrada.',404);}elseif(!isset($routes[$ruta][$metodo])){$respuesta=new SFATSA\Http\Respuesta('Método no permitido.',405,['Allow'=>implode(', ',array_keys($routes[$ruta]))]);}else{$accion=$routes[$ruta][$metodo][1];$respuesta=$metodo==='POST'?$cc->$accion($_POST,$_GET):$cc->$accion($_GET);}
    } elseif(is_string($ruta) && in_array(explode('.',$ruta,2)[0],['ventas','boletos'],true)){
        $vc=new SFATSA\Controllers\VentaController(static fn()=>$controller->usuarioActual(),static fn()=>new SFATSA\Services\VentaService(new SFATSA\Repositories\PdoVentaRepository($crearConexion()),new SFATSA\Services\RelojOperacion()),$csrf,$store,new SFATSA\Http\Vista());
        if(!isset($routes[$ruta])){$respuesta=new SFATSA\Http\Respuesta('Página no encontrada.',404);}elseif(!isset($routes[$ruta][$metodo])){$respuesta=new SFATSA\Http\Respuesta('Método no permitido.',405,['Allow'=>implode(', ',array_keys($routes[$ruta]))]);}else{$accion=$routes[$ruta][$metodo][1];$respuesta=$metodo==='POST'?$vc->$accion($_POST,$_GET):$vc->$accion($_GET);}
    } elseif(is_string($ruta) && explode('.',$ruta,2)[0]==='plantillas'){
        $crearPlantillas=static function()use($crearConexion){$pdo=$crearConexion();return new SFATSA\Services\PlantillaService(new SFATSA\Repositories\PdoPlantillaRepository($pdo),new SFATSA\Services\OperacionSprint03Service(new SFATSA\Repositories\PdoGestionUsuarioRepository($pdo)),new SFATSA\Services\RelojOperacion());};
        $pc=new SFATSA\Controllers\PlantillaController(static fn()=>$controller->usuarioActual(),$crearPlantillas,$csrf,$store,new SFATSA\Http\Vista(),new SFATSA\Services\AutorizacionService());
        if(!isset($routes[$ruta])){$respuesta=new SFATSA\Http\Respuesta('Página no encontrada.',404);}elseif(!isset($routes[$ruta][$metodo])){$respuesta=new SFATSA\Http\Respuesta('Método no permitido.',405,['Allow'=>implode(', ',array_keys($routes[$ruta]))]);}else{$accion=$routes[$ruta][$metodo][1];$respuesta=$metodo==='POST'?$pc->$accion($_POST,$_GET):$pc->$accion($_GET);}
    } elseif (is_string($ruta) && SFATSA\Http\IntegracionSprint03::esRuta($ruta)) {
        $respuesta = SFATSA\Http\IntegracionSprint03::atender($routes, $ruta, $metodo, $_GET, $_POST,
            static fn (string $modulo) => SFATSA\Http\IntegracionSprint03::controlador(
                $modulo, static fn () => $controller->usuarioActual(), $crearConexion, $csrf, $store
            )
        );
    } elseif (is_string($ruta) && SFATSA\Http\IntegracionHU04::esRuta($ruta)) {
        $respuesta = SFATSA\Http\IntegracionHU04::atender($routes, $ruta, $metodo, $_GET, $_POST,
            static fn (string $modulo) => SFATSA\Http\IntegracionHU04::controlador(
                $modulo, static fn () => $controller->usuarioActual(), $crearConexion, $csrf, $store,
                new SFATSA\Http\Vista(), new SFATSA\Services\AutorizacionService()
            )
        );
    } elseif (!is_string($ruta) || !isset($routes[$ruta])) {
        $respuesta = $controller->mensaje('Página no encontrada', 'La página solicitada no está disponible.', 404);
    } elseif (!isset($routes[$ruta][$metodo])) {
        $respuesta = $controller->mensaje(
            'Método no permitido', 'La solicitud no utiliza el método permitido.', 405,
            ['Allow' => implode(', ', array_keys($routes[$ruta]))]
        );
    } else {
        $accion = $routes[$ruta][$metodo];
        if (is_array($accion)) {
            $servicioUsuarios = null;
            $crearUsuarios = static function () use (&$servicioUsuarios, $crearConexion): SFATSA\Services\UsuarioService {
                $servicioUsuarios ??= new SFATSA\Services\UsuarioService(new SFATSA\Repositories\PdoGestionUsuarioRepository($crearConexion()));
                return $servicioUsuarios;
            };
            if ($accion[0] === 'conductores') {
                $servicioConductores = null;
                $crearConductores = static function () use (&$servicioConductores, $crearConexion): SFATSA\Services\ConductorService {
                    if ($servicioConductores === null) {
                        $pdo = $crearConexion();
                        $servicioConductores = new SFATSA\Services\ConductorService(
                            new SFATSA\Repositories\PdoConductorRepository($pdo),
                            new SFATSA\Services\OperacionAdministrativaService(new SFATSA\Repositories\PdoGestionUsuarioRepository($pdo))
                        );
                    }
                    return $servicioConductores;
                };
                $gestionController = new SFATSA\Controllers\ConductorController(
                    static fn () => $controller->usuarioActual(), $crearConductores, $csrf, $store,
                    new SFATSA\Http\Vista(), new SFATSA\Services\AutorizacionService()
                );
            } elseif ($accion[0] === 'vehiculos') {
                $servicioVehiculos = null;
                $crearVehiculos = static function () use (&$servicioVehiculos, $crearConexion): SFATSA\Services\VehiculoService {
                    if ($servicioVehiculos === null) {
                        $pdo = $crearConexion();
                        $servicioVehiculos = new SFATSA\Services\VehiculoService(
                            new SFATSA\Repositories\PdoVehiculoRepository($pdo),
                            new SFATSA\Services\OperacionAdministrativaService(
                                new SFATSA\Repositories\PdoGestionUsuarioRepository($pdo)
                            ),
                            new SFATSA\Repositories\PdoPlantillaRepository($pdo)
                        );
                    }
                    return $servicioVehiculos;
                };
                $crearRegistroVehiculo = static function () use ($crearVehiculos, $store): SFATSA\Services\RegistroVehiculoService {
                    return new SFATSA\Services\RegistroVehiculoService($crearVehiculos(), $store);
                };
                $gestionController = new SFATSA\Controllers\VehiculoController(
                    static fn () => $controller->usuarioActual(), $crearVehiculos, $crearRegistroVehiculo,
                    $csrf, $store, new SFATSA\Http\Vista(), new SFATSA\Services\AutorizacionService()
                );
            } elseif ($accion[0] === 'usuarios') {
                $gestionController = new SFATSA\Controllers\UsuarioController(
                    static fn () => $controller->usuarioActual(), $crearUsuarios, $csrf, $store,
                    new SFATSA\Http\Vista(), new SFATSA\Services\AutorizacionService()
                );
            } else {
                $respuesta = $controller->mensaje('Página no encontrada', 'La página solicitada no está disponible.', 404);
            }
            if (isset($gestionController)) {
                $metodoGestion = $accion[1];
                $respuesta = $metodo === 'POST'
                    ? $gestionController->$metodoGestion($_POST, $_GET) : $gestionController->$metodoGestion($_GET);
            }
        } else {
            $respuesta = $metodo === 'POST' ? $controller->$accion($_POST) : $controller->$accion();
        }
    }
    $respuesta->enviar();
} catch (Throwable $error) {
    if(class_exists(SFATSA\Services\RegistroSeguro::class)){SFATSA\Services\RegistroSeguro::error('solicitud_fallida',$error);}
    http_response_code(503);
    // No registrar la excepción original: puede incluir configuración o argumentos.
    try {
        echo (new SFATSA\Http\Vista())->renderizar('mensaje', [
            'titulo' => 'Acceso temporalmente no disponible',
            'mensaje' => 'No se pudo procesar la solicitud. Intente nuevamente más tarde.',
        ]);
    } catch (Throwable) {
        echo 'SFATSA: servicio temporalmente no disponible.';
    }
} finally {
    unset($_POST['contrasena'], $_POST['confirmacion'],$_POST['autorizacion_clave']);
}
