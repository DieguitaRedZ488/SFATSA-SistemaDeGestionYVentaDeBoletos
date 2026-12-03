# Sprint V — Venta presencial, cobro y emisión de boletos

Fecha de ejecución: 2 de diciembre de 2026, Ciudad de México. Estado comprobado: implementación local de HU-08, migración 008 aplicada, pruebas focalizadas aprobadas. El hosting no se consultó ni modificó.

## 1. Integración y ramas

`feature/sprint-04` se integró por fast-forward en `main`, de `a267dac` a `5c6ce2f`. Ambas ramas se publicaron en GitHub y se verificaron mediante `git ls-remote`: apuntan a `5c6ce2f26f2d31fba3b42a66b499045c2e90f4d7`. Se conserva la rama IV y sus cuatro commits (`897ccb2`, `cc5b2a8`, `45ce48d`, `5c6ce2f`).

`feature/sprint-05` nació de ese `main` actualizado. Commits iniciales:

- `ea5a264`: esquema financiero, respaldo y ensayo de migraciones.
- `6dc83db`: venta, cobro, emisión, reimpresión y QR.
- El commit que incorpora este informe agrega las pruebas y la documentación final; consultar `git log main..feature/sprint-05 --oneline` para su identificador.

Sprint V permanece en su rama local, sin integrar en `main` ni publicar esa rama. No se utilizó reset, limpieza, stash ni cambios de privilegios. Se conservaron los cambios ajenos de `.gitignore`, `public/assets/js/rutas.js`, `usuarios.js`, `vehiculos-placa.js`, Composer/npm de raíz, pruebas académicas y documentos sin seguimiento. No se incluyeron en estos commits.

## 2. Alcance y fuentes

HU-08 implementada según `docs/01-gestion-del-proyecto/product-backlog.docx`, `docs/02-documentacion-por-sprint/sprint-05/casos-de-uso/HU-08.mdj` y la autorización de integración e implementación: una operación con uno o varios boletos del mismo viaje/trayecto, tarifa automática, pago presencial, emisión persistida y consulta/reimpresión. Se reutilizan HU-07 y el ciclo de vida de viajes del Sprint IV. No se solicitan nombres de pasajeros ni comprador: las columnas originales son opcionales y los requisitos consultados no los hacen obligatorios.

No incluye cancelaciones comerciales, reembolsos, reportes financieros/cortes definitivos, venta por internet, reservas, cobro bancario en línea, venta en recorrido ni abordaje. El QR consulta autenticidad/validez sin consumir el boleto.

## 3. Flujo y accesos

Entrada local: `http://sfatsa.test/?ruta=ventas`, con sesión activa **CAJERO**. También disponible en el menú y la tarjeta de inicio del cajero. Administrador y checadora no reciben permisos comerciales implícitos.

1. Consultar viajes PREPARADOS, paginados de 20 en 20; se muestran ruta, servicio, vehículo y capacidad.
2. Abrir `/?ruta=ventas.nueva&viaje=ID`, elegir origen y destino ordenados y consultar el trayecto. DIRECTO admite exclusivamente sus extremos. Sin tarifa vigente única se muestra un aviso y se permite consultar otro trayecto; no aparece el formulario de cobro.
3. Seleccionar uno o varios asientos numerados de la distribución histórica. Conductor, puerta y pasillo no son lugares comerciales. Colores, texto, casillas y foco identifican disponibilidad/selección. Seleccionar no reserva.
4. El servidor obtiene la tarifa. La interfaz muestra seleccionados, precio unitario, total y cambio orientativo. El cálculo definitivo es del servidor.
5. Registrar EFECTIVO (recibido y cambio), TARJETA o TRANSFERENCIA (referencia opcional). Los dos últimos son registros manuales del cajero; recibido y cambio se fijan a total y cero. No capturar datos completos de tarjeta/cuenta.
6. POST `ventas.revisar`: validar CSRF/campos, consultar disponibilidad/tarifa y guardar un resumen confiable en sesión. Vence a los 15 minutos; se retienen hasta ocho resúmenes. No se aceptan precios del navegador.
7. POST `ventas.confirmar`: confirmar expresamente cobro/emisión, revalidar rol, viaje, precio, vigencia, asientos y método bajo bloqueos; registrar todo o revertir todo. Un cambio de precio obliga a revisar una nueva operación.
8. Redirigir mediante 303 a `ventas.detalle&folio=V-…`. Los boletos se leen de la base; imprimir con el navegador, en 58 u 80 mm.
9. Consultar por folio de venta o boleto y reimprimir. La lista de las últimas 20 ventas propias permite recuperar la operación si se pierde la respuesta antes de conocer el folio. Consultas y reimpresiones no crean ventas, pagos ni tramos. No son reportes financieros del Sprint VI.

