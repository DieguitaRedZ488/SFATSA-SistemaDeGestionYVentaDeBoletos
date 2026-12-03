# Sprint IV: disponibilidad y operación

## Resultado y alcance

HU-07 y HU-11 implementadas en `feature/sprint-04`, desde `a267daca9588dde46cd06eab72451d535279380d`. No se integra en main ni se realiza push. Se conservan los cambios locales ajenos, incluidas las suites académicas y los tres JavaScript previamente modificados.

Se amplían los Sprints II/III, manteniendo MVC, servicios, contratos de repositorios, PDO, composición explícita, autorización, CSRF y la interfaz existente. No se implementan ventas, cobros, impresión, QR, reembolsos ni reportes financieros.

## Plantillas y vehículos

- `plantilla_distribucion`: versiones inmutables por código; marca/modelo/variante descriptivos, capacidad, distribución JSON, tipo demostrativo, responsable y fecha.
- Editor visual por posiciones, con asientos numerados, un conductor, pasillos y puertas. También admite definición JSON y funciona con validación PHP sin JavaScript.
- Se rechazan capacidades fuera de 1–30, números repetidos, posiciones superpuestas, elementos desconocidos y conductor numerado.
- El conductor no cuenta como pasajero. Marca/modelo no determinan una capacidad oficial.
- Una plantilla demostrativa no puede acreditar una configuración física real.
- `vehiculo` incorpora marca, modelo, año, plantilla y verificación con responsable/fecha. Los vehículos anteriores conservan su capacidad y permanecen pendientes, sin mapas inventados.
- Se bloquean cambios incompatibles de configuración y desactivación mientras haya viajes abiertos.

No se cargan plantillas físicas supuestas de Hiace, Urvan, Sprinter o Crafter. El administrador puede crear configuraciones personalizadas de esas u otras familias, a partir de la inspección de cada unidad.

## Operación

`PREPARADO -> EN_CURSO -> FINALIZADO`. Excepcionalmente, administrador puede pasar `PREPARADO -> CANCELADO`, con motivo, siempre que no exista ningún boleto del viaje. No hay reapertura ni eliminación de viajes.

Administrador y checadora preparan, confirman salida y registran llegada. El cajero consulta exclusivamente preparados y disponibilidad. La autorización se comprueba tanto en controladores como dentro de las escrituras.

La preparación copia capacidad comercial, mapa y recorrido ordenado con nombres, identificadores y código estable de servicio. La salida y llegada usan hora del servidor en `America/Mexico_City`. La salida no crea otra fila. Los preparados tienen salida/responsable de salida nulos y aparecen mediante LEFT JOIN.

Se revalidan recursos activos, mantenimiento vigente, recorrido y plantilla. Los recursos siguen asignados mientras el viaje esté PREPARADO o EN_CURSO. Dos índices únicos sobre columnas generadas constituyen una segunda defensa frente a SQL concurrente. Finalizar/cancelar libera los recursos por estado.

Los cuatro viajes anteriores mantienen los valores originales. Sus mapas y preparación desconocidos permanecen nulos; la pantalla explica que no hay distribución histórica registrada.

Las rutas 4, 9 y 10 permanecen sin corrección automática. La 4 es DIRECTO con tres puntos y uno inactivo y no es operativamente seleccionable; los nombres geográficos de 9/10 deben revisarse con la empresa.

## Disponibilidad y contrato para ventas futuras

`DisponibilidadService` recibe viaje y órdenes del recorrido histórico. Superposición: `origen_existente < destino_solicitado AND origen_solicitado < destino_existente`. Los extremos son órdenes del snapshot, no IDs arbitrarios de parada.

Se cuentan boletos EMITIDO de ventas no canceladas, se excluyen boletos cancelados y se calcula ocupación por segmento y lugares libres para todo el trayecto. La consulta no reserva asientos.

`boleto_tramo` conserva ocupaciones por segmento. `uq_ocupacion_tramo` impide simultáneamente el mismo asiento/viaje/segmento activo. Una FK compuesta vincula folio, viaje y asiento con el boleto. Un estado cancelado permite conservar la ocupación histórica y liberar la clave activa.

El índice antiguo `uq_asiento_activo` se retiró mediante 007 únicamente después de probar la exclusión sustituta en una copia aislada. Su columna generada permanece por conservación del esquema.

Para el Sprint V:

