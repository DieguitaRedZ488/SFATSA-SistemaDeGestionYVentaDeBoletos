# Sprint III — Correcciones y validación del 30 de noviembre de 2026

## Resultado

HU-05 y HU-06 están implementadas y refinadas en feature/sprint-03 para revisión visual del usuario. No se integraron en main. No se realizaron commits, push, merge, cambio o eliminación de ramas. No se instalaron ni actualizaron dependencias.

La carga de demostración local terminó, con respaldo privado restaurado previamente en aislamiento. Las pruebas funcionales autónomas y de persistencia actualizadas pasan. Las suites académicas locales permanecen intactas y mantienen expectativas incompatibles con algunas reglas autorizadas en esta intervención; su resultado se informa por separado.

## Estado inicial y conservación

HEAD inicial y final: 479b32c, implementación original del Sprint III. main y origin/main: 36d6356. Se trabajó exclusivamente sobre feature/sprint-03, sin utilizar ni fusionar la rama académica.

Al comenzar había modificaciones en .gitignore y los JavaScript operacion-captura.js, rutas.js, usuarios.js y vehiculos-placa.js. Composer/npm, PHPUnit/Vitest y tests/Backend y tests/Frontend ya estaban sin seguimiento. Se conservaron; .gitignore, los otros tres JS y los manifiestos/configuraciones mantuvieron sus SHA-256 iniciales. operacion-captura.js conserva los helpers locales exportados y amplía el comportamiento solicitado. No se prepararon archivos en el índice.

La documentación Word/PDF de análisis y diseño del Sprint III no está presente en este checkout; sólo se localizaron los dos casos de uso StarUML HU-05.mdj y HU-06.mdj. Se contrastaron éstos, la guía técnica, la auditoría histórica privada y las decisiones explícitas posteriores del usuario. No se certificó un contraste nuevo con los Word/PDF ausentes. El documento ajeno corregidoSFATZA - copia.docx tampoco estaba en su ruta al comenzar; no se eliminó, movió, renombró ni añadió a Git. Ningún documento académico fue editado.

## Clasificación de cambios

| Tipo | Resultado |
|---|---|
| Alcance original | Registro/actualización de tarifas; consulta; salida y llegada de viajes; integridad histórica, autorización y CSRF |
| Corrección de defectos | Servicio siempre consistente con ruta; sincronización de puntos y destinos; selección inicial obsoleta eliminada; recorridos inválidos excluidos; funcionamiento sin JavaScript |
| Usabilidad autorizada | Botones e iconos, calendarios dependientes, captura monetaria, nombres largos completos, fechas legibles, situaciones semánticas, paginación, detalle y duración |
| Nuevas reglas autorizadas | ADMINISTRADOR opera viajes; altas sin retroactividad; borrado seguro de tarifas; vista inicial En curso, Historial y Todos; normalización de nombres |
| Herramienta de demostración | Carga CLI aditiva e idempotente, con historia de ejemplo fuera de las validaciones normales del registro web |

No se implementaron programación de viajes, venta de boletos, pagos, reservaciones, cancelaciones operativas ni reportes financieros.

## HU-05

El servicio se deriva de la ruta bloqueada en la base. Un valor enviado incompatible o malformado se rechaza. El campo ausente o vacío permite derivarlo, incluido el formulario sin JavaScript. La interfaz muestra Directo o Paradas continuas como información de sólo lectura.

Los puntos son IDs de ruta_parada, no IDs directos de parada. Un recorrido operativo tiene puntos activos, IDs únicos y orden consecutivo desde uno. DIRECTO requiere exactamente dos puntos; PARADAS_CONTINUAS admite hasta tres intermedias. La captura directa completa sus extremos; las continuas ofrecen tramos con destino posterior y reinician dependencias al cambiar ruta/origen. Todos los controles se repiten en PHP bajo bloqueo.

La investigación incluyó consultas reales de relaciones y repositorios. La tarifa previa conserva origen ruta_parada 20 y destino 22, ambos de la ruta 6, con órdenes 1 y 3: su almacenamiento y joins muestran un trayecto consistente. También se detectaron problemas independientes en rutas antiguas. No se asumió una causa exclusivamente visual ni se alteraron registros existentes para ocultar esas diferencias.

