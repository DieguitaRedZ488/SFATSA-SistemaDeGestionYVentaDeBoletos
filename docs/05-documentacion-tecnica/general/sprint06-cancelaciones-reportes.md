# Sprint VI — Cancelaciones, devoluciones y reportes

Implementación local realizada el 2 de diciembre de 2026, Ciudad de México. HU-09 y HU-10 implementadas; ampliación de reportes operativos HU-11 y de la verificación/reimpresión HU-08. Hosting sin consultar ni modificar. La aceptación manual integral y la verificación física de vehículos permanecen pendientes.

## 1. Integración, rama y cambios ajenos

Sprint V se verificó en `feature/sprint-05`, con `ea5a264`, `6dc83db` y `0fd3b16`. Se integró por fast-forward en `main` y se publicaron ambas ramas. La comprobación remota confirmó `main` y `feature/sprint-05` en `0fd3b1649b60a50a5276d882865899fe197d212e`. Se conservaron todas las ramas anteriores.

Sprint VI se desarrolló en `feature/sprint-06`, creada desde ese `main`. Commits de implementación:

- `2e9704e`: trazabilidad, índices, respaldo y migración 009.
- `382a15d`: cancelaciones, devoluciones, consultas, reportes, QR y navegación.
- El commit que incorpora este informe contiene pruebas, documentación y la comprobación adicional de cronología de cancelación de viajes. Consultar `git log main..feature/sprint-06 --oneline` para su identificador final.

VI no está integrado en `main` ni publicado. Se preservaron los cambios ajenos de `.gitignore`, `public/assets/js/rutas.js`, `usuarios.js`, `vehiculos-placa.js`, Composer/npm de raíz, pruebas académicas Backend/Frontend, configuración de pruebas y documentación sin seguimiento. Ninguno se incluyó en estos commits. No se utilizaron operaciones destructivas ni se cambiaron credenciales o configuraciones del hosting.

## 2. Requisitos y decisiones posteriores

Fuentes consultadas: `docs/01-gestion-del-proyecto/product-backlog.docx`, `sprint-backlog-general.docx`, los casos de uso `docs/02-documentacion-por-sprint/sprint-06/casos-de-uso/HU-09.mdj` y `HU-10.mdj`, los informes IV/V y la autorización detallada de Sprint VI.

Se mantiene la cancelación **completa** de la venta; no se encontró un requisito obligatorio de cancelación parcial. El backlog exige búsqueda, autorización administrativa, conservación de cancelación y consultas de ventas/pagos/reembolsos por periodo; no exige apertura/cierre formal de turnos. Se implementa resumen de operaciones de caja, sin simular arqueo físico.

Las decisiones posteriores precisan reglas que los documentos generales no detallaban: venta/cancelación ordinaria solo en PREPARADO; devolución íntegra sin penalización; separación entre cancelación y entrega efectiva; cancelación administrativa de viaje con ventas; QR auténtico finalizado sin utilidad para abordar; cálculo por fechas efectivas y ocupación por segmentos. No se implementaron venta en recorrido, reservas, internet, pasarela, GPS, aplicación móvil, abordaje, contabilidad completa ni facturación fiscal.

## 3. Roles y accesos

| Función | ADMINISTRADOR | CAJERO | CHECADORA |
| --- | --- | --- | --- |
| Consultar operaciones y reimprimir | Todas | Propias | No |
| Cancelar venta completa | Con reautorización administrativa | Propia, con autorización administrativa | No |
| Registrar devolución entregada | Con reautorización administrativa | Propia, con autorización administrativa | No |
| Cancelar viaje con sus ventas | Sesión administrativa y reautorización | No | No |
| Reporte financiero | Todas / filtros | No | No |
| Resumen de caja | Todos / responsable seleccionado | Propio | No |
| Reporte operativo | Sí | No | Sí |

Se conserva la venta exclusiva del perfil CAJERO y los permisos previos de viajes. La sesión del cajero no se sustituye para autorizar: el administrador introduce sus credenciales en el formulario de la operación. No se guarda su contraseña ni se crea una sesión administrativa paralela. Cada operación requiere una autorización nueva.

Rutas locales, tras iniciar sesión:

