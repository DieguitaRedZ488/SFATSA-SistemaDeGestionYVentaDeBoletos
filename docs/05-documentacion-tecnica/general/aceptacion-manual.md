# SFATSA — Guía de aceptación manual de los seis sprints

Preparada el 3 de diciembre de 2026. Estos escenarios quedan para ejecución y aprobación del equipo de aceptación. La revisión técnica y visual previa no los sustituye.

## Entorno y datos

Abrir **http://sfatsa.test/**. Debe aparecer «Entorno de aceptación · Datos ficticios DEMO». La base seleccionada es `sfatza_aceptacion`, independiente de `sfatza`. No operar sobre la base original para estos escenarios.

Las contraseñas aleatorias están exclusivamente en el archivo privado local:
`C:\Users\minid\AppData\Local\SFATSA\respaldos\aceptacion-20261202-235844\accesos-locales.txt`.
No adjuntar ese archivo a incidencias, capturas, GitHub o documentos compartidos. Usar `demo_admin`, `demo_checadora`, `demo_cajero1` y `demo_cajero2`, cada uno con su contraseña indicada allí. Para probar roles simultáneamente usar perfiles de navegador independientes; dos pestañas normales comparten sesión.

Los identificadores iniciales corresponden a esta preparación. Si se crea otro entorno, consultar el recibo privado `aceptacion.json`, sección `pasos`; identificar por códigos DEMO en la interfaz, no suponer los mismos números.

| Dato inicial | Uso |
|---|---|
| `DEMO_ACEP_4`, `DEMO_ACEP_6`, `DEMO_ACEP_8`, `DEMO_ACEP_12` | Cuatro capacidades; la de seis usa tres columnas comerciales y las restantes dos |
| Marca `DEMO`, modelo `FICTICIO 8` / `FICTICIO 12` | Vehículos ficticios operables solo en esta base; no son distribuciones oficiales de fabricantes |
| `DEMO-ACEP-1` a `DEMO-ACEP-5` | Recursos de los cinco viajes iniciales |
| `DEMO-ACEP-6`, `DEMO-ACEP-7` | Disponibles para el recorrido completo y concurrencia |
| `DEMO-ACEP-8` | Vehículo y conductor inactivos |
| `DEMO-ACEP-9` | Vehículo con mantenimiento abierto |
| Conductores `DEMO ACEPTACIÓN / CONDUCTOR UNO…NUEVE` | Licencias ficticias `DEMOACEP000001`…`DEMOACEP000009`, de 14 caracteres |
| `DEMO-DIR` | Servicio directo: dos paradas; $25 por boleto |
| `DEMO-CON` | Continuo: cuatro paradas ordenadas; $25 por segmento, $75 de extremo a extremo |
| Tarifas vigentes 2026–2030 | Once tarifas en total, incluidas vencidas de 2025 y programadas de 2031 |
| Viaje #1 | Preparado continuo, ocho asientos; #1–3 ocupados y #4 reutilizado en tramos consecutivos |
| Viaje #2 | Preparado directo, doce asientos; #1 ocupado |
| Viaje #3 | Cancelado; ventas canceladas con una devolución pendiente y otra entregada |
| Viaje #4 | En curso, con un boleto |
| Viaje #5 | Finalizado, con un boleto |

Antes de modificar datos, consultar reportes del **03/12/2026**: nueve ventas, diez boletos, $600.00 cobrados, $75.00 devueltos, $525.00 netos y $75.00 pendientes. Caja de cajero uno: cobros $400.00, devolución $0; cajero dos: cobros $200.00, devolución $75.00. Los resultados cambian al ejecutar las pruebas siguientes. Guardar primero una captura del punto de partida.

## Forma de registrar resultados

Para cada escenario anotar fecha/hora, usuario, navegador, resultado (aprobado/rechazado), folios generados y evidencia. Evitar capturar contraseñas. No eliminar movimientos financieros para repetir escenarios: crear una nueva operación DEMO. El preparador es idempotente y **no restablece** datos que ya se hayan modificado durante la aceptación.

Todas las rutas siguientes se añaden al dominio local, por ejemplo `/?ruta=usuarios`. La referencia a tablas es para contrastación técnica de solo lectura; el probador realiza las acciones desde la interfaz.

## 01. Acceso, sesión y roles — Sprint I / HU-01

