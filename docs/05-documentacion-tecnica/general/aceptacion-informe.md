# SFATSA — Integración final y preparación de aceptación

Informe del 03/12/2026. La preparación técnica está terminada; la aceptación funcional y visual definitiva corresponde al equipo de la empresa. No se realizó despliegue ni se modificó el hosting anterior.

## Integración y trabajo conservado

`feature/sprint-06` contiene `2e9704e`, `382a15d` y `c3038cc`. Se integró en `main` mediante avance rápido desde `0fd3b16`, sin reescribir historia. Ambas ramas se publicaron en GitHub. Se comprobó por ascendencia que `main` contiene las ramas conservadas de Sprints II–VI y la planificación del Sprint I; no se inventó ni se creó una rama `feature/sprint-01` que no existía.

La preparación de datos y guías se registra en **`3512e05`**, `chore(aceptacion): preparar datos DEMO aislados y guias de validacion y hosting`. Las correcciones de interfaz, su revisión en navegador y este informe se registran en un **commit visual independiente**, identificado en `git log` por `fix(ui): homologar interfaces de los seis sprints para aceptacion`. El estado final esperado es `main`/`origin/main` en ese commit, manteniendo `feature/sprint-06`/su remoto en `c3038cc`; las mejoras de aceptación son posteriores a la integración del sprint.

Se conservan sin incluir en los commits propios:

- Modificaciones de `.gitignore`, `public/assets/js/rutas.js`, `usuarios.js` y `vehiculos-placa.js`.
- Composer y herramientas académicas no versionadas en raíz, configuraciones Vitest/PHPUnit, `tests/Backend/`, `tests/Frontend/` y `sprintbacnklog3.docx`.

Por ello el árbol de trabajo conserva cambios ajenos: no debe describirse como limpio. Se utilizó staging por rutas explícitas. No hubo reset, limpieza de archivos ni eliminación de ramas.

La interrupción por límite de uso afectó únicamente al comando que iba a renderizar dos estados vacíos y ampliar la revisión visual. La revisión automática no pudo completarse; el comando no se ejecutó. Se conservaron la revisión previa aprobada y los avances. Al reanudar se completó la cobertura faltante, sin repetir las suites extensas de ventas/concurrencia de sprints anteriores.

## Respaldo y base original

Directorio privado, protegido mediante ACL del usuario local y SYSTEM:

`C:\Users\minid\AppData\Local\SFATSA\respaldos\aceptacion-20261202-235844`

| Archivo | Función |
|---|---|
| `sfatza-pre-sprint06.sql` | Respaldo nuevo del sistema completo, previo a los datos de aceptación; se conserva el nombre de la utilidad reutilizada |
| `respaldo06.json` | Identidad de la instancia, conteos, hashes de filas y estructura |
| `restauracion-aceptacion.json` | Confirmación de restauración aislada coincidente |
| `env-original.txt` | Copia privada de la configuración local anterior |
| `aceptacion.json` | Recibo de preparación, identificadores y secretos locales; no compartir |
| `accesos-locales.txt` | Acceso humano a las cuatro cuentas DEMO |
| `preparacion-comprobada.json` | Comprobación de esquema, permisos, original intacta y totales DEMO |
| `revision-visual/` | Capturas, resultados de navegador y PDF privados |

SHA-256 del SQL: `19d34964ad87682ae789e268aece93890bf7a55e4d6372723244af6becbd4923`.

La restauración se comprobó en MariaDB aislada mediante pipe privado, puerto TCP deshabilitado e identidad/datadir exclusivos. Coincidieron estructura y datos; no fue solo un cálculo de hash. La instancia aislada se apagó al finalizar y sus evidencias se conservaron. No se aplicó una migración nueva sobre `sfatza`: ya tenía 18 tablas y 34 FK. Sus hashes de filas y estructura siguieron coincidiendo tras preparar la aceptación; los 17 vehículos originales permanecen sin configuración física verificada y los cuatro viajes históricos se conservaron.

## Entorno de aceptación disponible