- `http://sfatsa.test/?ruta=operaciones`: filtros, búsqueda y paginación de ventas.
- `/?ruta=operaciones.detalle&folio=V-…` o `B-…`: venta original, pago, boletos, autorización y devolución.
- `/?ruta=operaciones.imprimir&folio=V-…&ancho=58` o `80`: reimpresión original; cancelados marcados **CANCELADO · SIN VALIDEZ**.
- POST `operaciones.cancelar` y `operaciones.reembolsar`: nunca disponibles por GET.
- `/?ruta=operaciones.viaje&viaje=ID`: impacto de cancelación del viaje; también enlazado desde el detalle de viajes y el reporte operativo. POST `operaciones.cancelar-viaje` confirma.
- `/?ruta=reportes.financiero`, `reportes.caja` y `reportes.operativo`: filtros y reportes según rol.
- Agregar `&formato=csv` exporta; `&formato=imprimir` prepara el reporte completo para impresión/PDF nativos.
- `/?ruta=boletos.verificar&codigo=IDENTIFICADOR`: consulta pública mínima y de solo lectura.

Las rutas respetan `APP_URL`, HTTPS y subdirectorios. No se incorporó una URL de hosting fija.

## 4. Cancelación completa de una venta

1. Buscar por folio o filtros; consultar operación, pago, boletos y viaje.
2. Capturar motivo no vacío y confirmar explícitamente. Introducir usuario/contraseña de administrador activo.
3. El servidor valida CSRF y rechaza campos extra, incluyendo precios/importes aportados por el cliente.
4. En transacción, coordinar el cerrojo administrativo existente, bloquear/revalidar al responsable y al autorizador; verificar la contraseña bajo bloqueo. Solo ADMINISTRADOR/CAJERO activos pueden solicitar; el cajero se limita a sus ventas.
5. Bloquear el viaje antes de venta/pago/boletos. Exigir un único viaje PREPARADO, venta PAGADA, pago íntegro y boletos EMITIDOS cuya suma histórica coincida con el importe pagado.
6. Conservar todos los datos originales; actualizar estado/fecha/motivo de cancelación, administrador autorizador y solicitante. Invalidar todos sus boletos y usar `PdoDisponibilidadRepository::liberar` para marcar únicamente sus tramos CANCELADOS.
7. Confirmar toda la transacción o revertirla completamente. La venta cancelada queda con devolución pendiente; **no se inserta un reembolso automáticamente**.

Los asientos pueden volver a venderse en segmentos compatibles mientras el viaje siga PREPARADO. Se conservan las ocupaciones de otras ventas y el historial de las anuladas. Duplicados, venta inexistente, datos incoherentes y cancelaciones tras salida/finalización se rechazan. Reenviar la confirmación original de una venta ya cancelada devuelve su operación original; no la reactiva ni genera nuevos boletos.

## 5. Devolución pendiente y efectuada

Una venta cancelada con pago original y sin fila de devolución representa una obligación **pendiente**. No se inventa una fecha de entrega. El detalle muestra el importe completo derivado del pago y un formulario separado.

El personal debe seleccionar un método habilitado (EFECTIVO, TARJETA o TRANSFERENCIA), motivo, referencia opcional y confirmar expresamente que **ya entregó el importe completo**. Se requiere autorización administrativa nueva. El sistema registra la entrega presencial declarada; no ejecuta transferencias ni revierte transacciones bancarias.

El servidor obtiene el importe de `pago`, comprueba su coincidencia con la venta, bloquea la venta y las relaciones, exige CANCELADA y ausencia de devolución previa y registra `reembolso` con fecha efectiva, responsable y administrador autorizador. La fecha no puede anteceder a cancelación/cobro. No admite importe enviado por navegador, cantidades superiores, negativas ni parciales. La UNIQUE existente `uq_reembolso_venta` impide una segunda devolución incluso en concurrencia.

El método devuelto puede diferir del original, con registro explícito y autorización; no se deduce automáticamente. La referencia es opcional al no existir una política empresarial que la haga obligatoria. La empresa debe validar esta política en su aceptación, sin convertir este registro en una pasarela.

## 6. Cancelación excepcional de viaje

El administrador revisa todas las ventas afectadas y el motivo antes de confirmar. La vista contiene una huella de folios, importes y estados. El servidor vuelve a consultar bajo bloqueo; si se vendió o cambió alguna operación desde la revisión, rechaza la confirmación y pide revisar nuevamente.

