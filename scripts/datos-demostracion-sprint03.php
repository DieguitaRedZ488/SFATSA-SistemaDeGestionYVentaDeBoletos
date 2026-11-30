<?php

declare(strict_types=1);

// Herramienta de mantenimiento local: nunca se incluye desde el punto de entrada web.
ini_set('display_errors', '0');
ini_set('log_errors', '0');
ini_set('zend.exception_ignore_args', '1');
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/** Carga aditiva. No contiene UPDATE/DELETE, migraciones ni escrituras en usuarios. */
final class DatosDemostracionSprint03
{
    public const TABLAS = ['boleto', 'conductor', 'mantenimiento', 'metodo_pago', 'parada', 'reembolso', 'rol',
        'ruta', 'ruta_parada', 'tarifa', 'tipo_servicio', 'usuario', 'vehiculo', 'venta', 'viaje'];
    private int $virtual = -1;
    private array $insertados = [];
    private array $reutilizados = [];

    public function __construct(private readonly PDO $pdo) {}

    public function identidad(): array
    {
        $fila = $this->pdo->query('SELECT DATABASE() base, VERSION() version, @@port puerto, @@hostname servidor,
            @@datadir directorio, @@foreign_key_checks fk, @@check_constraint_checks comprobaciones')->fetch(PDO::FETCH_ASSOC);
        if ($fila['base'] !== 'sfatza' || !str_starts_with($fila['version'], '12.0.')
            || (int) $fila['fk'] !== 1 || (int) $fila['comprobaciones'] !== 1) {
            throw new RuntimeException('La identidad o las restricciones de la base no coinciden con el entorno esperado.');
        }
        return $fila;
    }

    /** Solo metadatos y recuentos; no consulta contraseñas, hashes ni tokens. */
    public function instantanea(): array
    {
        $identidad = $this->identidad();
        $tablas = $this->pdo->query('SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE=\'BASE TABLE\' ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_COLUMN);
        if ($tablas !== self::TABLAS) { throw new RuntimeException('El conjunto de tablas no coincide; revisar el esquema antes de continuar.'); }
        $columnas = $this->pdo->query('SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,GENERATION_EXPRESSION
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,ORDINAL_POSITION')->fetchAll(PDO::FETCH_ASSOC);
        $claves = $this->pdo->query('SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME
            FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE()
            ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION')->fetchAll(PDO::FETCH_ASSOC);
        $motores = $this->pdo->query('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($motores as $motor) {
            if ($motor['ENGINE'] !== 'InnoDB') { throw new RuntimeException('La carga exige exclusivamente tablas InnoDB.'); }
        }
        $campos = array_map(static fn (array $c): string => $c['TABLE_NAME'] . '.' . $c['COLUMN_NAME'], $columnas);
        if (!in_array('ruta.id_tipo_servicio', $campos, true) || !in_array('parada.nombre_normalizado', $campos, true)) {
            throw new RuntimeException('Faltan los campos de las migraciones 004/005; no se ejecutan migraciones automáticamente.');
        }
        $referencias = [];
        foreach ($claves as $clave) {
            if ($clave['REFERENCED_TABLE_NAME'] !== null) {
                $referencias[] = $clave['TABLE_NAME'] . '.' . $clave['COLUMN_NAME'] . '->'
                    . $clave['REFERENCED_TABLE_NAME'] . '.' . $clave['REFERENCED_COLUMN_NAME'];
            }
        }
        foreach (['ruta.id_tipo_servicio->tipo_servicio.id_tipo_servicio', 'ruta_parada.id_ruta->ruta.id_ruta',
            'ruta_parada.id_parada->parada.id_parada', 'tarifa.id_tipo_servicio->tipo_servicio.id_tipo_servicio',
            'tarifa.id_origen_ruta_parada->ruta_parada.id_ruta_parada', 'tarifa.id_destino_ruta_parada->ruta_parada.id_ruta_parada',
            'boleto.id_tarifa->tarifa.id_tarifa'] as $referencia) {
            if (!in_array($referencia, $referencias, true)) { throw new RuntimeException('Falta una relación requerida; revisar el esquema antes de cargar.'); }
        }
        $indices = $this->pdo->query('SELECT TABLE_NAME,INDEX_NAME,GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) campos
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND NON_UNIQUE=0
            GROUP BY TABLE_NAME,INDEX_NAME ORDER BY TABLE_NAME,INDEX_NAME')->fetchAll(PDO::FETCH_ASSOC);
        foreach (['conductor.numero_licencia', 'vehiculo.placa', 'vehiculo.numero_economico', 'ruta.codigo',
            'parada.nombre_normalizado', 'ruta_parada.id_ruta,orden', 'ruta_parada.id_ruta,id_parada'] as $unico) {
            if (!in_array($unico, array_map(static fn (array $i): string => $i['TABLE_NAME'] . '.' . $i['campos'], $indices), true)) {
                throw new RuntimeException('Falta una restricción de unicidad requerida; no se carga el lote.');
            }
        }
        $cantidades = [];
        foreach (self::TABLAS as $tabla) { $cantidades[$tabla] = (int) $this->pdo->query('SELECT COUNT(*) FROM `' . $tabla . '`')->fetchColumn(); }
        return ['identidad' => $identidad, 'cantidades' => $cantidades,
            'estructura' => hash('sha256', serialize([$columnas, $claves, $motores, $indices]))];
    }

    public function auditarRutas(): array
    {
        $filas = $this->pdo->query('SELECT r.id_ruta,r.codigo,r.nombre,r.activa,t.nombre servicio,
            t.activo servicio_activo,rp.orden,p.id_parada,p.nombre parada,p.activo parada_activa
            FROM ruta r LEFT JOIN tipo_servicio t ON t.id_tipo_servicio=r.id_tipo_servicio
            LEFT JOIN ruta_parada rp ON rp.id_ruta=r.id_ruta LEFT JOIN parada p ON p.id_parada=rp.id_parada
            ORDER BY r.id_ruta,rp.orden')->fetchAll(PDO::FETCH_ASSOC);
        $rutas = [];
        foreach ($filas as $fila) {
            $id = (int) $fila['id_ruta'];
            $rutas[$id] ??= ['id' => $id, 'codigo' => $fila['codigo'], 'nombre' => $fila['nombre'],
                'servicio' => $fila['servicio'], 'activa' => (int) $fila['activa'], 'puntos' => [], 'avisos' => []];
            if ($fila['id_parada'] !== null) {
                $rutas[$id]['puntos'][] = ['orden' => (int) $fila['orden'], 'parada' => $fila['parada'], 'activa' => (int) $fila['parada_activa']];
            }
            if ((int) $fila['servicio_activo'] !== 1) { $rutas[$id]['avisos']['servicio'] = 'Servicio ausente o inactivo.'; }
        }
        foreach ($rutas as &$ruta) {
            $n = count($ruta['puntos']);
            if ($n < 2 || $n > 5 || ($ruta['servicio'] === 'DIRECTO' && $n !== 2)) {
                $ruta['avisos']['cantidad'] = 'Recorrido incompatible con el servicio o con el límite de cinco puntos.';
            }
            foreach ($ruta['puntos'] as $i => $punto) {
                if ($punto['orden'] !== $i + 1) { $ruta['avisos']['secuencia'] = 'La secuencia no es consecutiva desde uno.'; }
                if ($punto['activa'] !== 1) { $ruta['avisos']['paradas'] = 'Hay paradas inactivas; no se deben omitir para redefinir sus extremos.'; }
            }
            $ruta['avisos'] = array_values($ruta['avisos']);
        }
        return array_values($rutas);
    }

    private function uno(string $sql, array $parametros): ?array
    {
        $st = $this->pdo->prepare($sql); $st->execute($parametros);
        $filas = $st->fetchAll(PDO::FETCH_ASSOC);
        if (count($filas) > 1) { throw new RuntimeException('Un identificador de demostración coincide con varios registros; no se modificó ninguno.'); }
        return $filas[0] ?? null;
    }

    private function registro(string $tabla, string $pk, array $datos, string $buscar, array $parametros, bool $guardar): int
    {
        // Los identificadores SQL proceden exclusivamente del catálogo literal de este script.
        if (!in_array($tabla, ['conductor', 'vehiculo', 'parada', 'ruta', 'tarifa'], true)) {
            throw new RuntimeException('Tabla de carga no permitida.');
        }
        $fila = $this->uno($buscar, $parametros);
        if ($fila !== null) {
            foreach ($datos as $campo => $valor) {
                if (($fila[$campo] === null ? null : (string) $fila[$campo]) !== ($valor === null ? null : (string) $valor)) {
                    throw new RuntimeException('Un registro de ' . $tabla . ' con clave de demostración ya existe con otros datos; se conserva intacto.');
                }
            }
            $this->reutilizados[$tabla] = ($this->reutilizados[$tabla] ?? 0) + 1;
            return (int) $fila[$pk];
        }
        $this->insertados[$tabla] = ($this->insertados[$tabla] ?? 0) + 1;
        if (!$guardar) { return $this->virtual--; }
        $columnas = implode(',', array_keys($datos));
        $st = $this->pdo->prepare('INSERT INTO `' . $tabla . '` (' . $columnas . ') VALUES (' . implode(',', array_fill(0, count($datos), '?')) . ')');
        $st->execute(array_values($datos));
        return (int) $this->pdo->lastInsertId();
    }

    private function bloquear(int $actor): void
    {
        $rol = $this->pdo->query("SELECT id_rol FROM rol WHERE nombre='ADMINISTRADOR' FOR UPDATE")->fetchColumn();
        $st = $this->pdo->prepare('SELECT id_usuario,id_rol,activo FROM usuario WHERE id_usuario=? FOR UPDATE');
        $st->execute([$actor]); $usuario = $st->fetch(PDO::FETCH_ASSOC);
        if ($rol === false || $usuario === false || (int) $usuario['activo'] !== 1 || (int) $usuario['id_rol'] !== (int) $rol) {
            throw new RuntimeException('Se requiere el identificador de un administrador activo. No se crean ni alteran cuentas.');
        }
    }

    /** La excepción histórica se limita a este cargador explícito; no interviene TarifaService. */
    public function ejecutar(bool $guardar, int $actor = 0, ?array $instantaneaEsperada = null): array
    {
        $this->instantanea();
        $this->insertados = $this->reutilizados = []; $this->virtual = -1;
        if ($guardar) { $this->pdo->beginTransaction(); }
        try {
            if ($guardar) {
                $this->bloquear($actor);
                if ($instantaneaEsperada !== null && $this->instantanea() !== $instantaneaEsperada) {
                    throw new RuntimeException('La base cambió después de respaldarla; se requiere otro respaldo y ensayo.');
                }
            }
            $tipos = [];
            foreach (['DIRECTO', 'PARADAS_CONTINUAS'] as $nombre) {
                $tipo = $this->uno('SELECT id_tipo_servicio,nombre,activo FROM tipo_servicio WHERE nombre=?' . ($guardar ? ' FOR UPDATE' : ''), [$nombre]);
                if ($tipo === null || $tipo['nombre'] !== $nombre || (int) $tipo['activo'] !== 1) {
                    throw new RuntimeException('Los servicios DIRECTO y PARADAS_CONTINUAS deben existir y estar habilitados.');
                }
                $tipos[$nombre] = (int) $tipo['id_tipo_servicio'];
            }
            $personas = [['ÁLVARO', 'MARTÍNEZ LUNA'], ['MARÍA JOSÉ', 'HERNÁNDEZ SOLÍS'], ['ÍÑIGO', 'RAMÍREZ PEÑA'],
                ['SOFÍA', 'MÉNDEZ CRUZ'], ['JOSÉ ÁNGEL', 'RUIZ GARCÍA'], ['LUCÍA', 'LÓPEZ DÍAZ'],
                ['RAÚL', 'PÉREZ SÁNCHEZ'], ['XIMENA', 'VÁSQUEZ LEÓN'], ['ÓSCAR', 'GÓMEZ REYES'], ['ANA LÜISA', 'JUÁREZ CASTILLO']];
            foreach ($personas as $i => [$nombres, $apellidos]) {
                $licencia = 'S03DEMO' . str_pad((string) ($i + 1), 7, '0', STR_PAD_LEFT);
                $this->registro('conductor', 'id_conductor', ['nombres' => $nombres, 'apellidos' => $apellidos,
                    'numero_licencia' => $licencia, 'telefono' => null, 'activo' => 1],
                    'SELECT id_conductor,nombres,apellidos,numero_licencia,telefono,activo FROM conductor WHERE numero_licencia=?', [$licencia], $guardar);
                $numero = 'S03-DEMO-' . sprintf('%02d', $i + 1); $placa = sprintf('S03-%02d-AA', $i + 1);
                $this->registro('vehiculo', 'id_vehiculo', ['numero_economico' => $numero, 'placa' => $placa,
                    'descripcion' => 'UNIDAD FICTICIA DEMOSTRACIÓN SPRINT III', 'capacidad' => $i % 2 === 0 ? 18 : 20, 'estado' => 'ACTIVO'],
                    'SELECT id_vehiculo,numero_economico,placa,descripcion,capacidad,estado FROM vehiculo WHERE numero_economico=? OR placa=?', [$numero, $placa], $guardar);
            }
            $recorridos = [
                ['DIRECTO', ['OAXACA DE JUÁREZ', 'SAN PABLO VILLA DE MITLA'], 8000],
                ['DIRECTO', ['OAXACA DE JUÁREZ', 'IXTLÁN DE JUÁREZ'], 18000],
                ['DIRECTO', ['HUAJUAPAN DE LEÓN', 'ASUNCIÓN NOCHIXTLÁN'], 16000],
                ['DIRECTO', ['PUERTO ESCONDIDO', 'SANTA CRUZ HUATULCO'], 22000],
                ['PARADAS_CONTINUAS', ['OAXACA DE JUÁREZ', 'SANTA MARÍA DEL TULE', 'TLACOLULA DE MATAMOROS', 'SAN PABLO VILLA DE MITLA'], 9000],
                ['PARADAS_CONTINUAS', ['OAXACA DE JUÁREZ', 'VILLA DE ZAACHILA', 'ZIMATLÁN DE ÁLVAREZ', 'OCOTLÁN DE MORELOS', 'HEROICA CIUDAD DE EJUTLA DE CRESPO'], 11000],
                ['PARADAS_CONTINUAS', ['ASUNCIÓN NOCHIXTLÁN', 'SANTO DOMINGO YANHUITLÁN', 'SAN PEDRO Y SAN PABLO TEPOSCOLULA', 'HEROICA CIUDAD DE TLAXIACO'], 15000],
                ['PARADAS_CONTINUAS', ['SAN PEDRO POCHUTLA', 'PUERTO ÁNGEL', 'ZIPOLITE', 'SAN AGUSTINILLO', 'MAZUNTE'], 6000],
            ];
            $anterior = $this->uno("SELECT MIN(t.vigente_desde) inicio FROM tarifa t
                JOIN ruta_parada rp ON rp.id_ruta_parada=t.id_origen_ruta_parada JOIN ruta r ON r.id_ruta=rp.id_ruta
                WHERE r.codigo='S03-DEMO-01'", []);
            $hoy = new DateTimeImmutable('today', new DateTimeZone('America/Mexico_City'));
            // Una repetición conserva las fechas originales; no genera otro lote cada día.
            $base = $anterior !== null && $anterior['inicio'] !== null
                ? (new DateTimeImmutable(substr($anterior['inicio'], 0, 10), new DateTimeZone('America/Mexico_City')))->modify('+60 days') : $hoy;
            $paradas = [];
            foreach ($recorridos as $i => [$servicio, $localidades, $centavos]) {
                $ids = [];
                foreach ($localidades as $localidad) {
                    $nombre = $localidad . ' (DEMO S03)';
                    $paradas[$nombre] ??= $this->registro('parada', 'id_parada', ['nombre' => $nombre,
                        'referencia' => 'DATOS FICTICIOS SPRINT III; REFERENCIA ACADÉMICA, NO UBICACIÓN DE EMBARQUE REAL.', 'activo' => 1],
                        'SELECT id_parada,nombre,referencia,activo FROM parada WHERE nombre_normalizado=UPPER(TRIM(REGEXP_REPLACE(?,\'[[:space:]]+\',\' \')))', [$nombre], $guardar);
                    $ids[] = $paradas[$nombre];
                }
                if (count(array_unique($ids)) !== count($ids) || count($ids) > 5 || ($servicio === 'DIRECTO' && count($ids) !== 2)) {
                    throw new RuntimeException('El recorrido de demostración no respeta sus extremos o el máximo de paradas.');
                }
                $codigo = 'S03-DEMO-' . sprintf('%02d', $i + 1);
                $nombre = 'DEMO S03: ' . $localidades[0] . ' - ' . $localidades[array_key_last($localidades)];
                $ruta = $this->registro('ruta', 'id_ruta', ['codigo' => $codigo, 'nombre' => $nombre,
                    'activa' => 1, 'id_tipo_servicio' => $tipos[$servicio]],
                    'SELECT id_ruta,codigo,nombre,activa,id_tipo_servicio FROM ruta WHERE codigo=?', [$codigo], $guardar);
                $st = $this->pdo->prepare('SELECT id_ruta_parada,id_parada,orden FROM ruta_parada WHERE id_ruta=? ORDER BY orden');
                $st->execute([$ruta]); $puntos = $st->fetchAll(PDO::FETCH_ASSOC);
                if ($puntos !== []) {
                    if (array_map('intval', array_column($puntos, 'id_parada')) !== $ids
                        || array_map('intval', array_column($puntos, 'orden')) !== range(1, count($ids))) {
                        throw new RuntimeException('Una ruta del lote ya tiene asociaciones diferentes; se conservan intactas.');
                    }
                    $this->reutilizados['ruta_parada'] = ($this->reutilizados['ruta_parada'] ?? 0) + count($puntos);
                } else {
                    foreach ($ids as $orden => $idParada) {
                        $idPunto = $this->virtual--;
                        if ($guardar) {
                            $st = $this->pdo->prepare('INSERT INTO ruta_parada(id_ruta,id_parada,orden) VALUES(?,?,?)');
                            $st->execute([$ruta, $idParada, $orden + 1]); $idPunto = (int) $this->pdo->lastInsertId();
                        }
                        $puntos[] = ['id_ruta_parada' => $idPunto];
                        $this->insertados['ruta_parada'] = ($this->insertados['ruta_parada'] ?? 0) + 1;
                    }
                }
                $origen = (int) $puntos[0]['id_ruta_parada']; $destino = (int) $puntos[array_key_last($puntos)]['id_ruta_parada'];
                foreach ([[-60, -1, -500], [0, 29, 0], [30, 89, 500]] as [$desde, $hasta, $ajuste]) {
                    $inicio = $base->modify(sprintf('%+d days', $desde))->format('Y-m-d') . ' 00:00:00';
                    $fin = $base->modify(sprintf('%+d days', $hasta))->format('Y-m-d') . ' 23:59:59';
                    $importe = intdiv($centavos + $ajuste, 100) . '.' . sprintf('%02d', ($centavos + $ajuste) % 100);
                    $datos = ['id_tipo_servicio' => $tipos[$servicio], 'id_origen_ruta_parada' => $origen,
                        'id_destino_ruta_parada' => $destino, 'importe' => $importe, 'vigente_desde' => $inicio, 'vigente_hasta' => $fin, 'activa' => 1];
                    // Incluye tarifas inactivas y extremos inclusivos. Una coincidencia exacta se reutiliza, cualquier otra detiene todo el lote.
                    $this->registro('tarifa', 'id_tarifa', $datos,
                        'SELECT id_tarifa,id_tipo_servicio,id_origen_ruta_parada,id_destino_ruta_parada,importe,vigente_desde,vigente_hasta,activa
                         FROM tarifa WHERE id_tipo_servicio=? AND id_origen_ruta_parada=? AND id_destino_ruta_parada=?
                         AND vigente_desde<=? AND (vigente_hasta IS NULL OR vigente_hasta>=?)',
                        [$tipos[$servicio], $origen, $destino, $fin, $inicio], $guardar);
                }
            }
            if ($guardar) { $this->pdo->commit(); }
            return ['modo' => $guardar ? 'aplicado' : 'plan_solo_lectura', 'fecha_base' => $base->format('Y-m-d'),
                'nuevos' => $this->insertados, 'reutilizados' => $this->reutilizados,
                'nota' => 'Lote aditivo; no crea usuarios, viajes, ventas ni boletos y no modifica registros existentes.'];
        } catch (Throwable $e) {
            if ($guardar && $this->pdo->inTransaction()) { $this->pdo->rollBack(); }
            throw $e;
        }
    }
}

function directorioPrivadoDemo(string $ruta): string
{
    $raiz = realpath((string) getenv('LOCALAPPDATA') . '/SFATSA/respaldos'); $real = realpath($ruta);
    if ($raiz === false || $real === false || !str_starts_with(strtolower(str_replace('\\', '/', $real)) . '/',
        strtolower(str_replace('\\', '/', $raiz)) . '/') || $real === $raiz || is_link($ruta)) {
        throw new RuntimeException('El respaldo debe estar en un subdirectorio privado de LOCALAPPDATA/SFATSA/respaldos.');
    }
    return $real;
}

function procesoDemo(array $argumentos, ?string $entrada, string $error, ?string $salida = null): void
{
    $descriptores = [0 => $entrada === null ? ['pipe', 'r'] : ['file', $entrada, 'r'],
        1 => ['file', $salida ?? $error . '.out', 'w'], 2 => ['file', $error, 'w']];
    $p = proc_open($argumentos, $descriptores, $pipes, null, null, ['bypass_shell' => true, 'create_no_window' => true]);
    if (!is_resource($p)) { throw new RuntimeException('No pudo iniciarse la herramienta MariaDB.'); }
    if ($entrada === null) { fclose($pipes[0]); }
    if (proc_close($p) !== 0) { throw new RuntimeException('La herramienta MariaDB falló; se conserva el diagnóstico únicamente en el directorio privado. No se ampliaron permisos.'); }
}

function opcionesRespaldoDemo(bool $soloTablas): array
{
    return $soloTablas ? ['--skip-routines', '--skip-triggers', '--skip-events'] : ['--routines', '--triggers', '--events'];
}

function conexionRestauracionDemo(array $cfg, bool $conBase = true): PDO
{
    $id = $cfg['id'] ?? ''; $pipe = $cfg['pipe'] ?? '';
    if (!is_string($id) || preg_match('/\A[a-f0-9]{32}\z/', $id) !== 1 || $pipe !== 'SFATSA_DEMO_' . $id) {
        throw new RuntimeException('Identidad de restauración no válida.');
    }
    $raiz = realpath(sys_get_temp_dir() . '/sfatsa-demo-restore-' . $id);
    $datos = realpath((string) ($cfg['datadir'] ?? ''));
    if ($raiz === false || $datos === false || realpath($raiz . '/data') !== $datos
        || trim((string) file_get_contents($raiz . '/identidad.txt')) !== $id) { throw new RuntimeException('Directorio de restauración no permitido.'); }
    $pdo = new PDO('mysql:host=.;unix_socket=\\\\.\\pipe\\' . $pipe . ';charset=utf8mb4' . ($conBase ? ';dbname=sfatza' : ''), 'root', '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
    $i = $pdo->query('SELECT DATABASE() base,@@socket pipe,@@datadir directorio,@@skip_networking sin_tcp,@@port puerto')->fetch();
    if ($i['base'] !== ($conBase ? 'sfatza' : null) || $i['pipe'] !== $pipe || (int) $i['sin_tcp'] !== 1
        || (int) $i['puerto'] !== 0 || realpath($i['directorio']) !== $datos) { throw new RuntimeException('La restauración no apunta a la instancia aislada identificada.'); }
    return $pdo;
}

function ejecutarHerramientaDemo(array $argv): int
{
    $opciones = []; $modo = 'plan';
    foreach (array_slice($argv, 1) as $arg) {
        if (!preg_match('/\A--(plan|respaldar|verificar-restauracion|aplicar|actor|mariadb-bin|solo-tablas)(?:=(.*))?\z/D', $arg, $m)) {
            throw new RuntimeException('Argumento no permitido. Use --plan o el coordinador PowerShell documentado.');
        }
        if (isset($opciones[$m[1]])) { throw new RuntimeException('Opción repetida.'); }
        $opciones[$m[1]] = $m[2] ?? true;
    }
    $modos = array_intersect(array_keys($opciones), ['plan', 'respaldar', 'verificar-restauracion', 'aplicar']);
    if (count($modos) > 1) { throw new RuntimeException('Seleccione una sola operación.'); }
    $modo = $modos === [] ? 'plan' : array_values($modos)[0];
    if (isset($opciones['solo-tablas']) && ($opciones['solo-tablas'] !== true || $modo !== 'respaldar')) {
        throw new RuntimeException('--solo-tablas solo puede acompañar el respaldo, sin valor adicional.');
    }
    $actor = filter_var($opciones['actor'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    $directorio = $modo === 'plan' ? null : directorioPrivadoDemo(is_string($opciones[$modo]) ? $opciones[$modo] : '');
    $archivo = $directorio === null ? null : $directorio . '/sfatza-pre-demo.sql';
    $metaArchivo = $directorio === null ? null : $directorio . '/respaldo.json';
    $reciboArchivo = $directorio === null ? null : $directorio . '/restauracion-verificada.json';

    if ($modo === 'verificar-restauracion') {
        $cfg = json_decode((string) fgets(STDIN), true, 32, JSON_THROW_ON_ERROR);
        $meta = json_decode((string) file_get_contents($metaArchivo), true, 64, JSON_THROW_ON_ERROR);
        if (!hash_equals($meta['sha256'], (string) hash_file('sha256', $archivo))) { throw new RuntimeException('El respaldo no coincide con su huella.'); }
        $base = conexionRestauracionDemo($cfg);
        $carga = new DatosDemostracionSprint03($base); $restaurada = $carga->instantanea();
        if ($restaurada['cantidades'] !== $meta['instantanea']['cantidades'] || $restaurada['estructura'] !== $meta['instantanea']['estructura']) {
            throw new RuntimeException('La copia restaurada no coincide en estructura o recuentos.');
        }
        $primera = $carga->ejecutar(true, $actor); $segunda = $carga->ejecutar(true, $actor);
        if (array_sum($segunda['nuevos']) !== 0) { throw new RuntimeException('La segunda ejecución no fue idempotente.'); }
        $recibo = ['sha256' => $meta['sha256'], 'alcance' => $meta['alcance'], 'verificado_utc' => gmdate('c'), 'aislamiento' => $cfg['id'],
            'restauracion' => 'estructura_y_15_recuentos_coincidentes', 'ensayo' => $primera, 'repeticion' => $segunda];
        file_put_contents($reciboArchivo, json_encode($recibo, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
        echo json_encode($recibo, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
        return 0;
    }

    $proyecto = dirname(__DIR__);
    require_once $proyecto . '/config/Environment.php'; require_once $proyecto . '/app/Repositories/ConnectionFactory.php';
    $validar = require $proyecto . '/config/database.php';
    $cfg = $validar(new SFATSA\Config\Environment($proyecto . '/.env'));
    if ($cfg['host'] !== '127.0.0.1' || $cfg['port'] !== 3306 || $cfg['database'] !== 'sfatza') {
        throw new RuntimeException('Esta herramienta operativa exige sfatza en 127.0.0.1:3306.');
    }
    $pdo = (new SFATSA\Repositories\ConnectionFactory($cfg))->create(); $carga = new DatosDemostracionSprint03($pdo);
    $instantanea = $carga->instantanea();
    if ((int) $instantanea['identidad']['puerto'] !== 3306) { throw new RuntimeException('El servidor no confirmó el puerto operativo esperado.'); }
    if ($modo === 'plan') {
        echo json_encode(['identidad' => $instantanea['identidad'], 'cantidades_actuales' => $instantanea['cantidades'],
            'auditoria_rutas' => $carga->auditarRutas(), 'plan' => $carga->ejecutar(false)], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
        return 0;
    }
    if ($modo === 'respaldar') {
        if (is_file($archivo) || is_file($metaArchivo)) { throw new RuntimeException('El directorio ya contiene un respaldo; no se sobrescribe.'); }
        $bin = $opciones['mariadb-bin'] ?? 'C:/Program Files/MariaDB 12.0/bin';
        if (!is_string($bin) || !is_file($bin . '/mariadb-dump.exe')) { throw new RuntimeException('No se localizó mariadb-dump.'); }
        $opcionesArchivo = $directorio . '/conexion-efimera.cnf';
        $escapar = static fn (string $s): string => '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $s) . '"';
        try {
            // Hereda la ACL privada creada por el coordinador. Nunca pasa secretos por argv o stdout.
            file_put_contents($opcionesArchivo, "[client]\nhost=127.0.0.1\nport=3306\nprotocol=TCP\nuser=" . $escapar($cfg['username']) . "\npassword=" . $escapar($cfg['password']) . "\n");
            $pdo->beginTransaction();
            $pdo->query("SELECT id_rol FROM rol WHERE nombre='ADMINISTRADOR' FOR UPDATE")->fetchColumn();
            $antes = $carga->instantanea();
            $soloTablas = isset($opciones['solo-tablas']);
            procesoDemo([$bin . '/mariadb-dump.exe', '--defaults-file=' . $opcionesArchivo, '--single-transaction',
                '--skip-lock-tables', ...opcionesRespaldoDemo($soloTablas), '--hex-blob', '--databases', 'sfatza', '--result-file=' . $archivo],
                null, $directorio . '/respaldo-diagnostico.txt');
            $despues = $carga->instantanea(); $pdo->commit();
            if ($antes !== $despues || !is_file($archivo) || filesize($archivo) < 1000) {
                throw new RuntimeException('El respaldo no pudo verificarse; no se autoriza la carga.');
            }
            $meta = ['creado_utc' => gmdate('c'), 'sha256' => hash_file('sha256', $archivo), 'instantanea' => $antes,
                'alcance' => $soloTablas ? 'quince_tablas_esquema_y_datos_sin_rutinas_eventos_triggers' : 'base_con_objetos_programados'];
            file_put_contents($metaArchivo, json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
            echo json_encode(['respaldo' => $archivo, 'tablas' => count($antes['cantidades']), 'alcance' => $meta['alcance'], 'restauracion' => 'pendiente'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            return 0;
        } finally {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            if (is_file($opcionesArchivo)) { unlink($opcionesArchivo); }
        }
    }
    $meta = json_decode((string) file_get_contents($metaArchivo), true, 64, JSON_THROW_ON_ERROR);
    $recibo = json_decode((string) file_get_contents($reciboArchivo), true, 64, JSON_THROW_ON_ERROR);
    if ($actor < 1 || !hash_equals($meta['sha256'], (string) hash_file('sha256', $archivo))
        || !hash_equals($meta['sha256'], $recibo['sha256'] ?? '') || ($meta['alcance'] ?? null) !== ($recibo['alcance'] ?? null)
        || !in_array($meta['alcance'] ?? '', ['quince_tablas_esquema_y_datos_sin_rutinas_eventos_triggers', 'base_con_objetos_programados'], true)
        || ($recibo['restauracion'] ?? '') !== 'estructura_y_15_recuentos_coincidentes'
        || strtotime($recibo['verificado_utc'] ?? '') < time() - 1800 || $meta['instantanea'] !== $instantanea) {
        throw new RuntimeException('Se exige un respaldo restaurado y ensayado en los últimos 30 minutos, del estado operativo actual y con administrador explícito.');
    }
    echo json_encode($carga->ejecutar(true, $actor, $meta['instantanea']), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
    return 0;
}

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    try { exit(ejecutarHerramientaDemo($argv)); }
    catch (Throwable $e) {
        // Las excepciones PDO/configuración/procesos pueden contener datos privados: no se encadenan ni imprimen.
        fwrite(STDERR, ($e instanceof RuntimeException && !$e instanceof PDOException ? $e->getMessage()
            : 'La carga se detuvo por un error técnico; no se muestran detalles privados.') . "\n");
        exit(1);
    }
}