**Rol y módulo:** los cuatro usuarios DEMO; `/?ruta=login`, `/?ruta=inicio`.

1. Intentar entrar con campos vacíos y luego con una contraseña incorrecta.
2. Entrar como administrador con el archivo privado; revisar cuenta, menú e inicio.
3. Cerrar sesión, usar Atrás y abrir una ruta protegida.
4. Repetir con checadora y ambos cajeros en perfiles separados.

**Esperado:** vacíos e incorrectos rechazados, sesión cerrada sin acceso posterior, menú acorde al rol. Cajero puede vender y consultar sus operaciones/caja; checadora opera viajes y reporte operativo; administrador gestiona catálogos, autorizaciones y reportes.

**Negativas:** abrir `/?ruta=usuarios` como cajero; `/?ruta=reportes.financiero` como checadora; no debe concederse acceso por escribir la URL. **Tablas:** `usuario`, `rol`. **Evidencia:** inicio y menú de cada rol, rechazo sin datos privados.

## 02. Usuarios — Sprint I / HU-01

**Rol/módulo:** administrador; `/?ruta=usuarios.registrar`.

1. Registrar nombres `DEMO PRUEBA`, apellidos `ACEPTACIÓN`, usuario `demo_manual`, rol Cajero y una contraseña nueva de al menos 12 caracteres con su confirmación.
2. Buscarlo en Usuarios, editar nombres y desactivarlo.
3. Intentar entrar con esa cuenta desde otro perfil; activarla y comprobar el acceso.

**Esperado:** un registro, edición conservada y rechazo mientras está inactivo. **Negativas:** usuario duplicado, campos vacíos, confirmación distinta, contraseña corta, rol no seleccionado y nombres fuera de límite; no debe crearse una cuenta incompleta. No desactivar las cuatro cuentas de referencia durante otros escenarios. **Tablas:** `usuario`, `rol`. **Evidencia:** alta, estado y mensaje de duplicidad.

## 03. Conductores — Sprint I / HU-03

**Rol/módulo:** administrador; `/?ruta=conductores.registrar` y `/?ruta=conductores`.

1. Registrar nombres `DEMO MANUAL`, apellidos `CONDUCTOR`, licencia `DEMOACEP999999` y teléfono opcional `5551234567`.
2. Buscar, editar el teléfono y cambiar su estado a inactivo.
3. Revisar desde Preparar viaje que un conductor inactivo no pueda asignarse.

**Esperado:** datos normalizados, licencia única, estado respetado. **Negativas:** licencia repetida, símbolos, longitud distinta de 14, nombre vacío y teléfono distinto de diez dígitos. **Tablas:** `conductor`, `viaje`. **Evidencia:** ficha, validación de licencia y estado.

## 04. Plantillas y capacidad — Sprint IV / HU-07, ampliación HU-02

**Rol/módulo:** administrador; `/?ruta=plantillas`, «Crear plantilla».

1. Abrir las cuatro plantillas DEMO y comparar sus mapas. El conductor carece de número comercial.
2. Crear `DEMO_MANUAL_4`, nombre `DEMO MANUAL CUATRO`, marca `DEMO`, modelo `MANUAL`, capacidad 4; colocar un conductor y cuatro asientos numerados 1–4 mediante el editor.
3. Guardar y desde «Ver / crear versión» cambiar la disposición conservando cuatro asientos. Guardar una nueva versión.

**Esperado:** versiones separadas y numeración coherente; el conductor no suma capacidad. **Negativas:** capacidad distinta del número de asientos, dos conductores, asiento duplicado y código repetido como plantilla nueva. Si se usa Configuración avanzada, probar posiciones duplicadas y formato inválido; debe rechazarse sin guardar. **Tablas:** `plantilla_distribucion`, `usuario`. **Evidencia:** ambos mapas y versiones, errores de correspondencia.

## 05. Vehículos y recursos bloqueados — Sprint II / HU-02 y Sprint IV / HU-07

**Rol/módulo:** administrador; `/?ruta=vehiculos.registrar`, `/?ruta=vehiculos`.