Las rutas son parámetros de `public/index.php`: funcionan en dominios y subdirectorios sin reglas de rewrite. Los enlaces/recursos se resuelven con `APP_URL`. No se acepta un destino de redirección aportado por el usuario.

## 4. Base de datos y conservación

Estado final: **18 tablas y 32 restricciones FK**, frente a 17/29 del Sprint IV. Se mantienen las 17 tablas existentes y se agrega únicamente `pago`.

| Estructura | Cambios de 008 |
| --- | --- |
| `venta` | `solicitud_clave`, `solicitud_huella`, `cajero_historico`; UNIQUE `(id_cajero,solicitud_clave)` e índice `(id_cajero,fecha_venta)` |
| `boleto` | `identificador_publico` aleatorio y único; `datos_emision` con CHECK JSON válido; se conservan `importe_historico`, órdenes y relaciones existentes |
| `pago` | PK `id_pago`; FK restrictivas hacia `venta`, `metodo_pago`, `usuario`; un pago por venta mediante UNIQUE `folio_venta`; fecha efectiva e índice fecha/método; `importe`, `recibido`, `cambio` DECIMAL(12,2), referencia opcional |

`chk_pago_importes` exige importe positivo, recibido suficiente y cambio exactamente igual a la diferencia. Venta y boleto conservan sus folios VARCHAR(40) como PK. Se generan `V-`/`B-` con 128 bits aleatorios; el identificador público tiene 256 bits y comparación ASCII binaria. Las restricciones únicas complementan la generación segura.

`venta.id_metodo_pago` permanece por compatibilidad; el servicio registra el mismo método en `pago`. `pago` representa el cobro efectivo y prepara los cálculos posteriores por fecha de cobro. No se modificó la tabla `reembolso` ni se inventaron movimientos históricos. La política actual permite un pago por venta, sin pagos divididos.

`datos_emision` conserva ruta, servicio, origen, destino, unidad, placa y nombre del cajero al emitir. Folio, precio, asiento, viaje, venta y fecha permanecen en sus columnas originales. La reimpresión usa esas copias; no consulta la tarifa actual para reconstruir precios o trayectos.

Registros locales después de migrar: 17 vehículos, 13 conductores, 14 rutas, 34 paradas, 47 relaciones `ruta_parada`, 27 tarifas y cuatro viajes FINALIZADOS. `venta`, `pago`, `boleto`, `boleto_tramo`, `reembolso` y `plantilla_distribucion` permanecen vacías. Ninguna unidad recibió un mapa inventado: las 17 siguen pendientes de verificación física. La herramienta verificó hashes de **todas las columnas originales de todas las tablas originales**, no únicamente sus cantidades.

## 5. Respaldo y migración verificados

Respaldo exacto, fuera de la raíz web y con ACL privada del usuario/SYSTEM:

```text
C:\Users\minid\AppData\Local\SFATSA\respaldos\sprint05-20261202-213503-465131b480804cca83a68d8fca562b97\sfatza-pre-sprint05.sql
```

SHA-256:

```text
fe3ae45f485e90acb670a905371151f231900c7170240e2fb8e857823476ebef
```

Migración aplicada: `database/migrations/20261202_008_sprint05.up.sql`, SHA-256:

```text
24167be52576ff1feead2059348d280f497cc2ce82ea36bc1ba8cb22c4a3f1b2
```

El directorio privado conserva `respaldo05.json`, `ensayo05.json`, `pruebas05.json` y `aplicada05.json`. Se restauró el dump de esquema/datos/rutinas/eventos/triggers en MariaDB privada con named pipe único, `skip_networking=1`, puerto 0 y datadir temporal comprobado. Se compararon esquema y datos restaurados, se aplicó 008, se verificó la conservación de columnas originales y se ejecutaron las pruebas con datos ficticios exclusivamente allí. La instancia se apagó verificando antes su identidad. No se borraron respaldos ni evidencia.

La aplicación local ocurrió a `2026-12-03T03:50:51Z` (2 de diciembre, 21:50:51 CDMX), después del ensayo. Se utilizó la configuración administrativa privada existente de XAMPP, cargada solo en memoria. No se imprimieron credenciales ni se cambiaron sus archivos o los grants de la cuenta web. La comprobación posterior confirmó que esta última sigue sin CREATE/ALTER/DROP/GRANT OPTION.