1. Abrir una transacción y revalidar al cajero.
2. Usar `DisponibilidadService::paraConfirmacion()`; exige PREPARADO y bloquea la fila del viaje.
3. Revalidar tarifa y selección y crear venta/boletos/pago con idempotencia persistente.
4. Usar `PdoDisponibilidadRepository::ocupar()` en la misma conexión/transacción para todos los segmentos.
5. Confirmar todo o revertir todo.

La salida bloquea la misma fila de viaje. El repositorio de ocupación también rechaza viajes que ya salieron. No usar el bloqueo administrativo global como mecanismo de ventas: el bloqueo existente se conserva para la administración y operación actual. Las ventas deberán seguir el orden actor -> viaje -> boletos/segmentos; nunca adquirir después el bloqueo administrativo. En operaciones actuales: administración -> actor -> catálogos -> vehículo -> conductor -> plantilla -> viaje. Llegada/cancelación no adquieren recursos después del viaje.

Una cancelación comercial futura deberá bloquear el viaje y boleto, cambiar su estado y liberar todos sus segmentos dentro de una sola transacción. `liberar()` exige boleto cancelado. No se expone una ruta web para ocupar/liberar ni insertar datos comerciales.

## Consultas y pantallas

Rutas locales:

- `http://sfatsa.test/?ruta=plantillas`
- `http://sfatsa.test/?ruta=plantillas.registrar`
- `http://sfatsa.test/?ruta=vehiculos`
- `http://sfatsa.test/?ruta=viajes`
- `http://sfatsa.test/?ruta=viajes.preparar`
- `http://sfatsa.test/?ruta=viajes.detalle&id=ID`
- `viajes.salida`, `viajes.llegada` y `viajes.cancelar`: GET de confirmación y POST protegido.
- `viajes.disponibilidad`: consulta del detalle/mapa.

Hay secciones Preparados, En curso, Historial, Cancelados y Todos; filtros por periodo, ruta, vehículo, conductor, estado y texto. El periodo usa salida efectiva, o preparación cuando no hay salida. La duración corresponde exclusivamente a viajes finalizados.

El detalle contiene mapa histórico, trayecto seleccionable, ocupación por segmento y cantidades reales. Sin boletos, la ocupación es cero; no se simulan ventas o ingresos. Los cambios de trayecto actualizan la consulta mediante GET. Sin JavaScript existe botón de consulta.

## Esquema y migraciones

Cambios 006:

- Nueva `plantilla_distribucion`.
- Nueva `boleto_tramo`.
- `vehiculo`: `marca`, `modelo`, `anio`, `id_plantilla`, `configuracion_verificada`, `fecha_verificacion`, `id_usuario_verificacion`.
- `viaje`: preparación y responsable, capacidad preparada, distribución/recorrido históricos, cancelación y responsable/motivo, `vehiculo_abierto`, `conductor_abierto`; adapta nulabilidad y estados.
- `tipo_servicio.codigo` único y control obligatorio de capacidad en DIRECTO/PARADAS_CONTINUAS.
- `conductor.numero_licencia` NOT NULL, tras comprobar que no había valores nulos.
- `boleto.origen_orden`, `destino_orden`, `importe_historico` y clave para la FK compuesta. Son preparación del contrato del Sprint V; no se inventan precios.

007 retira el índice global anterior después de la prueba sustituta. La base local resultante tiene 17 tablas y 29 restricciones FK. Ventas, boletos, reembolsos y las dos tablas nuevas permanecen vacías.

`install.sql` incorpora 004/005 y el resultado de 006/007 para bases nuevas. Se usa `utf8mb4_unicode_ci` para instalaciones nuevas. En una actualización, el ejecutor conserva la collation real de boleto para las nuevas FK; no convierte tablas existentes ni altera su comparación de textos.

No reejecutar 001–007 sobre una base ya migrada. El ejecutor de 006 se detiene si detecta aplicación previa/parcial, boletos anteriores sin estrategia histórica, licencias nulas o recursos incompatibles. No reutiliza 004 sobre rutas pobladas ni les atribuye un tipo supuesto. El DDL tiene commits implícitos: no hay DOWN destructivo automático.

## Respaldo y evidencia local

Respaldo privado en `%LOCALAPPDATA%/SFATSA/respaldos/sprint04-20261202-203430-3b8f6d222df146d6aaae5240f0ab111f/`:

- `sfatza-pre-demo.sql`: nombre heredado del ejecutor de respaldo, contiene esquema y datos anteriores al Sprint IV; no implica carga de demostración.
- SHA-256: `d31bffa9f213d2ac68898bb550b41a2e68810116bf01794e55b8afa8500d592a`.
- `respaldo.json`, `sprint04-ensayo.json`, `sprint04-pruebas.json`, `sprint04-aplicada.json`.
- `archivos-ajenos-huellas.json` permite comprobar la conservación de archivos locales ajenos.

Se restringió ACL al usuario Windows y SYSTEM. Se comprobó restauración en MariaDB independiente con pipe GUID, sin TCP, identidad/datadir verificados y puerto cero. Se verificaron esquema, recuentos y hashes de los valores originales antes/después; se excluye únicamente el cambio aprobado `tipo_servicio.controla_capacidad` de la comparación de valores. Una consulta administrativa confirmó cero rutinas, eventos y triggers en la base original.

Se utilizaron credenciales administrativas existentes de XAMPP solo en memoria y para la instancia local respaldada. No se modificaron credenciales ni permisos de la cuenta web, que conserva SELECT/INSERT/UPDATE/DELETE. El hosting no fue contactado ni modificado.

Reproducción del ensayo desde PowerShell:

```powershell
./scripts/sprint04-verificar.ps1 -Respaldo 'RUTA_PRIVADA_DEL_RESPALDO'
```

El comando restaura y prueba en otra instancia; no aplica a la base local salvo `-AplicarLocal`. El ejecutor local permite `--conexion-privada=ARCHIVO` o, expresamente en este equipo, `--xampp-privada`. No repetir su aplicación sobre el esquema ya actualizado. Los recibos y temporales de ensayo se conservan con ACL privada; no se publican en Git.

## Portabilidad y alojamiento futuro

- Código PHP de aplicación compatible por construcción con PHP 8.2+; entorno ejecutado: PHP 8.5.12 Windows. Sin dependencias PHP nuevas de producción.
- Extensiones: PDO MySQL, mbstring y session; intl recomendable para NFC. GD se necesitará si se elige QR PNG en el Sprint V; no se genera QR en este sprint.
- Objetivos SQL: MariaDB 10.6+ y MySQL 8.0.16+, InnoDB, modo estricto, FK y CHECK habilitados. Validación ejecutada: MariaDB 12.0.2. MySQL y Linux requieren ensayo en el entorno de aceptación antes de certificar el despliegue.
- El instalador usa SQL compartido, JSON almacenado en LONGTEXT con validación y columnas generadas sencillas. Las migraciones antiguas con bloques MariaDB se conservan como historial; no forman parte de una instalación nueva.
- `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_CHARSET=utf8mb4` provienen de `.env` o variables del proceso. Se admiten servidores locales/remotos y bases con prefijo; no se abren conexiones remotas durante las pruebas de configuración.
- `DB_SSL_CA` opcional permite TLS con verificación del certificado para una DB remota. El archivo de CA debe existir en el servidor.
- `APP_URL` opcional, por ejemplo `https://boletos.example/sistema`, configura enlaces, recursos, formularios, redirecciones y alcance de cookie. Si se omite, conserva rutas locales relativas. No se deriva de Host ni de encabezados forwarded no confiables. Su esquema HTTPS activa cookies Secure.
- La futura URL QR debe construirse con `Aplicacion::url()`, usando el dominio configurado.
- Los archivos de aplicación usan dirname y rutas relativas al código. El alta inicial elige terminal Windows o POSIX; esta última necesita CLI interactiva y stty y no fue ensayada interactivamente en Linux.
- `scripts/instalar.php --aplicar --base=NOMBRE_CONFIGURADO` instala en una base existente y vacía, sin CREATE DATABASE; admite `--conexion-privada=ARCHIVO` para separar la cuenta de instalación. Se verificó en una base aislada con prefijo. Nunca se ejecutó en hosting.
- Conservar DocumentRoot en public, denegación de archivos internos, restricciones de XAMPP y secretos/respaldos fuera de public/Git. Para hosting compartido, asignar public como raíz o aplicar separación equivalente sin copiar .env al directorio público.
- La URL base debe corresponder al origen desde el que se visita el sistema. Configurar HTTPS en el servidor/proxy; no se confía automáticamente en X-Forwarded-Proto. Las query routes evitan depender de rewrite/.htaccess.