1. Registrar económico `DEMO-MANUAL-1`, placa `SFM-101-A`, descripción `DEMO de aceptación`, capacidad 4, estado Activo y marca/modelo `DEMO` / `MANUAL`; usar la plantilla del escenario 04 y confirmar exclusivamente la configuración ficticia de este vehículo DEMO. Completar año 2026.
2. Revisar el resumen antes de confirmar y comprobar que solo se crea una unidad.
3. En Preparar viaje comprobar los recursos `DEMO-ACEP-8` y `DEMO-ACEP-9`: inactivo no asignable y mantenimiento rechazado al confirmar si aparece como candidato.

**Esperado:** plantilla compatible con capacidad y variante; una configuración pendiente no permite preparar viajes. **Negativas:** placa/económico duplicados, año inválido, capacidad cero, marca/modelo incompatibles y plantilla de capacidad distinta. No marcar como verificadas unidades reales. **Tablas:** `vehiculo`, `plantilla_distribucion`, `mantenimiento`, `viaje`. **Evidencia:** revisión del alta, mapa, rechazo del recurso incompatible. No existe módulo nuevo de mantenimiento en este alcance: el mantenimiento DEMO se preparó como dato de prueba.

## 06. Paradas, rutas y servicios — Sprint II / HU-04

**Rol/módulo:** administrador; `/?ruta=paradas`, `/?ruta=rutas`, «Registrar» y «Detalle».

1. Revisar `DEMO-DIR`: dos paradas y servicio Directo. Revisar `DEMO-CON`: cuatro paradas en orden.
2. Registrar dos paradas `DEMO MANUAL ORIGEN` y `DEMO MANUAL DESTINO`, con referencia ficticia.
3. Registrar ruta `DEMO-MAN`, nombre `DEMO MANUAL DIRECTO`, servicio Directo y las dos paradas en ese orden; revisar y confirmar.

**Esperado:** resumen y recorrido ordenado, sin alterar rutas usadas por viajes históricos. **Negativas:** código duplicado, repetir parada, origen igual a destino, ruta directa con puntos intermedios o parada inactiva. **Tablas:** `parada`, `ruta`, `ruta_parada`, `tipo_servicio`. **Evidencia:** recorrido, resumen y errores.

## 07. Tarifas y vigencias — Sprint III / HU-05

**Rol/módulo:** administrador; `/?ruta=tarifas`, `/?ruta=tarifas.registrar`.

1. Filtrar las tarifas DEMO y observar vigentes, vencidas y programadas.
2. Para `DEMO-MAN`, seleccionar origen/destino y registrar $35.50 con vigencia que incluya la fecha de prueba, sin solapamiento.
3. Consultar de nuevo; en ventas de `DEMO-CON` comprobar $25.00 por segmento y $75.00 de extremo a extremo.

**Esperado:** solo tarifa vigente para servicio y trayecto exactos. **Negativas:** cero, negativo, más de dos decimales, fechas invertidas, solapamiento, origen posterior al destino y edición de tarifa ya utilizada. **Tablas:** `tarifa`, `ruta_parada`, `tipo_servicio`, `boleto`. **Evidencia:** lista de estados, tarifa seleccionada y bloqueo de edición histórica.

## 08. Preparación y conflictos de recursos — Sprint III / HU-06 y Sprint IV / HU-07

**Rol/módulo:** checadora; `/?ruta=viajes.preparar`.

1. Seleccionar `DEMO-CON`, vehículo `DEMO-ACEP-6` y conductor `DEMO ACEPTACIÓN / CONDUCTOR SEIS`. Confirmar y anotar el nuevo número de viaje como **VIAJE MANUAL**.
2. Abrir su detalle y comprobar estado Preparado, capacidad 12 y mapa.
3. Intentar preparar otro viaje con ese vehículo o conductor.

**Esperado:** instantánea histórica del mapa/recorrido y recursos ocupados desde Preparado. **Negativas:** recurso omitido, inactivo, en mantenimiento, sin configuración verificada o ya ocupado. **Tablas:** `viaje`, `vehiculo`, `conductor`, `plantilla_distribucion`, `mantenimiento`, `ruta_parada`. **Evidencia:** preparación, detalle y conflicto.

## 09. Ocupación por trayecto — Sprint IV / HU-07

**Rol/módulo:** cajero o checadora; `/?ruta=viajes.detalle&id=1`.