Los importes se validan como cadenas de 0.01 a 99999999.99 MXN, sin float. Se rechazan letras, signos, exponentes, pegados incompatibles y más de dos decimales; no se extraen dígitos ni se redondean entradas inválidas. La interfaz añade ayuda y formato de miles en los listados.

Las altas proponen hoy en Ciudad de México y no admiten fecha inicial pasada; la comprobación autoritativa se hace dentro de la transacción. Las fechas son reales, el fin no precede al inicio y los días son inclusivos. Una edición histórica sin boletos puede conservar su inicio original exacto; no puede trasladarse a otro inicio pasado ni cambiar retroactivamente de trayecto. Las tarifas utilizadas por cualquier boleto, incluso cancelado, siguen protegidas.

Se mantienen solapamientos inclusivos y concurrencia segura; la propia tarifa se excluye al editar. Un precio distinto no permite superponer el mismo trayecto.

La nueva eliminación exige administrador, POST, CSRF, confirmación, versión vigente, bloqueo del registro, ausencia de boletos y verificación del esquema de dependencias. Una FK inesperada o con cascada deshabilita el borrado. No se eliminan dependientes ni tarifas vencidas automáticamente.

Listados: filtros de texto, ruta, servicio y situación; páginas de veinte filas. Programada usa azul, Vigente verde y Vencida gris. Los filtros temporales excluyen deshabilitadas; la consulta general las conserva.

## HU-06

ADMINISTRADOR y CHECADORA acceden al menú, inicio, consulta, detalle, salida y llegada. CAJERO no recibe acceso adicional. Los permisos se comprueban en controlador y de nuevo en la transacción; ampliar el permiso administrativo no evita ninguna comprobación de integridad.

La salida deriva el servicio, revalida recorrido y recursos habilitados, bloquea vehículo/conductor y comprueba exclusividad con lecturas actuales. La hora se obtiene del servidor tras los bloqueos, en America/Mexico_City y con precisión de segundos. Se conserva la confirmación y el token de formulario de un uso.

La llegada cambia hora, responsable y FINALIZADO atómicamente. Se rechazan doble llegada y reloj anterior a salida. La disponibilidad se libera por el estado del viaje; reutilizar recursos crea otra fila sin modificar el viaje anterior.

La vista inicial prioriza En curso, sin limitarla al día actual. Historial conserva FINALIZADO y CANCELADO; Todos reúne los grupos. Hay búsqueda, rango inclusivo de fechas de salida y paginación. No hay eliminación ni reactivación de viajes. El detalle muestra responsables, capacidad al salir, fechas día/mes/año y duración de finalizados.

## Normalización y duplicados

NormalizacionNombres aplica NFC cuando intl está disponible, mayúsculas Unicode y compactación de espacios a nombres/apellidos personales y nombres de rutas/paradas. Conserva acentos, ñ, ü y puntuación legítima. Se usa en backend y como mejora progresiva de campos expresamente marcados; no altera usuarios de acceso, contraseñas ni identificadores.

No se actualizó masivamente la base ni se fusionaron personas por su nombre. Se conservaron las reglas de unicidad de usuario, licencia, placa, económico, código de ruta y nombre normalizado de parada. Las consultas posteriores a la carga no detectaron duplicados en esos identificadores.

## Base local y demostración

Identidad comprobada: sfatza, 127.0.0.1:3306, MariaDB independiente 12.0.2. No se inició MySQL de XAMPP. No se modificaron SQL versionados, columnas, ENUM, índices, configuración o migraciones.

| Entidad | Antes | Agregados | Después |
|---|---:|---:|---:|
| Conductores | 3 | 10 | 13 |
| Vehículos | 7 | 10 | 17 |
| Paradas | 13 | 21 | 34 |
| Rutas | 6 | 8 | 14 |
| Asociaciones de recorrido | 21 | 26 | 47 |
| Tarifas | 1 | 24 | 25 |
| Usuarios | 4 | 0 | 4 |
| Viajes | 2 | 0 | 2 |
| Ventas / boletos | 0 / 0 | 0 / 0 | 0 / 0 |

Las ocho rutas nuevas son cuatro directas y cuatro continuas, con localidades de Oaxaca y prefijo S03-DEMO. Las 24 tarifas nuevas se distribuyen en ocho vigentes, ocho programadas y ocho vencidas. La historia de ejemplo se carga sólo mediante el mecanismo CLI explícito. Una segunda inspección propone cero inserciones; el ensayo aislado de segunda carga también agregó cero.