En una sola transacción se bloquea el viaje PREPARADO, se cancelan todas sus ventas PAGADAS, se invalidan/liberan sus boletos y se comprueba que no quede ninguno activo. Solo entonces se marca el viaje CANCELADO, liberando las restricciones de vehículo/conductor abiertos. Las devoluciones pendientes quedan identificadas en las ventas; no se finge haber entregado dinero. La operación comparte una única fecha de cancelación y rechaza un reloj anterior a la preparación.

Una inconsistencia o error revierte todas las cancelaciones y la liberación de recursos. EN CURSO/FINALIZADO no admiten esta cancelación. El procedimiento anterior de viajes sigue rechazando una cancelación directa cuando existen boletos; el acceso visible conduce al procedimiento comercial controlado.

La condición para liberar recursos es que no quede ningún boleto activo y todas las operaciones afectadas sean consistentes/canceladas, con sus devoluciones pendientes conservadas. No se retiene indefinidamente un vehículo hasta que todos los clientes reciban su devolución. Si hubo avería, el administrador debe revisar la condición física y marcar el vehículo INACTIVO antes de volver a asignarlo; no se deduce una baja mecánica automáticamente del texto del motivo.

## 7. QR y reimpresión

Se conservan identificadores públicos y QR originales. La consulta distingue:

- ACTIVO: boleto auténtico de viaje preparado.
- EN_CURSO: auténtico asociado a viaje en curso; la consulta no registra abordaje.
- FINALIZADO: auténtico, viaje finalizado, **no utilizable para abordar**.
- CANCELADO: boleto, venta o viaje cancelados; no válido para abordar.
- Código inválido/desconocido: 404, sin datos internos.

No se publica cajero, pago, referencia ni información personal. No hay consumo de boleto ni control de reuso físico. La reimpresión toma datos persistidos, conserva folio, precio, trayecto y fecha y muestra la anulación de manera visible también en el papel. No crea un nuevo cobro ni una nueva ocupación.

El test anterior del Sprint V se ajustó únicamente en la expectativa de un QR cuyo viaje ya estaba FINALIZADO: ahora debe resultar auténtico-finalizado y no utilizable, conforme a esta regla aprobada. No se alteraron pruebas académicas ajenas.

## 8. Reportes financieros y resumen de caja

Los reportes se calculan desde datos persistidos en una transacción READ ONLY con aislamiento REPEATABLE READ, evitando que distintas tablas del mismo reporte representen instantes incompatibles. Los importes usan DECIMAL/centavos enteros; los totales pueden superar el tamaño de un pago individual sin pasar por floats.

- Ventas por día/periodo: `venta.fecha_venta`, cantidad e importe de las operaciones originales.
- Boletos emitidos: `boleto.fecha_emision`; cancelados del periodo: `venta.fecha_cancelacion`, sin suponer que cancelar devuelve dinero.
- Bruto cobrado: `pago.importe` y `pago.fecha_pago`, incluyendo cobros de ventas luego canceladas.
- Devuelto: únicamente `reembolso.importe` y su `fecha_reembolso` efectiva.
- Ingreso neto: cobrado menos entregas efectivas del periodo. Puede ser negativo; **no es utilidad empresarial**.
- Pendiente al final del periodo: cancelaciones anteriores al fin consultado sin devolución entregada antes de ese fin, incluidas deudas de periodos previos. Una devolución posterior no altera ese saldo histórico anterior.
- Desglose por fecha efectiva, método, cajero original, ruta y servicio; balance por método con cobros, devoluciones, neto y número de movimientos.

La consulta comercial ofrece filtros por periodo, folio, cajero, ruta, viaje, método y estado, con 20 filas por página; el cajero no puede ampliar su ámbito manipulando los filtros. Si se solicita una página fuera de rango se vuelve a una página con datos.

En **caja**, el recibido y cambio suman únicamente EFECTIVO. Los cobros netos en efectivo equivalen a recibido menos cambio; tarjeta/transferencia se identifican por separado. Las devoluciones se atribuyen a `reembolso.id_usuario`, que entregó el dinero, mientras los cobros se atribuyen a `pago.id_cajero`. El detalle de ventas y sus pendientes siguen vinculados al cajero original. Así, una devolución realizada por un administrador aparece en su resumen como responsable, sin atribuir falsamente esa salida a la caja original.