1. Seleccionar parada 1 a 2: asiento 4 ocupado. Consultar 2 a 3: también ocupado, por un boleto diferente.
2. Consultar 3 a 4: asiento 4 disponible. De 1 a 4 debe figurar ocupado.
3. Comparar los conteos por segmento y la leyenda con el mapa.

**Esperado:** intervalos consecutivos reutilizables, superposición bloqueada, cancelados excluidos. **Negativas:** origen igual/posterior a destino; viaje directo #2 con trayecto intermedio manipulado. Consultar no reserva asientos. **Tablas:** `viaje`, `boleto`, `boleto_tramo`, `venta`. **Evidencia:** los cuatro trayectos, mapas y conteos.

## 10. Venta con efectivo y varios boletos — Sprint V / HU-08

**Rol/módulo:** cajero uno; `/?ruta=ventas`, seleccionar VIAJE MANUAL.

1. Elegir primera a cuarta parada, asientos 1 y 2, método Efectivo y recibido $200.00.
2. Pulsar Revisar venta: dos boletos a $75.00, total $150.00 y cambio $50.00.
3. Marcar confirmación y emitir. Anotar folio como **VENTA MANUAL** y ambos folios de boleto.
4. Abrir el detalle y consultar disponibilidad del viaje.

**Esperado:** una venta, dos boletos, un pago; folios diferentes; dos lugares ocupados en todos los segmentos. **Negativas:** ningún asiento, recibido $100.00, importe no numérico o con tres decimales, asiento ocupado, viaje #4 o #5 introducido en URL. No debe emitirse una operación incompleta. **Tablas:** `venta`, `boleto`, `pago`, `boleto_tramo`, `tarifa`. **Evidencia:** revisión, cambio, detalle y ocupación.

## 11. Tarjeta, transferencia e historial — Sprint V / HU-08

**Rol/módulo:** cajero dos; Ventas, VIAJE MANUAL.

1. Vender asiento 3, parada 1 a 2, por Tarjeta con referencia `DEMO-TAR-MANUAL`.
2. Vender asiento 3, parada 2 a 3, por Transferencia con referencia `DEMO-TRANS-MANUAL`.
3. Buscar por folio y revisar precio y método persistidos. No introducir datos de tarjetas reales.

**Esperado:** $25.00 cada operación, sin cambio ni captura de dinero recibido en métodos no efectivos; asiento reutilizado sin solapar. **Negativas:** intentar 1 a 3 sobre asiento 3 ya vendido, método inexistente o importe recibido manipulado para tarjeta. **Tablas:** `venta`, `pago`, `boleto`, `boleto_tramo`. **Evidencia:** métodos, referencias y dos trayectos.

## 12. Confirmaciones simultáneas — Sprints IV–V / HU-07 y HU-08

**Rol/módulo:** ambos cajeros en perfiles separados; VIAJE MANUAL.

1. Ambos seleccionar asiento 5 para 1 a 4 y preparar revisión con pago suficiente.
2. Confirmar con pocos segundos de diferencia.
3. Consultar las ventas y el mapa; actualizar la revisión del que perdió el lugar.

**Esperado:** solo una venta confirmada para el mismo asiento/segmentos; el otro recibe conflicto y debe seleccionar de nuevo. **Negativas:** doble clic y recargar el resultado de la confirmación; no crear ventas adicionales. No repetir una venta nueva si se perdió la respuesta: consultar primero operaciones recientes. **Tablas:** `venta` (clave de solicitud), `pago`, `boleto`, `boleto_tramo` (unicidad activa). **Evidencia:** resultados de ambos perfiles con hora y folios.

## 13. QR e impresión/reimpresión — Sprint V / HU-08

**Rol/módulo:** cajero propietario o administrador; detalle de VENTA MANUAL, «Consultar y reimprimir».

1. Elegir papel 58 mm y vista previa; repetir con 80 mm, escala 100 %, sin encabezado/pie del navegador.
2. Comprobar un QR por boleto, folio, precio, trayecto y asiento; reimprimir y comparar los mismos folios.
3. Abrir la URL del QR desde el mismo equipo; verificar autenticidad y estado real. Alterar el identificador: debe rechazarse.