Las cuatro cuentas conservaron sus campos básicos exactos y sus roles: dos administradores, un cajero y una checadora. El cargador no escribe en usuario, no consulta ni muestra contraseñas/hashes/tokens y no cambia claves. El respaldo contiene los datos privados normales de las tablas y permanece fuera de Git y de public.

### Respaldo

Ubicación del respaldo válido y recibos: subdirectorio privado sprint03-20261130-035649-f63543b4c02643e4b5c2ff10ecbdb72a dentro de %LOCALAPPDATA%/SFATSA/respaldos. Archivo sfatza-pre-demo.sql, 24398 bytes, SHA-256 ca835e73178545477a464edba86c686ca71b53ff0e88ffed2f6fdff94d838b92.

Alcance explícito: esquema y datos completos de quince tablas; no incluye rutinas, eventos ni triggers, que la cuenta de aplicación no puede exportar. No se ampliaron permisos ni se utilizó root en la base operativa. El intento inicial con objetos programados falló antes de cualquier carga y dejó un archivo parcial en otro directorio, que no se considera respaldo válido.

El respaldo válido tiene ACL limitada al usuario Windows actual y SYSTEM. El archivo efímero de conexión se eliminó. Se restauró en otra instancia, sin TCP y con pipe/directorio GUID verificados; coincidieron estructura y quince recuentos. Allí se ensayó la carga dos veces. Los recibos respaldo.json, restauracion-verificada.json y carga-verificada.json conservan alcance y resultados.

El rechazo inicial de revisión automática de la carga citó la restricción de escritura de la auditoría anterior. Se comprobó la autorización explícita del adjunto vigente, sección 5, y se reconsideró la misma operación. La carga autorizada se ejecutó después con éxito, sin cambiar de cuenta ni eludir guardas.

## Resultados ejecutados

| Suite | Resultado |
|---|---:|
| Sprint III dominio / reloj / HTTP simulado | 106 comprobaciones aprobadas |
| Nuevas reglas de refinamiento | 74 aprobadas |
| Controladores: eliminación, roles, CSRF, versión | 48 aprobadas |
| Vistas reales renderizadas con datos ficticios | 110 aprobadas, diez pantallas |
| HTTP-CGI | 80 aprobadas, dieciséis solicitudes al punto de entrada |
| Captura operativa JS / eventos DOM | 41 aprobadas |
| MariaDB Sprint III | 109 aprobadas; cuatro carreras entre procesos independientes |
| Chrome | 72 aprobadas; diez pantallas a 1440 y 390 píxeles, sin desbordamiento |
| Normalización PHP / JS | 21 / 11 aprobadas |
| Carga de demostración aislada | 36 aprobadas |
| Integración adicional de lectura con PDO operativo | 17 aprobadas; ocho respuestas renderizadas, sin POST |

La integración adicional usa identidades simuladas en memoria; no equivale a iniciar sesión en el navegador. La revisión Chrome usa vistas ficticias con CSS/JS de producción, incluida la duración 1 h 45 min 5 s, y prueba el sitio real únicamente como visitante anónimo. No se ejecutó CRUD autenticado real mediante navegador.

### Regresión autónoma

Los doce scripts que ya pasaban suman 1722 comprobaciones y siguen aprobados: administrador inicial, conductores, ajustes HU-04, interfaz administrativa, login, infraestructura PDO, usuarios, captura PHP/JS, placas PHP/JS y rutas DIRECTO. Sus expectativas de nombres se adaptaron a la regla de mayúsculas donde correspondía.

Se corrigieron exclusivamente fixtures y expectativas obsoletas de ocho scripts, conservando negativos, integridad y concurrencia:

| Suite | Comprobaciones aprobadas |
|---|---:|
| vehiculos.php | 1048 |
| vehiculos-http.php | 80 |
| vehiculos-vistas.php | 86 |
| hu04.php | 323 |
| hu04-http.php | 760 |
| hu04-http-cgi.php | 144 |
| vehiculos-mariadb.php | 88 |
| hu04-mariadb.php | 143 |