El filtro de método utiliza el método efectivo de cada cobro/devolución; para obligaciones pendientes utiliza el método del pago original, pues aún no se conoce el método futuro de entrega. Se rechazan filtros que no corresponden al tipo de reporte en lugar de mostrarlos como aplicados sin efecto.

No hay arqueo físico, apertura/cierre formal de turnos, diferencias inventadas ni contabilidad general. Las fechas se presentan en CDMX.

## 9. Reportes operativos, CSV y PDF

El reporte operativo permite periodo, ruta, viaje, vehículo, conductor y estado; muestra PREPARADO/EN_CURSO/FINALIZADO/CANCELADO, recursos distintos utilizados, salida/llegada, duración en segundos, capacidad histórica, boletos activos, ocupación de cada segmento y máxima simultánea. La demanda cuenta documentos emitidos/cancelados por ruta; no pasajeros abordados.

El periodo de viajes se basa en salida efectiva o, si no existe, preparación. La demanda se basa en emisión de boletos. Estados/ocupación corresponden al momento de consulta; no se simula un estado pasado del viaje. Para servicios continuos se calcula el máximo de ocupación entre segmentos, sin dividir todos sus boletos entre la capacidad. Los cuatro viajes previos sin distribución mantienen la indicación de ausencia de un mapa verificable; no se inventa su ocupación física.

Listado operativo paginado, 20 viajes por página. Exportación/impresión completa reúne todas las filas seleccionadas hasta 10000; si excede ese límite se exige reducir periodo/filtros, sin truncar silenciosamente. Los grupos financieros son agregados; no se ocultan movimientos de los totales por paginar sus documentos de origen.

CSV UTF-8 con BOM, campos delimitados/escapados mediante `fputcsv` y neutralización de fórmulas al inicio, incluso tras espacios. La protección puede presentar valores negativos como texto en hojas de cálculo. Incluye SFATSA, tipo, periodo, filtros, fecha, totales y tablas; no incorpora credenciales. La versión de impresión conserva identidad, periodo/filtros, fecha y datos, ocultando navegación y botones. Se usa impresión/PDF del navegador sin otra dependencia PHP PDF.

## 10. Base de datos final y migración

**18 tablas y 34 FK**, sin nuevas tablas. Se reutilizan `venta`, `boleto`, `pago`, `boleto_tramo`, `viaje`, `usuario` y `reembolso`.

| Objeto | Cambio 009 |
| --- | --- |
| `venta` | `id_usuario_solicitud_cancelacion` nullable, FK restrictiva a `usuario`; índices por `fecha_cancelacion` y `fecha_venta` |
| `reembolso` | `id_usuario_autorizacion` nullable y FK restrictiva, `referencia` VARCHAR(120), CHECK `importe>0`, índice por fecha/método |
| `boleto` | Índice por `fecha_emision` |

Los campos nuevos admiten NULL para historia anterior; las operaciones nuevas siempre registran responsable/autorizador. No se eliminan movimientos ni se cambian folios, importes, nombres históricos o fechas originales. La restricción única de devolución completa ya existía y se conserva. No se añadió una tabla de cancelaciones redundante ni una fila de reembolso pendiente que pareciera dinero entregado.

Se verificaron hashes de todas las columnas originales de las 18 tablas, además de cantidades. Estado local conservado: 17 vehículos, 13 conductores, 14 rutas, 34 paradas, 47 `ruta_parada`, 27 tarifas, cuatro viajes FINALIZADOS; `venta`, `pago`, `boleto`, `boleto_tramo`, `reembolso` y `plantilla_distribucion` continúan vacías. Las 17 unidades siguen sin configuración física verificada.

`database/install.sql` incorpora 001–009 para bases vacías y el instalador existente admite bases con prefijo. Se ensayó esa instalación limpia en una base prefijada de la instancia aislada, obteniendo 18 tablas/34 FK. Los SQL 006/007/008 no se modificaron. No se ofrece un DOWN destructivo que borre historia financiera.

## 11. Respaldo y comprobación de restauración

Respaldo exacto, privado y fuera del árbol web:

```text
C:\Users\minid\AppData\Local\SFATSA\respaldos\sprint06-20261202-225104-8f45682e0fea4b7cb73408653cafea35\sfatza-pre-sprint06.sql
```