**Esperado:** impresión sin menú, botones o encabezado administrativo, sin nueva venta/pago. El dominio `sfatsa.test` requiere resolución y acceso local: no se promete lectura desde teléfonos externos. **Negativas:** boleto desconocido y QR cancelado en escenario 15. **Tablas:** `boleto`, `venta`, `viaje`, `pago` (solo consulta). **Evidencia:** PDF 58/80, QR verificado y folios antes/después. El registro de abordaje no forma parte de la funcionalidad aprobada.

## 14. Consulta de ventas y permisos — Sprint VI / HU-09–HU-10

**Rol/módulo:** administrador y ambos cajeros; `/?ruta=operaciones`.

1. Buscar VENTA MANUAL por folio de venta y después por uno de sus boletos.
2. Filtrar periodo, cajero, ruta, viaje, método y estado; comparar con operaciones originales.
3. Como cajero dos, intentar abrir el detalle de VENTA MANUAL del cajero uno mediante URL.
4. Consultar 01/01/2000 a 01/01/2000.

**Esperado:** administrador ve todas; cajero solo las propias; sin resultados presenta estado vacío y ninguna paginación. **Negativas:** folio inválido, periodo invertido, página fuera de rango, filtro de otro cajero manipulado; nunca ampliar permisos. **Tablas:** `venta`, `usuario`, `pago`, `boleto`, `reembolso`. **Evidencia:** búsquedas, rechazo de venta ajena y estado vacío.

## 15. Cancelación completa autorizada — Sprint VI / HU-09

**Rol/módulo:** cajero uno y administrador autorizador presente; detalle de VENTA MANUAL mientras VIAJE MANUAL sigue Preparado.

1. Introducir motivo `DEMO MANUAL · Cancelación solicitada`, usuario administrador y su contraseña del archivo privado; marcar la confirmación.
2. Antes de confirmar correctamente, probar una sola contraseña incorrecta: debe rechazarse y conservar sesión de cajero. Después autorizar correctamente.
3. Consultar detalle, QR, impresión y mapa.

**Esperado:** venta cancelada, ambos boletos inválidos, segmentos liberados, responsables/motivo/hora conservados y devolución pendiente $150.00; no se registra salida de dinero todavía. **Negativas:** motivo vacío, autorización de un cajero, sin confirmación y repetir cancelación. No insistir contraseñas: existe límite de intentos. **Tablas:** `venta`, `boleto`, `boleto_tramo`, `usuario`; `reembolso` sigue sin registro para esta venta. **Evidencia:** cancelación, cajero aún autenticado, administrador registrado, QR inválido, impresión cancelada y asiento libre.

## 16. Devolución entregada — Sprint VI / HU-09

**Rol/módulo:** cajero uno, autorización administrativa; sección Devolución de VENTA MANUAL.

1. Revisar pendiente $150.00; seleccionar Efectivo, motivo `DEMO MANUAL · Entrega simulada` y referencia opcional `DEMO-ENTREGA`.
2. Marcar «importe completo ya fue entregado» solo como simulación en esta base, autorizar y registrar.
3. Consultar de nuevo y comprobar el reporte del día de entrega.

**Esperado:** una devolución completa con método, fecha efectiva, responsable y autorizador; pendiente eliminado y neto disminuye $150.00 una sola vez. **Negativas:** sin confirmar entrega, repetir devolución, devolver venta activa y manipular importe; el importe no es editable. **Tablas:** `reembolso`, `venta`, `pago`, `usuario`. **Evidencia:** pendiente antes, entrega después y efecto financiero. No usar dinero real.

## 17. Salida, venta simultánea y llegada — Sprint III / HU-06, Sprints IV–V / HU-07–HU-08

**Rol/módulo:** checadora y cajero; VIAJE MANUAL, `viajes.salida`, `viajes.llegada`.

1. Dejar como cajero una revisión de asiento libre pendiente de confirmar; en el otro perfil registrar salida del mismo viaje.
2. Confirmar la revisión anterior: debe rechazarse si la salida ya se confirmó; si ambos confirman simultáneamente, solo se admite una venta que se haya confirmado antes de la salida.
3. Comprobar En curso, fecha de salida y bloqueo de nuevas ventas/cancelaciones.
4. Registrar llegada; comprobar Finalizado, fecha, duración y disponibilidad del vehículo/conductor para otro viaje.