URL: **http://sfatsa.test/**, Apache con raíz pública del proyecto y `.env` local seleccionando **`sfatza_aceptacion`**. Es una instalación independiente del esquema actual, con datos exclusivamente ficticios; no es una copia de los datos originales. La base `sfatza` queda preservada aparte.

PHP 8.5.12 / MariaDB 12.0.2. La base de aceptación contiene 18 tablas y 34 FK. Se creó `sfatsa_aceptacion_app` con SELECT, INSERT, UPDATE y DELETE sobre esa base; no se ampliaron los permisos del usuario original ni se usa una cuenta administrativa en la web. Las operaciones DDL locales utilizaron la configuración administrativa privada autorizada de XAMPP. Ninguna contraseña se incluyó en Git, argumentos de comandos o este informe.

`APP_ENV=acceptance` muestra una advertencia de datos DEMO; es una señal de presentación, no una excepción de permisos o validaciones. `APP_URL=http://sfatsa.test` sigue siendo el origen de enlaces y QR. El código conserva configuración independiente para dominio, subdirectorio y conexión remota de un futuro hosting.

| Usuario | Rol | Uso |
|---|---|---|
| `demo_admin` | Administrador | Catálogos, autorizaciones, todas las operaciones y reportes |
| `demo_checadora` | Checadora | Preparación, salida/llegada y reporte operativo |
| `demo_cajero1` | Cajero | Ventas, operaciones propias y caja propia |
| `demo_cajero2` | Cajero | Segundo perfil para permisos y concurrencia |

Consultar las contraseñas en `accesos-locales.txt` dentro del directorio privado anterior. Para roles simultáneos usar perfiles de navegador separados. No adjuntar ese archivo ni `aceptacion.json` a incidencias.

## Datos demostrativos

| Tabla / componente | Preparado |
|---|---|
| `usuario` | Cuatro cuentas DEMO con contraseñas aleatorias independientes |
| `conductor` | Nueve conductores, uno inactivo; licencias alfanuméricas ficticias de 14 caracteres |
| `vehiculo` | Nueve vehículos ficticios: recursos asignados, disponibles, uno inactivo y uno en mantenimiento |
| `plantilla_distribucion` | Cuatro configuraciones de 4, 6, 8 y 12 lugares; dos y tres columnas comerciales, conductor excluido |
| `mantenimiento` | Un mantenimiento abierto DEMO |
| `ruta`, `parada`, `ruta_parada` | Directo de dos puntos y continuo de cuatro puntos; seis paradas ordenadas en total |
| `tarifa` | Once tarifas: vigentes 2026–2030, vencidas de 2025 y programadas de 2031 |
| `viaje` | Cinco: dos preparados, uno en curso, uno finalizado y uno cancelado |
| `venta`, `boleto`, `pago` | Nueve ventas, diez boletos y nueve pagos; efectivo, tarjeta y transferencia; venta múltiple y reutilización por segmentos |
| `boleto_tramo` | 24 registros de ocupación, incluidos segmentos cancelados conservados |
| `reembolso` | Una entrega efectiva; otra venta cancelada queda pendiente sin inventar un movimiento financiero |

Las plantillas operables se registran como personalizadas (`demostrativa=0`) porque la regla existente impide utilizar plantillas de catálogo demostrativo para verificar unidades. **Esto solo representa una configuración ficticia de recursos DEMO en la base independiente**, señalada en nombres, descripciones y banner. No certifica configuraciones de Toyota, Nissan, Mercedes-Benz, Volkswagen ni de ningún vehículo real. No se modificó esa validación para permitir pruebas.

Punto de partida del 03/12/2026: cobros $600.00, entregas de devolución $75.00, neto $525.00 y pendiente $75.00. Cajero uno: cobros/neto $400.00 y pendiente $75.00. Cajero dos: cobros $200.00, devolución $75.00, neto $125.00. La guía debe consultarse antes de realizar pruebas que cambien esos importes.

## Preparación reproducible e idempotente

Herramientas locales: `scripts/aceptacion-datos.php` y `scripts/aceptacion-verificar-respaldo.ps1`. Reutilizan respaldo/verificación del esquema actual y los servicios existentes para configuración, viajes, ventas, cancelaciones y entregas. No crean nuevas tablas de negocio.