Comandos de referencia del procedimiento **ya ejecutado; no repetir aplicación**:

```powershell
# La variable debe apuntar al directorio privado anterior.
php scripts/sprint05-migrar.php --respaldar $directorioPrivado
powershell -NoProfile -File scripts/sprint05-verificar.ps1 -Respaldo $directorioPrivado
php scripts/sprint05-migrar.php --aplicar-local $directorioPrivado
php tests/sprint05-local-lectura.php $directorioPrivado
```

El respaldo requiere un directorio nuevo, privado, bajo LOCALAPPDATA/SFATSA/respaldos. El ejecutor local se limita a la instancia autorizada de Windows/XAMPP; no es un desplegador remoto. Adapta la collation de `pago` a la del folio referenciado, exige la misma identidad/contenido respaldados y recibos recientes del ensayo/pruebas. Bloquea nuevas peticiones mediante el marcador de mantenimiento existente, drena operaciones y aplica DDL. Una aplicación parcial conserva mantenimiento y requiere inspección: DDL no se revierte con ROLLBACK. No ejecutar el dump ni el instalador sobre la base con datos.

`database/install.sql` incluye 001–008 para una instalación **vacía**. El instalador portátil existente se verificó en una base aislada con prefijo; no se creó ninguna base de hosting. Las migraciones 006/007 y sus SQL originales permanecen intactos.

## 6. Transacciones, concurrencia y seguridad

- `Dinero` valida cadenas decimales, convierte a centavos enteros y formatea DECIMAL; requiere PHP de 64 bits. No se utilizan floats para persistencia/cambio. Se rechazan negativos, notación exponencial, más de dos decimales, insuficiencia y desbordamientos.
- Confirmación: transacción InnoDB, bloqueo de la fila del cajero activo y validación del rol; clave idempotente; tarifa vigente bloqueada; fila del viaje PREPARADO bloqueada; boletos actuales/segmentos; método habilitado; inserción de venta, pago, boletos y segmentos; COMMIT. Cualquier excepción revierte todo.
- La venta no toma el cerrojo global de administración ni bloquea la fila compartida del rol CAJERO. El orden tarifa → viaje/boletos es compatible con la protección de tarifas utilizadas. La salida comparte el bloqueo de `viaje`: si sale primero, la venta se rechaza; si vende primero, la salida espera su commit. Se vuelve a comprobar vigencia después de esperar.
- `DisponibilidadService::paraConfirmacion` y `PdoDisponibilidadRepository::ocupar` se reutilizan. Para segmentos `[origen,destino)`, dos trayectos contiguos pueden compartir asiento. La UNIQUE `uq_ocupacion_tramo` impide superposiciones aun ante conexiones concurrentes. Los boletos cancelados se excluyen de consulta; su liberación financiera definitiva corresponde al VI.
- La clave de solicitud y la huella del contenido se persisten en `venta`. Reenviar la misma confirmación devuelve la venta original, incluso tras la salida. La misma clave con otro contenido se rechaza. PRG y bloqueo del botón son protecciones adicionales; la garantía está en la base/servicio.
- MVC con consultas parametrizadas, allowlists de rutas/vistas/campos, CSRF en ambos POST, escape de salida y autorización de consultas/reimpresión al cajero propietario. La confirmación revalida la cuenta bajo bloqueo, coordinándose con su revocación administrativa.
- Se mantienen cookies HttpOnly/SameSite, Secure bajo HTTPS, CSP sin scripts/estilos inline, no-store y logs seguros sin SQL, credenciales ni datos del formulario. Los errores permiten volver a consultar ventas antes de repetir.

## 7. QR e impresión