SHA-256 del dump:

```text
6e02acb0ac2ee3e1809d8308a1b525a0c6f57a4c09e8913a25e673667f9c091f
```

Migración `database/migrations/20261202_009_sprint06.up.sql`, huella exacta ejecutada:

```text
5d33c4db7e777947c19c3a51d165ec568abeee6fd0f3936b24bc7561b71ade19
```

El dump incluye esquema/datos y objetos programados, con ACL limitada al usuario local/SYSTEM. La conexión administrativa de XAMPP se cargó solo en memoria; el archivo efímero de conexión del cliente se retiró al terminar. No se imprimieron contraseñas ni se ampliaron grants web.

Se restauró en MariaDB privada con named pipe y datadir únicos, TCP deshabilitado y puerto 0. Se verificaron identidad, estructura, registros y conservación tras 009; las pruebas usaron unidades/plantillas explícitamente ficticias solo allí. Se apagó cada instancia comprobando su identidad. Respaldo y evidencia se conservan.

Aplicación local: **2026-12-03T05:20:00Z**, 2 de diciembre a las 23:20 CDMX, después del ensayo. Se conservan `respaldo06.json`, `ensayo06.json`, `pruebas06.json`, `regresion05-sobre06.json` y `aplicada06.json`. Un ensayo posterior al refuerzo de cronología volvió a aprobar sin reaplicar localmente la migración.

Referencia del procedimiento ejecutado, **no repetir aplicación**:

```powershell
php scripts/sprint06-migrar.php --respaldar $directorioPrivadoNuevo
powershell -NoProfile -File scripts/sprint06-verificar.ps1 -Respaldo $directorioPrivado
powershell -NoProfile -File scripts/sprint06-verificar.ps1 -Suite SprintV -Respaldo $directorioPrivado
php scripts/sprint06-migrar.php --aplicar-local $directorioPrivado
php tests/sprint06-local-lectura.php $directorioPrivado
```

El aplicador exige identidad/contenido de origen coincidentes, huella del dump y recibos recientes de ensayo/pruebas de esta migración. Establece mantenimiento y drena escritores antes del DDL. Ante aplicación parcial conserva mantenimiento para inspección: DDL tiene commits implícitos. No restaurar automáticamente encima de operaciones posteriores ni ejecutar `install.sql` sobre una base poblada. El orquestador administrativo es deliberadamente local de Windows; no accede a hosting.

## 12. Integridad y seguridad

Se mantienen autenticación por cuenta activa, autorización por operación/rol/propietario, CSRF, allowlists de campos/rutas/vistas, consultas parametrizadas, escape de salida, respuestas 303 tras operaciones, CSP sin eventos/estilos inline y logs sin SQL/credenciales. Las exportaciones requieren la misma autorización que la pantalla.

Cancelaciones/devoluciones coordinan el cerrojo administrativo y bloquean usuarios en orden estable, revalidando al autorizador bajo bloqueo; venta conserva su flujo sin cerrojo administrativo global. El viaje se bloquea antes de sus ventas/boletos. La salida usa la misma fila de viaje: si salió primero, se rechaza cancelar; si se canceló primero, la salida ve su estado resultante. Venta, liberación de tramos y salida conservan coherencia en conexiones concurrentes.

Los bloqueos, la UNIQUE de ocupación por segmento y la UNIQUE de devolución complementan validaciones del servidor. Hay reversión completa ante fallos de persistencia. La contraseña de autorización nunca se introduce en la sesión, URL, redirección o exportación; se limpia del POST al terminar. La interfaz limpia ese campo al volver a la página. Cinco autorizaciones erróneas bloquean nuevos intentos durante diez minutos en esa sesión; la cuenta activa y el rol se comprueban nuevamente en cada operación.

## 13. Resultados reales de pruebas