Para comprobar el entorno ya preparado, desde la raíz del proyecto:

```powershell
$privado='C:\Users\minid\AppData\Local\SFATSA\respaldos\aceptacion-20261202-235844'
& C:\xampp\php\php.exe scripts/aceptacion-datos.php --verificar $privado
```

Se comprobó una segunda llamada a `--preparar` sobre el mismo recibo: no duplicó ni restableció los registros. El recibo conserva los pasos y claves de solicitud; una preparación completa es un no-op. **No es un comando para resetear las pruebas manuales.** Si existe una base con el nombre reservado pero sin recibo, se detiene para inspección y no la sobrescribe. Si cambió la base original respecto del respaldo, exige un respaldo nuevo.

En otra máquina local Windows/XAMPP autorizada: instalar primero el esquema vigente original; crear un subdirectorio nuevo bajo `%LOCALAPPDATA%\SFATSA\respaldos` con ACL exclusiva del usuario y SYSTEM; ejecutar `php scripts/sprint06-migrar.php --respaldar DIRECTORIO_PRIVADO` (solo respaldo), después `scripts/aceptacion-verificar-respaldo.ps1 -Respaldo DIRECTORIO_PRIVADO` y finalmente `php scripts/aceptacion-datos.php --preparar DIRECTORIO_PRIVADO`. Este último crea la base independiente, usuario web restringido y cambia exclusivamente `.env` local, cuya copia anterior conserva. No ejecutar el modo de ensayo/aplicación de migración 009 sobre una base que ya la contiene. Estas utilidades locales no se ejecutan en hosting.

Si se quisiera volver a la conexión original, hacerlo en mantenimiento local, guardando la configuración de aceptación y restaurando **solo** `env-original.txt` a `.env`; no restaurar el dump sobre la base original ni borrar la base DEMO. No se efectuó ese regreso: `sfatsa.test` se deja en aceptación.

## Problemas visuales corregidos

| Problema comprobado | Corrección |
|---|---|
| Títulos grandes y pegados al borde en consultas/reportes | Jerarquía y padding compartidos en tarjetas; tamaño de sección 20 px, adaptable a 18 px |
| Formularios de filtros estrechos o desalineados | Ancho completo en consultas comerciales/reportes; cuadrícula de cuatro, dos y una columnas según pantalla |
| Botones contiguos y separaciones irregulares | Grupos flex con separación y márgenes comunes; espacio al volver a listados |
| Filtros visibles como JSON | Etiquetas y valores del catálogo; fechas `dd/mm/aaaa`; ningún objeto técnico como resumen |
| Indicadores blancos ajenos a la identidad | Tokens SFATSA, borde vino, misma tipografía, tamaños y sombras coherentes |
| Tablas nuevas diferentes a las consolidadas | Reutilización de `usuarios-table`: encabezados oscuros, filas y bordes de la paleta existente |
| Celdas apiladas sin etiquetas en móvil | Mejora progresiva en `presentacion.js`: encabezado y valor juntos, sin modificar contenido ni enlaces |
| Cabeceras extensas en reporte operativo | Etiquetas abreviadas y duración en horas/minutos; detalles dentro de las celdas |
| Mensajes vacíos simples con tablas sin filas | Parcial compartido `estado-vacio.php`, sin encabezados de tablas vacías |
| «Página 1» sin páginas adicionales | Ocultar ambos componentes de paginación cuando hay una sola página o ninguna |
| Fechas SQL y explicaciones dispersas | Formato de presentación común; aclaraciones financieras agrupadas en un detalle desplegable |
| Definición JSON del mapa expuesta de entrada | Editor visual principal y definición técnica dentro de «Configuración avanzada» |
| Reportes sin navegación activa y módulos con icono genérico | Estado activo de reportes e iconos reutilizados de boletos/vehículos |
| Elementos administrativos en impresión | Reglas de impresión compartidas; controles, menú y banner local fuera del papel |

No se reconstruyó el sistema. No se modificaron controladores, servicios comerciales, repositorios, relaciones, importes, permisos ni validaciones para corregir la apariencia. Los valores ISO de controles de fecha y los identificadores enviados siguen intactos. `config/Aplicacion.php` solo incorpora la señal visual del entorno.