Total de regresión autónoma: veinte scripts y 4394 comprobaciones aprobadas. Las correcciones incluyen métodos 405/303, dieciocho rutas HU-04, dependencia del catálogo de servicios, recorrido máximo de cinco puntos, rechazo de paradas duplicadas, placas válidas, nombres normalizados y XPath compatible con iconos. No se alteraron reglas anteriores para admitir fixtures inválidos. Los dos ensayos SQL usan instancias independientes identificadas y el wrapper tests/regresion-mariadb.ps1.

### Suites académicas conservadas

Se ejecutaron en el árbol actual sin cambiar de rama, sin incorporarlas a Git y sin editar sus archivos.

- Vitest unitario: 168 pruebas aprobadas.
- PHPUnit: 69 pruebas ejecutadas, 8 errores y 6 fallos; 55 sin fallo. Los mocks/expectativas conservan nombres sin normalizar y recorridos/tipos incompletos; algunos casos de tarifas usan fechas retroactivas respecto a su reloj.
- Vitest de integración anterior: dos fallos. Espera conservar un servicio incompatible al inicializar y carece de atributos de orden/servicio que ahora exige el formulario.

Estos resultados no se etiquetan como aprobados ni preexistentes: son incompatibilidades de esas suites con cambios autorizados en esta intervención. Actualizarlas corresponde al trabajo académico separado. La cobertura funcional vigente se encuentra en las suites autónomas y aisladas detalladas arriba.

Los scripts de persistencia y navegador requieren sus wrappers/configuración; ejecutarlos directamente sin identidad de ensayo no es una prueba válida.

## Entorno, límites y pendientes

PHP CLI, CGI y el módulo cargado de Apache: 8.5.12; Apache 2.4.65. Configuración Apache validada. sfatsa.test sigue apuntando a public, con protección de archivos internos. Apache permanece disponible. No se cambiaron versiones o dependencias.

El cierre de sintaxis revisó 176 archivos PHP sin errores, los JavaScript públicos y los ejecutores nuevos. git diff --check terminó con código cero; Git sólo conserva sus avisos de normalización LF/CRLF, sin normalizar archivos ajenos.

La base operativa ya tiene ruta.id_tipo_servicio y parada.nombre_normalizado. Sigue existiendo la diferencia previa de licencia nullable en conductor respecto a la migración 002; no se aplicó ese cambio y no se necesita una migración nueva del Sprint III.

Se conservaron anomalías de datos anteriores: ruta 4 DIRECTO con tres puntos y destino inactivo; rutas 9/10 con nombres que no corresponden a los extremos reales. El catálogo operativo excluye recorridos estructuralmente incompatibles; los nombres geográficos deben revisarse manualmente antes de corregir esos registros.

Las garantías de concurrencia cubren escritores que siguen el protocolo de la aplicación. La base no contiene restricciones nuevas universales de exclusión de intervalos/recursos para SQL externo.

Pendientes: aceptación visual del usuario con sus sesiones reales, accesibilidad con lector de pantalla y teclado, revisión de las rutas antiguas y reubicación de documentos académicos ausentes. No se conoce ni se solicitó ninguna contraseña.

## Verificación en navegador

1. Mantener Apache y MariaDB independiente iniciados. Abrir http://sfatsa.test/ con las credenciales existentes.
2. ADMINISTRADOR: revisar Tarifas, filtros por situación y página 2; registrar una tarifa futura de una ruta S03-DEMO; comprobar servicio informativo y extremos directos o tramos continuos.
3. Intentar cero, letras/pegados incompatibles, más de dos decimales, inicio pasado, fecha final anterior, origen igual/inverso y vigencia superpuesta. Confirmar mensajes y ausencia de cambios inválidos.
4. Probar actualizar y eliminar una tarifa nueva de ensayo sin dependencias; cancelar el diálogo primero. La protección con boleto cancelado y FK inesperada ya se comprobó en aislamiento, sin crear ventas reales.
5. ADMINISTRADOR y CHECADORA: registrar salida, comprobar indisponibilidad de sus recursos, finalizar y revisar su traslado al Historial. Registrar otro viaje con los recursos liberados y comprobar que el registro previo permanece.
6. CAJERO: confirmar que los módulos no aparecen y que las rutas están restringidas.
7. Revisar a 390 y 1440 píxeles y con JavaScript deshabilitado. No registrar cambios accidentales en registros antiguos o utilizados.