| Verificación | Resultado |
| --- | --- |
| `tests/sprint06-mariadb.php` | 84 comprobaciones; dos carreras reales multiproceso; avisos PHP tratados como errores |
| `tests/sprint06-navegador.js` | 60 comprobaciones, ocho vistas a 1440/390 px, autorizaciones, doble envío, CSV, PDF y boleto cancelado impreso |
| `tests/sprint06-local-lectura.php` | 22 comprobaciones locales READ ONLY, conservación de registros/grants, reportes vacíos e historial real |
| Sprint V sobre esquema VI en restauración independiente | 68 comprobaciones, dos carreras reales; venta/cobro/ocupación/QR/reimpresión y rollback |
| Login MVC | 75 aprobadas |
| Ajustes HU-04 | 56 aprobadas |
| Configuración portable IV | 22 aprobadas |
| Sintaxis | 223 PHP sin errores; JavaScript/PowerShell válidos; diff sin errores de espacios; archivos posteriores de cronología/vista comprobados individualmente |
| HTTP local Apache | operaciones/finanzas/CSV anónimos 303; cancelar por GET 405; QR inválido 404; .env público 404; CSS 200 |

Las pruebas abarcan búsqueda/ámbito por cajero, motivo, permisos, reautorización, conservación de sesión/CSRF, limitación de intentos, duplicados, cancelación tardía, invalidación/liberación y reventa por segmentos, devolución pendiente/entregada, importe no manipulable, métodos diferentes de cobro y devolución, datos históricos, cancelación completa de viaje, revisión de impacto cambiada, cronología y recursos liberados.

Un fallo inducido en el segundo boleto durante cancelación demostró que venta y ocupaciones siguen activas tras rollback; otro fallo al registrar devolución dejó la deuda pendiente. Los triggers de ensayo se crearon y retiraron únicamente en la instancia aislada. Las carreras prueban cancelación/salida y cancelación/nueva venta; las del V añaden dos cajeros y venta/salida. No se alteraron registros reales para generar casos.

Ejemplo controlado **solo de ensayo**: cobro de 24.70 el día 1, cancelación el día 2, devolución el día 3. Se verificó neto 24.70/0.00/-24.70 por esos días y 0.00 acumulado; pendiente 24.70 al final del día 2 aun tras registrar la entrega posterior. Otro caso verificó tres boletos continuos activos, capacidad 2 y máxima ocupación simultánea 2.

Evidencia final de persistencia:

```text
C:\Users\minid\AppData\Local\Temp\sfatsa-demo-restore-fd31374bcc0547b1a9c13fad4d542cbf\ui06
```

Evidencia de navegador/PDF y capturas revisadas:

```text
C:\Users\minid\AppData\Local\Temp\sfatsa-demo-restore-8395206a345348d0833f65b35d26e5d9\ui06
```

No se realizó la aceptación manual completa ni se probó hardware térmico real. Las pruebas académicas ajenas no se modificaron. La comprobación nueva del reloj no alteró esquema ni requirió otra aplicación de 009.

## 14. Archivos y componentes

Nuevos: `ComercialController.php`; `PdoReporteRepository.php`; servicios `CancelacionService.php`, `ConsultaComercialService.php`, `ReportesService.php`; vistas `app/Views/comercial/{listado,detalle,viaje}.php` y `reportes/{financiero,caja,operativo}.php`; parciales `comercial-autorizacion.php`, `comercial-paginacion.php`, `reporte-filtros.php`; `public/assets/css/comercial.css`, `public/assets/js/comercial.js`; migración 009; `scripts/sprint06-{migrar.php,verificar.ps1}`; tres pruebas sprint06 y este informe.

Ampliados: `PdoVentaRepository.php` (consulta/auditoría/listado), `VentaService.php` (estados públicos QR), bootstrap, allowlist de vistas y rutas, composición en `public/index.php`, navegación/cabecera, reimpresión/verificación de ventas, enlace de cancelación en detalle de viajes y CSS térmico. Actualizados `database/install.sql`, README de migraciones/documentación y una expectativa del test propio V relativa al viaje FINALIZADO.

Se reutilizaron `pago`, `reembolso`, los campos originales de cancelación, `PdoDisponibilidadRepository::liberar`, el repositorio de viajes y sus restricciones de recursos, `RelojOperacion`, `Dinero`, autenticación/sesión/CSRF, `RegistroSeguro`, `Aplicacion` y componentes visuales. Se separó la consulta agregada de reportes para evitar multiplicar cobros al unir varios boletos. No se añadieron frameworks ni dependencias de PDF/gráficas.

## 15. Estado de los seis sprints y pendientes