## Archivos de interfaz modificados

- `app/Views/comercial/detalle.php`, `listado.php`, `viaje.php`.
- `app/Views/partials/cabecera.php`, `comercial-paginacion.php`, `gestion-inicio.php`, `operacion-formatos.php`, `operacion-paginacion.php`, `reporte-filtros.php`; nuevo `estado-vacio.php`.
- `app/Views/plantillas/formulario.php`, `listado.php`.
- `app/Views/reportes/financiero.php`, `operativo.php` (Resumen de caja reutiliza el financiero).
- `app/Views/ventas/detalle.php`, `formulario.php`, `listado.php`.
- `public/assets/css/gestion-compartida.css`, `public/assets/js/presentacion.js`, `config/Aplicacion.php`.
- Evidencia reproducible: `tests/aceptacion-visual.js`, `tests/aceptacion-vistas-vacias.php`.

Los demás archivos propios son las dos utilidades de preparación y las guías/documentos enlazados al final. Los tres JavaScript ajenos pendientes no se editaron ni incluyeron en los commits propios.

## Comprobación representativa y sus límites

La revisión inicial guardó 90 entradas, incluidas pantallas de los seis sprints y los tres roles, en Chrome a **1366×768, 1920×1080 y 390×844**. No hubo errores JavaScript, imágenes rotas ni desbordamiento global. Se inspeccionaron visualmente capturas; el hallazgo posterior de tablas móviles sin etiquetas demuestra por qué el control automático de ancho no sustituye mirar la interfaz.

Después de la interrupción se completaron 28 entradas pendientes: estados vacíos, contenido y últimos ajustes. Tras corregir el apilamiento móvil se comprobó exclusivamente la superficie de tablas afectada: **38 entradas**, sin fallos ni excepciones JavaScript; las pantallas no afectadas conservaron su evidencia previa. Los estados vacíos de plantillas y viajes vendibles se renderizaron con el MVC real sin borrar datos ni cambiar la BD. Los periodos vacíos de operaciones/reportes se consultaron directamente en Apache.

Se comprobó una revisión de venta de $75.00 con efectivo $100.00 y cambio $25.00, **sin confirmar ni crear una venta**, preservando los controles de la interfaz. Se verificó CSV HTTP 200 y PDF de reporte/boletos 58/80 sin menú o botones. La cuenta y conexión web se validaron con el esquema real; originales y totales coincidieron. PHP modificado y JS propio pasaron sintaxis; `git diff --check` sin errores. La prueba focalizada de configuración portable mantuvo sus 22 comprobaciones aprobadas por el ajuste de señal de entorno.

Los resultados quedan en `revision-visual/revision.json`, `revision-pendientes.json` y `revision-tablas.json`, con capturas y PDF en el mismo directorio privado. No se repitieron las campañas extensas de carreras transaccionales ni las suites académicas. No se certificó impresora física, Linux/MySQL, teléfonos externos ni el hosting. Estos controles técnicos no declaran aceptado el sistema.

## Entregables, decisiones y pendientes de empresa

- [Guía manual ordenada: 20 escenarios, roles, datos, pasos, negativas, tablas y evidencias](aceptacion-manual.md).
- [Inventario de hosting: requisitos obligatorios/recomendados, instalación, respaldo/restauración y Windows/Linux](hosting-requisitos.md).
- Mantener un único código fuente configurable, raíz pública segura y secretos fuera del repositorio. No enviar datos DEMO a un servidor externo.
- Verificación física de los 17 vehículos y plantillas definitivas con la empresa; medios/referencias de pago y política de devolución operativa; formato e impresora térmica; dominio/HTTPS definitivo y persistencia de URLs QR.
- Aceptación manual integral por la empresa, proveedor/versiones concretas de hosting y ensayo sobre ese entorno siguen pendientes. Resumen de caja no es arqueo físico. No se incorporaron cuentas de pasajeros, pasarelas, venta en recorrido, abordaje, GPS ni aplicaciones móviles.

El sitio local queda preparado para iniciar esas comprobaciones, no declarado listo para producción.