**Esperado:** secuencia irreversible Preparado → En curso → Finalizado, historia intacta y cero ventas después de salida. **Negativas:** llegada antes de salida, segunda salida/llegada, venta o reactivación después de finalizar. **Tablas:** `viaje`, `venta`, `boleto`, `pago`, `boleto_tramo`. **Evidencia:** ambas confirmaciones con hora, estados y recursos liberados. Completa el recorrido comercial iniciado en 08.

## 18. Cancelación excepcional de viaje — Sprint VI / HU-09 y Sprint IV / HU-07

**Rol/módulo:** administrador; detalle del viaje preparado #2, «Cancelar viaje» (`/?ruta=operaciones.viaje&viaje=2`).

1. Revisar ventas afectadas, boletos e importes antes de autorizar.
2. Como cajero, emitir otro boleto para #2 desde un perfil separado después de abrir esa revisión.
3. Intentar cancelar con revisión anterior; debe exigir consultar el impacto actualizado. Abrir de nuevo, motivo `DEMO MANUAL · Avería`, autorización y confirmación.

**Esperado:** viaje cancelado, ventas invalidadas juntas, recursos libres y devoluciones pendientes; entregar cada devolución separadamente. **Negativas:** usuario cajero invocando cancelación de viaje, viaje en curso/finalizado y revisión desactualizada. **Tablas:** `viaje`, `venta`, `boleto`, `boleto_tramo`, `reembolso`. **Evidencia:** impacto antes/después y rechazo de revisión antigua. Este escenario consume el viaje preparado #2: ejecutarlo después de revisar su venta directa.

## 19. Reportes y caja — Sprint VI / HU-10 y HU-11

**Rol/módulo:** administrador: `/?ruta=reportes.financiero`; checadora/administrador: `/?ruta=reportes.operativo`; cada cajero: `/?ruta=reportes.caja`.

1. Antes de modificar DEMO, consultar 03/12/2026 y contrastar los importes iniciales de esta guía. Después de las pruebas, sumar los folios anotados por fecha efectiva de cobro y devolución.
2. Filtrar por método y responsable. Contrastar caja de cada cajero: una devolución pertenece a quien la entrega, no necesariamente al cajero que vendió.
3. Revisar reporte operativo por ruta, vehículo, conductor y estado; comparar viaje #1 por segmentos y máximo simultáneo, no por suma de boletos.
4. Exportar CSV y preparar impresión completa/PDF; comparar con la misma consulta. Probar un periodo vacío y fechas invertidas.

**Esperado:** neto = cobros − devoluciones efectivamente entregadas; cancelación por sí sola no descuenta dinero. Pendiente es saldo al cierre, incluidas cancelaciones anteriores aún sin devolver. Filtros mediante etiquetas legibles, nunca JSON; fechas comprensibles y sin paginación vacía. **Negativas:** cajero filtrando caja ajena, checadora en finanzas y rango inválido. **Tablas:** `pago`, `reembolso`, `venta`, `boleto`, `boleto_tramo`, `viaje`, recursos y catálogos. **Evidencia:** CSV, PDF, indicadores, caja por responsable y consulta sin resultados. Caja es resumen de movimientos, no arqueo físico.

## 20. Aceptación visual transversal — seis sprints

**Roles/módulos:** los tres roles, todos los módulos de los escenarios anteriores.

1. Revisar en escritorio 1366×768 y 1920×1080 al 100 %, después móvil o modo adaptable de 390 px.
2. Comparar Usuarios, Conductores y Vehículos con Plantillas, Viajes, Ventas, Detalle, Devoluciones y Reportes.
3. Revisar filtros, títulos, espaciado, botones, foco con teclado, tablas pobladas y vacías, leyenda/mapa e indicadores. Comprobar que los desplazamientos horizontales, si una tabla ancha los requiere, permanecen dentro de su contenedor.
4. En impresión comprobar ausencia de menú, botones y controles de filtros; comparar QR y precios impresos.

**Esperado:** misma identidad, textos legibles, encabezados dentro de sus tarjetas y sin información técnica expuesta como contenido ordinario. **Negativas:** periodo sin datos, nombres/folios largos, zoom de 125–200 %, navegación con Tab y pantalla estrecha. **Tablas:** solo lectura de los módulos consultados. **Evidencia:** captura por rol/resolución y PDF de reporte/boleto. Registrar cualquier incidencia restante sin declarar aprobación global automática.