| Sprint | Estado funcional local |
| --- | --- |
| I — HU-01/HU-03 | Acceso, usuarios y conductores conservados; autenticación y permisos reutilizados |
| II — HU-02/HU-04 | Vehículos, rutas/paradas/servicios conservados; configuraciones físicas reales pendientes |
| III — HU-05/HU-06 | Tarifas y operación de viajes conservadas; ciclo PREPARADO/EN_CURSO/FINALIZADO ya ampliado en IV |
| IV — HU-07/HU-11 | Plantillas, snapshots, disponibilidad/consultas por segmentos; reportes operativos ampliados en VI |
| V — HU-08 | Venta presencial, tres pagos, emisión, QR y reimpresión; integrado/publicado en main |
| VI — HU-09/HU-10 | Cancelación/devolución y reportes implementados en rama propia; sin integrar/publicar |

No hay fallos conocidos pendientes en los casos automatizados informados. Esto no sustituye la aceptación de la empresa. Pendientes explícitos: verificar físicamente las 17 distribuciones y sus capacidades comerciales; recorrido manual integral; prueba de impresora/papel/lector QR real; aceptación de métodos/referencias y responsabilidades operativas; validación en MySQL/Linux y hosting definitivo; autorización posterior de integración/despliegue.

No se inventaron mapas ni plantillas de Hiace/Urvan/Sprinter/Crafter por nombre de modelo. La estructura y bloqueo por mantenimiento existentes se conservaron; no se añadió un módulo nuevo de captura de mantenimientos en este sprint. Si se requiere ese módulo adicional, debe revisarse como alcance de operación antes de producción. Cancelaciones parciales, pagos divididos, turnos formales y abordaje QR no están implementados ni se presentan como tales.

## 16. Requisitos del hosting y medidas preventivas

Un único código PHP >=8.2 de 64 bits, PDO MySQL, mbstring, JSON, sesiones y DateTime; MySQL >=8.0.16 o MariaDB >=10.6, InnoDB/utf8mb4 y CHECK efectivos. Ejecución comprobada en Windows, MariaDB 12.0.2 y PHP 8.5.12; MySQL/Linux no se ejecutaron aquí. No se agregaron dependencias nuevas: QR conserva Composer de producción en `dependencies/qr`, separado del académico de raíz.

Publicar exclusivamente `public/`; mantener app, config, dependencias, logs, .env, respaldos y migraciones privados. Configurar APP_URL absoluto con dominio/subdirectorio y HTTPS; DB_HOST/PORT/DATABASE/USERNAME/PASSWORD independientes y TLS/DB_SSL_CA para acceso remoto cuando corresponda. No trasladar credenciales administrativas XAMPP al hosting ni servir la raíz del repositorio. Verificar sesiones/logs privados, hora/NTP CDMX, impresión, cache, backups/restauración y permisos mínimos.

Antes del despliegue autorizado: copia de producción respaldada, ensayo del esquema acumulado, instalación limpia/actualización según corresponda, prueba real MySQL/MariaDB objetivo, dependencias y código coherentes y mantenimiento controlado. El instalador permite base vacía con prefijo; los orquestadores actuales son para el entorno local de Windows. Preparar el equivalente del hosting al elegirlo. No se desplegó ni se modificó el alojamiento anterior.

## 17. Recorrido manual integral propuesto

Realizar la aceptación en una copia aislada con configuración independiente. No introducir ventas, devoluciones ni configuraciones físicas ficticias en la base operativa. Los datos demostrativos automatizados no se trasladan a los 17 vehículos reales. Si se utiliza una unidad real, confirmar su disposición con la empresa antes de avanzar.