Las operaciones manuales modifican datos de demostración locales; para ensayos destructivos o repetitivos se recomienda otra instancia aislada con una copia separada de la aplicación. La exigencia del nombre sfatza en el punto de entrada no debe eludirse apuntando la aplicación operativa a una base distinta sin separación explícita.

## Inventario de esta intervención

Archivos versionados modificados (56):

- `app/Controllers/TarifaController.php`
- `app/Http/Vista.php`
- `app/Repositories/PdoCatalogoOperacionRepository.php`
- `app/Repositories/PdoTarifaRepository.php`
- `app/Repositories/PdoViajeRepository.php`
- `app/Repositories/TarifaRepository.php`
- `app/Services/AdministradorInicialService.php`
- `app/Services/AutorizacionService.php`
- `app/Services/ConductorService.php`
- `app/Services/OperacionSprint03Service.php`
- `app/Services/ParadaService.php`
- `app/Services/RutaService.php`
- `app/Services/ServicioHU04.php`
- `app/Services/ServicioOperacion.php`
- `app/Services/TarifaService.php`
- `app/Services/UsuarioService.php`
- `app/Services/ViajeService.php`
- `app/Views/conductores/formulario.php`
- `app/Views/inicio.php`
- `app/Views/partials/cabecera.php`
- `app/Views/partials/gestion-inicio.php`
- `app/Views/partials/hu04-catalogo-formulario.php`
- `app/Views/partials/operacion-campos.php`
- `app/Views/partials/viaje-datos.php`
- `app/Views/rutas/formulario.php`
- `app/Views/tarifas/formulario.php`
- `app/Views/tarifas/listado.php`
- `app/Views/usuarios/formulario.php`
- `app/Views/viajes/detalle.php`
- `app/Views/viajes/listado.php`
- `app/Views/viajes/llegada.php`
- `app/Views/viajes/salida.php`
- `app/bootstrap-web.php`
- `docs/05-documentacion-tecnica/README.md`
- `docs/05-documentacion-tecnica/general/tarifas-y-viajes.md`
- `public/assets/js/operacion-captura.js`
- `routes/web.php`
- `tests/Support/OperacionFicticia.php`
- `tests/administrador-inicial.php`
- `tests/conductores.php`
- `tests/hu04-ajustes.php`
- `tests/hu04-http-cgi.php`
- `tests/hu04-http.php`
- `tests/hu04-mariadb.php`
- `tests/hu04.php`
- `tests/interfaz-administrativa.php`
- `tests/operacion-captura.js`
- `tests/sprint03-http-cgi.php`
- `tests/sprint03-mariadb.php`
- `tests/sprint03-vistas.php`
- `tests/sprint03.php`
- `tests/usuarios.php`
- `tests/vehiculos-http.php`
- `tests/vehiculos-mariadb.php`
- `tests/vehiculos-vistas.php`
- `tests/vehiculos.php`

Archivos nuevos (20):

- `app/Services/NormalizacionNombres.php`
- `app/Views/partials/operacion-formatos.php`
- `app/Views/partials/operacion-paginacion.php`
- `app/Views/tarifas/eliminar.php`
- `docs/05-documentacion-tecnica/general/datos-demostracion-sprint03.md`
- `docs/05-documentacion-tecnica/general/normalizacion-nombres.md`
- `docs/05-documentacion-tecnica/general/refinamiento-sprint03.md`
- `public/assets/css/operacion.css`
- `public/assets/js/normalizacion-nombres.js`
- `scripts/datos-demostracion-sprint03.php`
- `scripts/datos-demostracion-sprint03.ps1`
- `tests/datos-demostracion-sprint03.php`
- `tests/datos-demostracion-sprint03.ps1`
- `tests/normalizacion-nombres.js`
- `tests/normalizacion-nombres.php`
- `tests/regresion-mariadb.ps1`
- `tests/sprint03-controladores.php`
- `tests/sprint03-navegador.js`
- `tests/sprint03-navegador.ps1`
- `tests/sprint03-refinamiento.php`

Se excluyen de este inventario los archivos y cambios académicos que ya estaban presentes al comenzar. El estado de Git continúa mostrando también esos cambios ajenos conservados; ningún archivo está preparado en el índice.