Fuentes técnicas de referencia: [columnas generadas MySQL](https://dev.mysql.com/doc/refman/8.0/en/create-table-generated-columns.html). La compatibilidad objetivo no se presenta como una prueba ejecutada en MySQL.

## Seguridad y aceptación manual

Mutaciones mediante POST con CSRF, consultas parametrizadas, listas de campos permitidos, escape HTML y errores públicos genéricos. `RegistroSeguro` guarda únicamente evento, categoría, hora UTC y referencia aleatoria bajo logs, sin cuerpos de solicitud, SQL, mensajes nativos, contraseñas ni DSN. Los logs permanecen fuera de public y excluidos de Git.

1. Administrador: crear una plantilla desde una distribución física confirmada, o marcarla demostrativa para ejercicios sin habilitar unidades reales.
2. Editar la unidad: completar marca/modelo/año, seleccionar plantilla compatible, comprobar capacidad y confirmar inspección física.
3. Administrador/checadora: preparar un viaje con ruta válida y recursos disponibles. Revisar fechas de preparación y ausencia de salida.
4. Consultar detalle, mapa y trayectos. La ocupación local es cero porque no hay ventas implementadas.
5. Confirmar salida; comprobar indisponibilidad de recursos y rechazo de una segunda salida.
6. Registrar llegada; comprobar historial, duración y liberación de recursos.
7. En otro preparado sin boletos, administrador puede cancelar con motivo; checadora/cajero no.
8. Cajero: consultar preparados y mapas; comprobar que no hay acciones de operación o administración.

Estas acciones manuales sí crean/modifican registros. No se ejecutaron con unidades reales durante la implementación, porque su configuración física aún no está confirmada. Las pruebas de ocupación comercial usan únicamente datos ficticios en aislamiento.

## Pruebas y pendientes

Ejecutores propios: `tests/sprint04-mariadb.php`, `tests/sprint04-configuracion.php`, `tests/sprint04-local-lectura.php`, `tests/sprint04-navegador.js`. El de MariaDB solo acepta la instancia aislada identificada. El navegador sirve HTML de ensayo y assets reales en loopback, rechaza POST y prueba la CSP, editor, consultas sin JavaScript y tamaños 1440/390.

Regresiones esenciales: login, usuarios, vehículos, ajustes HU-04 e infraestructura PDO. La expectativa de localhost en `pdo-infrastructure.php` se actualizó por la nueva regla autorizada y se añadieron DNS remoto/IPv6, conservando rechazos de inyección y cuenta root. El fixture CGI de login fija un APP_URL ficticio controlado para no heredar el dominio del .env del desarrollador; conserva sus comprobaciones de cookies/CSRF y verifica redirecciones al dominio configurado. Windows puede omitir variables de entorno vacías al iniciar CGI. No se editaron las suites académicas de tests/Backend, tests/Frontend ni sus manifiestos.

Pendientes empresariales: inspección de las 17 unidades, plantillas definitivas, revisión geográfica de rutas 9/10 y corrección autorizada de ruta 4. Pendientes de aceptación: sesiones reales, impresoras en Sprint V, Linux/MySQL del alojamiento elegido y accesibilidad asistida con lector de pantalla. Ninguno se presenta como probado.

## Resultados de validación ejecutada

| Verificación | Resultado |
|---|---:|
| Sprint IV en MariaDB aislada, instalación nueva y con prefijo | 91 comprobaciones aprobadas |
| Carreras con procesos/conexiones independientes | 3 escenarios aprobados |
| Chrome: siete vistas a 1440/390, CSP, editor, teclado y sin JS | 69 comprobaciones aprobadas |
| Configuración local/remota y URL base sin conexiones remotas | 22 aprobadas |
| Integración con PDO local en transacción READ ONLY | 12 consultas/renderizados aprobados |
| Login MVC y cookies/CSRF CGI | 75 aprobadas |
| Administrador inicial con dobles, sin alta real | 170 aprobadas |
| Vehículos con memoria/sesión/PDO simulados | 1048 aprobadas |
| Usuarios con memoria/PDO simulados | 630 aprobadas |
| Ajustes de rutas HU-04 | 56 aprobadas |
| Infraestructura PDO sin conexión | 36 aprobadas |
| Sintaxis PHP de implementación y pruebas | 60 archivos, cero errores |
| Sintaxis JS/PowerShell y git diff --check | Correctas |
| Once archivos locales ajenos con huella previa | Sin modificaciones |

HTTP real anónimo: inicio 200; plantillas/viajes redirigen al login con 303; asientos.css responde 200. No se afirma un inicio de sesión real ni aceptación empresarial de distribuciones. Las pruebas académicas completas no se ejecutaron ni se etiquetan como aprobadas.

Los datos locales finales conservan 17 vehículos, 13 conductores, 14 rutas, 34 paradas, 47 asociaciones, 27 tarifas y cuatro viajes FINALIZADO. Venta/boleto/reembolso/plantilla_distribucion/boleto_tramo continúan sin filas. Ninguna configuración de la empresa se dedujo de los ejemplos de prueba.

Commits de esquema, implementación y accesibilidad: `897ccb2`, `cc5b2a8`, `45ce48d`; el bloque final de pruebas/documentación se registra mediante un commit separado. main/origin/main permanecen en la base original; no se hizo push.

## Inventario de archivos del Sprint IV

A = creado; M = modificado. Excluye cambios ajenos conservados.

```text
A	app/Console/InstaladorEsquema.php
A	app/Console/TerminalPosix.php
M	app/Controllers/OperacionController.php
A	app/Controllers/PlantillaController.php
M	app/Controllers/VehiculoController.php
M	app/Controllers/ViajeController.php
M	app/Http/IntegracionSprint03.php
M	app/Http/Respuesta.php
M	app/Http/Vista.php
M	app/Repositories/ConnectionFactory.php
A	app/Repositories/DisponibilidadRepository.php
M	app/Repositories/PdoCatalogoOperacionRepository.php
A	app/Repositories/PdoDisponibilidadRepository.php
M	app/Repositories/PdoGestionUsuarioRepository.php
A	app/Repositories/PdoPlantillaRepository.php
M	app/Repositories/PdoTipoServicioRepository.php
M	app/Repositories/PdoVehiculoRepository.php
M	app/Repositories/PdoViajeRepository.php
A	app/Repositories/PlantillaRepository.php
A	app/Repositories/VehiculoSprint04Repository.php
A	app/Repositories/ViajeSprint04Repository.php
M	app/Security/SesionPhp.php
M	app/Services/AutorizacionService.php
A	app/Services/DisponibilidadService.php
A	app/Services/DistribucionAsientos.php
M	app/Services/OperacionSprint03Service.php
A	app/Services/PlantillaService.php
A	app/Services/RegistroSeguro.php
M	app/Services/RutaService.php
M	app/Services/ServicioOperacion.php
M	app/Services/VehiculoService.php
M	app/Services/ViajeService.php
M	app/Views/inicio.php
A	app/Views/partials/asientos-mapa.php
M	app/Views/partials/cabecera.php
M	app/Views/partials/gestion-inicio.php
M	app/Views/partials/operacion-campos.php
M	app/Views/partials/operacion-formatos.php
M	app/Views/partials/viaje-datos.php
A	app/Views/plantillas/formulario.php
A	app/Views/plantillas/listado.php
M	app/Views/vehiculos/confirmacion.php
M	app/Views/vehiculos/formulario.php
M	app/Views/vehiculos/listado.php
M	app/Views/viajes/detalle.php
M	app/Views/viajes/listado.php
A	app/Views/viajes/preparar.php
A	app/Views/viajes/transicion.php
M	app/bootstrap-web.php
A	config/Aplicacion.php
M	config/database.php
M	database/check-connection.php
M	database/install.sql
A	database/migrations/20261202_006_sprint04.up.sql
A	database/migrations/20261202_007_ocupacion_por_tramo.up.sql
M	database/migrations/README.md
M	docs/05-documentacion-tecnica/README.md
A	docs/05-documentacion-tecnica/general/sprint04-disponibilidad-operacion.md
A	public/assets/css/asientos.css
A	public/assets/js/asientos.js
M	public/assets/js/tarifas-lote.js
M	public/index.php
M	routes/web.php
M	scripts/crear-administrador-inicial.php
A	scripts/instalar.php
A	scripts/sprint04-migrar.php
A	scripts/sprint04-verificar.ps1
M	tests/login-mvc.php
M	tests/pdo-infrastructure.php
A	tests/sprint04-configuracion.php
A	tests/sprint04-local-lectura.php
A	tests/sprint04-mariadb.php
A	tests/sprint04-navegador.js
```