1. **Administrador, acceso y seguridad:** iniciar/cerrar sesión; comprobar credenciales inválidas sin detalles internos, CSRF y rechazo de rutas sin sesión. Verificar que cajero/checadora no accedan a administración o reportes financieros.
2. **Administrador, usuarios y conductores:** revisar usuarios por rol, registrar los necesarios solo en la copia, probar duplicados/obligatorios, activar/desactivar y comprobar revocación. Registrar conductor con licencia obligatoria y validar disponibilidad.
3. **Administrador, base operativa:** registrar paradas, servicios y rutas con orden de puntos; DIRECTO de dos extremos y continuo con intermedios. Verificar duplicados, origen anterior al destino y dependencias. Conservar las anomalías históricas ya documentadas hasta revisión empresarial, sin corregir datos arbitrariamente.
4. **Administrador, vehículo y asientos:** revisar marca/modelo/año, placa, capacidad comercial y configuración exacta. Crear versión de plantilla compatible con disposición físicamente verificada; conductor excluido, numeración única y cantidad coincidente. Comprobar que plantilla demostrativa o unidad sin verificar no habiliten viaje operativo. Detener esta parte si falta confirmación física.
5. **Administrador, tarifas:** registrar tarifa vigente para cada trayecto que se vaya a probar, validar importes/fechas y solapamientos. No depender de un precio capturado manualmente en ventas.
6. **Checadora, preparación:** preparar viaje con recursos disponibles. Intentar doble asignación y comprobar bloqueo; consultar distribución/snapshots. Revisar disponibilidad inicial por cada trayecto.
7. **Cajero, venta:** seleccionar viaje PREPARADO, origen/destino, uno/múltiples asientos y revisar resumen. Probar efectivo recibido/cambio, tarjeta y transferencia manuales; confirmar y registrar folios. Doble clic/recarga deben conservar una sola venta. Dos cajeros sobre el mismo segmento/asiento deben producir un solo ganador.
8. **Cajero, historia y ocupación:** buscar por venta/boleto, reimprimir 58/80 mm y escanear QR. Comparar folio/precio/fecha con la venta original. En continuo probar A→B y B→C del mismo asiento; A→C debe bloquearse cuando haya superposición.
9. **Cajero con administrador, cancelación:** consultar venta preparada, probar motivo vacío y autorización inválida; cancelar con motivo/confirmación/credenciales válidas. La sesión debe seguir siendo del cajero. Comprobar todos sus boletos CANCELADOS, otras ventas intactas, QR cancelado y reimpresión marcada. Los segmentos liberados deben poder venderse nuevamente.
10. **Cajero/administrador, devolución:** verificar estado PENDIENTE antes de entregar dinero. En la copia registrar la entrega completa con método, motivo, referencia cuando corresponda y autorización. Confirmar importe no editable, estado EFECTUADO, responsable/fecha y rechazo de segundo registro. No marcar entrega real sin haberla realizado.
11. **Checadora, salida/llegada:** en otro viaje con venta válida confirmar salida. Rechazar nueva venta y cancelación ordinaria. Registrar llegada, comprobar liberación de recursos e imposibilidad de reactivar. Escanear su boleto: auténtico y finalizado, no utilizable para abordar.
12. **Administrador, avería/cancelación excepcional:** preparar otro viaje con varias ventas, revisar impacto y confirmar cancelación completa. Simular una venta nueva entre revisión/confirmación y exigir revisión nueva. Al cancelar, todas las operaciones afectadas deben quedar consistentes, recursos libres, historial conservado y devoluciones no entregadas pendientes. Revisar/inhabilitar una unidad averiada antes de reasignarla.
13. **Administrador, finanzas:** comparar manualmente ventas, cobros, cancelaciones y entregas por sus fechas. Usar periodos distintos para cobro/entrega, comprobar bruto, pendiente, devuelto y neto sin doble descuento. Revisar filtros por cajero/ruta/viaje/método, balances y agrupaciones diarias/servicio.
14. **Cajero y administrador, caja:** comparar recibido menos cambio con cobro neto efectivo; tarjeta/transferencia por separado. Verificar atribución de devolución a quien la entregó y restricción del cajero a su ámbito. No comparar con un arqueo inexistente.
15. **Checadora/administrador, operación:** filtrar estados/periodos/recursos, comprobar duración, boletos activos y máximo por segmentos. Verificar que tres boletos en recorridos contiguos no impliquen falsamente 150 % de ocupación de una unidad de dos lugares. Históricos sin mapa deben seguir indicándolo.
16. **Roles autorizados, exportación/impresión:** exportar CSV, abrirlo como UTF-8 y comprobar totales/columnas/protección de fórmulas. Preparar impresión completa de reportes y guardar PDF; revisar identidad, fechas, filtros y ausencia de menús. Probar papel y lectura QR físicos, HTTPS, dominio/subdirectorio y URL canónica en el entorno objetivo antes de producción.

Registrar para cada paso usuario/rol, datos de la copia, resultado esperado/obtenido y evidencia. Resolver hallazgos antes de autorizar integración del VI y despliegue definitivo.