Dependencia local `chillerlan/php-qrcode` **6.0.1**, con `chillerlan/php-settings-container` **3.3.0**, versiones fijadas en `dependencies/qr/composer.lock`. Esta ubicación separa la dependencia de producción del Composer académico ajeno en raíz. El autoload se carga expresamente desde el servicio QR. `composer audit --working-dir=dependencies/qr --locked --no-dev` no reportó vulnerabilidades en esta ejecución. Referencia primaria: [documentación oficial de instalación](https://github.com/chillerlan/php-qrcode/blob/main/docs/Usage/Installation.md).

El QR SVG se genera sin servicios externos ni GD en producción, corrección M, blanco/negro y zona libre de cuatro módulos. Contiene exclusivamente `APP_URL` + `/?ruta=boletos.verificar&codigo=IDENTIFICADOR_PUBLICO`. APP_URL absoluto es obligatorio para revisar/emitar: no se deduce de Host ni se fija sfatsa.test en código. Impresión/reimpresión usa el dominio actualmente configurado y el mismo identificador persistido.

`boletos.verificar` es GET público y de solo lectura: consulta boleto/venta/viaje y muestra folio, viaje, ruta, servicio, origen/destino, asiento y validez. Un código inválido o desconocido responde 404; un boleto o venta cancelados, o viaje cancelado, se muestran no válidos. No publica cajero, precio, referencia de pago ni datos personales. No marca abordaje ni prevención de reuso físico: quedan fuera de alcance.

`boletos.qr` entrega la imagen individual, también sin efectos de negocio. La vista térmica toma datos persistidos. CSS elimina navegación/botones al imprimir; formato de 58 mm con contenido de 50 mm y QR de 32 mm, y 80 mm con contenido de 72 mm y QR de 34 mm. El usuario debe seleccionar el papel correcto, escala 100 % y desactivar encabezados/pies del navegador. Se generaron PDF de ambos tamaños y se decodificó el QR capturado del diseño de 58 mm. No se probó hardware térmico real.

## 8. Pruebas y resultados

| Comprobación ejecutada | Resultado real |
| --- | --- |
| `tests/sprint05-mariadb.php` | 68 comprobaciones aprobadas; dos carreras reales multiproceso; exclusivamente MariaDB aislada |
| `tests/sprint05-navegador.js` | 37 comprobaciones; seis vistas a 1440/390 px; CSP, selección, cambio, doble envío, impresión 58/80 y funcionamiento básico sin JS |
| `tests/sprint05-qr.php` | URL configurada decodificada del QR capturado a 32 mm |
| `tests/sprint05-local-lectura.php` | 17 comprobaciones locales, transacción READ ONLY; datos/permisos conservados |
| `tests/login-mvc.php` | 75 aprobadas |
| `tests/usuarios.php` | 630 aprobadas |
| `tests/vehiculos.php` | 1048 aprobadas |
| `tests/hu04-ajustes.php` | 56 aprobadas |
| `tests/administrador-inicial.php` | 170 aprobadas |
| `tests/pdo-infrastructure.php` | 36 aprobadas |
| `tests/sprint04-configuracion.php` | 22 aprobadas |
| Sintaxis | 206 archivos PHP sin errores; JavaScript y PowerShell válidos; diff sin errores de espacios |
| HTTP Apache local | ventas anónimas 303; verificación inexistente 404; CSS 200; .env público 404 |

Persistencia cubre uno/múltiples boletos, vacíos, precio inyectado, inexistentes/repetidos/ocupados, trayectos invertidos, reutilización contigua, tres pagos, cambio, tarifa ausente/vencida/cambiada, estados cerrados, idempotencia incluso tras salida, folios/identificadores únicos, minimización/cancelación QR, reimpresión, sesión/rol/CSRF, HTTP revisión/confirmación/PRG y conservación histórica. Un trigger de fallo **solo en la base aislada** rechaza el segundo boleto y demuestra rollback de venta, pago, primer boleto y ocupaciones. Se retira al terminar esa prueba. No se agregaron triggers locales.

Evidencia de la última ejecución de persistencia/UI y PDF:

```text
C:\Users\minid\AppData\Local\Temp\sfatsa-demo-restore-b98c191ec20345ac8c392bde6c31df0a\ui05
```

Para repetir el ensayo usar el respaldo privado, nunca .env de producción. El harness se niega a conectarse si no coinciden pipe, datadir, identidad y aislamiento. Las pruebas preexistentes de Sprints I–III usan dobles; no cambian la base real. `tests/sprint04-mariadb.php` recibió únicamente una guarda para reutilizar sus ayudas sin ejecutar su suite. Las pruebas académicas Backend/Frontend permanecen sin cambios.

## 9. Archivos y componentes

Nuevos: `app/Controllers/VentaController.php`; `app/Repositories/PdoVentaRepository.php`; `app/Services/VentaService.php`, `Dinero.php`, `BoletoQrService.php`; vistas `app/Views/ventas/{listado,formulario,revision,detalle,verificar}.php`; `public/assets/js/ventas.js`, `public/assets/css/ventas.css`; `dependencies/qr/composer.json` y lock; migración 008; `scripts/sprint05-migrar.php`, `scripts/sprint05-verificar.ps1`; cuatro pruebas sprint05; este informe.

Ampliados: `app/bootstrap-web.php`, `app/Http/Vista.php`, `routes/web.php`, `public/index.php`; vistas `inicio.php`, `mensaje.php`, parciales `cabecera.php`, `gestion-inicio.php`; `database/install.sql`, README de migraciones/documentación; guarda de ayudas en `tests/sprint04-mariadb.php`. No se reconstruyeron módulos previos ni se editaron los JavaScript ajenos pendientes.

Reutilizados: `DisponibilidadService`, `PdoDisponibilidadRepository`, `PdoViajeRepository`, `ViajeService`, `DistribucionAsientos`, `CsrfService`, sesión/autenticación, `RelojOperacion`, `RegistroSeguro`, conexión PDO y `Aplicacion`. No se añadieron capas genéricas ni una pasarela.

## 10. Pendientes, decisiones y Sprint VI

No hay fallos conocidos pendientes en los casos automatizados descritos. La venta real queda condicionada a verificar físicamente plantillas y vehículos y preparar viajes; actualmente no hay viajes vendibles locales. Las unidades/plantillas ficticias se crearon exclusivamente en la base aislada, con nombres explícitos de demostración y configuración de prueba verificada para ejercitar las mismas reglas que una unidad real.

Decisiones operativas adoptadas para este alcance: solo CAJERO vende/consulta sus operaciones; sin nombres de pasajeros; un pago completo por venta; referencias opcionales; importes MXN; reloj CDMX; sin reservas; revisión de 15 minutos; QR público mínimo y sin abordaje. La empresa debe confirmar en su aceptación final requisitos fiscales/leyendas, impresora/papel, política de referencias y quién recibirá consulta administrativa comercial. No se inventaron RFC, domicilio, cargos adicionales ni reglas de devolución.

VI deberá implementar autorización administrativa sin sustituir la sesión del cajero, cancelación completa, motivos/fechas/autorizador y reembolsos; bloquear viaje/venta/boletos en orden documentado, invalidar y liberar tramos en la misma transacción y prevenir dobles devoluciones. Mantener `pago`, boletos y precio histórico; no borrar movimientos. Calcular cobros por `pago.fecha_pago` y reembolsos por `reembolso.fecha_reembolso`, con DECIMAL/centavos. Cancelaciones parciales o pagos divididos exigirían una decisión adicional y ampliar el modelo actual; no están implementados. `ViajeService::cancelar` sigue rechazando viajes con boletos para evitar una cancelación operativa sin solución financiera.

## 11. Requisitos y riesgos del futuro hosting

- PHP >=8.2 de 64 bits con PDO MySQL, mbstring, JSON, sesiones, DateTime y random_bytes; GD solo para la prueba de decodificación, no para emitir SVG. Dependencias instalables con `composer install --working-dir=dependencies/qr --no-dev --prefer-dist --no-interaction` o preparadas en el mismo árbol antes de subir por el mecanismo elegido.
- MySQL >=8.0.16 o MariaDB >=10.6, InnoDB, CHECK efectivos, utf8mb4. La ejecución real se comprobó en MariaDB 12.0.2/PHP 8.5.12 de Windows; no se dispone en esta intervención de una instancia MySQL ni Linux. Sus comprobaciones finales de entorno permanecen pendientes y no se presentan como realizadas.
- Publicar únicamente `public/` como raíz web, con app/config/dependencies/database/logs/.env/respaldos fuera del alcance HTTP. En hosting compartido sin DocumentRoot configurable, adaptar la disposición privada antes de publicar; no servir la raíz del repositorio.
- `.env` independiente con DB_HOST/PORT/DATABASE/USERNAME/PASSWORD, APP_URL absoluto del dominio/subdirectorio y HTTPS; DB_SSL_CA para conexión remota verificada cuando corresponda. No versionar secretos. No deducir URLs QR de encabezados no confiables. El dominio local no es una URL pública utilizable desde teléfonos externos.
- Mantener sesiones y logs en directorios privados escribibles. Asegurar hora CDMX/NTP, HTTPS válido, política de respaldo/restauración y cuenta de migración separada de la web. Evitar despliegue de código antes del esquema/dependencias; usar mantenimiento controlado.
- Los SQL aditivos son portables; el orquestador de respaldo/ensayo administrativo actual es deliberadamente local de Windows. Para el hosting se preparará su procedimiento equivalente, verificando collation, esquema previo y respaldo en una copia aislada, con autorización de despliegue. No trasladar credenciales XAMPP ni ejecutar este aplicador contra bases remotas.
- Prueba manual integral, hardware térmico, acceso móvil al dominio definitivo y aceptación empresarial se realizarán al terminar los seis sprints según lo indicado por el usuario. No se realizó despliegue.
