# Datos de demostración del Sprint III

El cargador es una herramienta CLI independiente de la aplicación web. Agrega un lote ficticio identificado por `S03-DEMO`, sin actualizar ni borrar registros existentes. No crea usuarios, modifica contraseñas, cambia roles ni registra viajes, ventas o boletos. No ejecuta migraciones.

## Contenido del lote

| Entidad | Cantidad | Identificación |
|---|---:|---|
| Conductores | 10 | Licencias `S03DEMO0000001` a `S03DEMO0000010`, nombres ficticios en mayúsculas |
| Vehículos | 10 | Económicos `S03-DEMO-01` a `S03-DEMO-10`, placas `S03-01-AA` a `S03-10-AA`, capacidades 18/20 |
| Paradas | 21 | Localidades de Oaxaca con sufijo `(DEMO S03)` y referencia explícita de datos ficticios |
| Rutas | 8 | Códigos `S03-DEMO-01` a `S03-DEMO-08`: cuatro directas y cuatro con paradas continuas |
| Asociaciones | 26 | Orden consecutivo desde uno; máximo tres paradas intermedias |
| Tarifas | 24 | Un recorrido completo por ruta y tres periodos disjuntos: vencido, vigente y programado |

Las rutas directas conectan Oaxaca–Mitla, Oaxaca–Ixtlán, Huajuapan–Nochixtlán y Puerto Escondido–Huatulco. Las continuas siguen Oaxaca–Tule–Tlacolula–Mitla, Oaxaca–Zaachila–Zimatlán–Ocotlán–Ejutla, Nochixtlán–Yanhuitlán–Teposcolula–Tlaxiaco y Pochutla–Puerto Ángel–Zipolite–San Agustinillo–Mazunte. Son referencias académicas, no una oferta de transporte ni ubicaciones reales de embarque.

Las fechas se calculan con `America/Mexico_City`. En la primera ejecución, el periodo vencido abarca desde 60 días antes hasta ayer; el vigente, desde hoy hasta 29 días después; el programado, desde el día 30 hasta el 89. Se conservan los límites inclusivos `00:00:00` y `23:59:59`. Al repetir el lote se conserva su fecha base original: no se agregan ventanas nuevas por haber cambiado el día. Por ello su clasificación cambia normalmente con el tiempo.

La importación histórica ocurre únicamente en este mecanismo explícito de demostración. No cambia las validaciones normales de `TarifaService` ni permite tarifas retroactivas desde la interfaz.

## Inspección sin escrituras

Desde la raíz del proyecto:

```powershell
& C:\xampp\php\php.exe scripts/datos-demostracion-sprint03.php --plan
# Equivalente:
& ./scripts/datos-demostracion-sprint03.ps1
```

El plan usa exclusivamente `SELECT`: muestra identidad de la conexión, recuentos, recorridos y anomalías estructurales, y cantidades que agregaría o reutilizaría. No consulta contraseñas, hashes ni tokens. El nombre de una ruta no permite deducir automáticamente su geografía: revisar manualmente nombres que no coincidan con sus extremos.

La herramienta operativa exige la base `sfatza` en `127.0.0.1:3306`, MariaDB 12.0, quince tablas InnoDB, campos de las migraciones 004/005 y restricciones FK/CHECK habilitadas. Utiliza la configuración existente y no amplía permisos. El administrador debe existir y estar activo.

## Respaldo, restauración y carga controlada

Cerrar operaciones simultáneas de demostración durante la ejecución. Ejecutar primero solo el ensayo completo si se desea revisar el mecanismo:

```powershell
& ./scripts/datos-demostracion-sprint03.ps1 -Aplicar -SoloEnsayo -RespaldoSoloTablas -Actor 1
```

Este comando realiza consultas y respaldo de la base local, restaura en un servidor aislado, ensaya allí la carga dos veces y deja la base operativa sin escrituras. Para incorporar el lote autorizado:

```powershell
& ./scripts/datos-demostracion-sprint03.ps1 -Aplicar -RespaldoSoloTablas -Actor 1
```

El coordinador ejecuta esta secuencia:

1. Crea `%LOCALAPPDATA%\SFATSA\respaldos\sprint03-<fecha>-<GUID>` fuera del repositorio y del directorio público. Retira la herencia de su ACL y permite únicamente el usuario Windows actual y SYSTEM.
2. Genera `sfatza-pre-demo.sql` con `mariadb-dump`. Con la opción explícita `-RespaldoSoloTablas`, respalda el esquema y todos los datos de las quince tablas: omite rutinas, eventos y triggers. Conserva `respaldo.json` con alcance, identidad, recuentos y huella de integridad. El respaldo contiene datos privados y nunca debe publicarse, imprimirse ni incorporarse a Git.
3. Las credenciales se entregan mediante un archivo de opciones efímero que hereda la ACL privada y se elimina al finalizar el respaldo, también ante fallos. No se pasan contraseñas por argumentos, historial o salida.
4. Mantiene el cerrojo administrativo compartido durante el respaldo para coordinarse con las operaciones normales. La cuenta de aplicación actual tiene SELECT/INSERT/UPDATE/DELETE y carece de los permisos necesarios para respaldar objetos programados. `-RespaldoSoloTablas` es una decisión explícita de alcance para proteger todas las tablas afectadas por esta carga; no representa un respaldo integral de objetos de servidor. Sin esa opción se solicitan también rutinas, eventos y triggers; si faltan permisos se detiene y no reduce el alcance automáticamente. No concede permisos ni cambia de cuenta.
5. Crea otra instancia MariaDB en un directorio temporal privado con GUID, pipe propio y TCP deshabilitado. Comprueba pipe, puerto cero y directorio antes de importar. La base `sfatza` restaurada pertenece exclusivamente a esta instancia; no es la conexión TCP operativa.
6. Restaura el respaldo y compara estructura y recuentos de las quince tablas. Después ensaya la carga dos veces allí: la segunda debe insertar cero registros. El recibo conserva el alcance exacto del respaldo; la prueba de tablas no afirma haber restaurado objetos omitidos.
7. Exige un recibo de restauración reciente, el mismo respaldo y el mismo estado operativo. Repite la comprobación dentro de la transacción y bajo el cerrojo `ADMINISTRADOR`. Agrega el lote con sentencias preparadas y confirma todo junto; cualquier conflicto revierte la carga.
8. Apaga solo la instancia temporal cuya identidad coincide y elimina únicamente su directorio GUID verificado. Conserva el respaldo privado y muestra su ubicación.

Las rutinas de restauración propias de un dump se ejecutan únicamente en la instancia aislada. El cargador no deshabilita FK, CHECK ni restricciones de unicidad para insertar datos de demostración.

El modo de tablas no permite asegurar la existencia o ausencia de objetos programados que la cuenta actual no puede inspeccionar. Su recuperación requeriría un respaldo separado con la cuenta autorizada correspondiente. Esta intervención no crea ni modifica esos objetos; no se solicitan privilegios adicionales ni se utiliza root en la instancia operativa.

## Idempotencia y conflictos

Las claves de licencia, placa, económico, nombre normalizado de parada y código de ruta identifican el lote. Una coincidencia exacta se reutiliza; una coincidencia con contenido diferente detiene la operación. No se sobrescribe la edición posterior de un usuario ni se reactiva un registro deshabilitado.

Se verifican las asociaciones exactas de cada ruta, servicio, orden y límites de recorrido. Las tarifas comprueban solapamientos inclusivos, incluso contra filas inactivas. No se consideran duplicadas por el nombre completo de una persona. Las nuevas paradas no reutilizan asociaciones residuales de demostraciones anteriores.

El cerrojo sigue el protocolo existente de la aplicación. Herramientas SQL externas que escriban sin utilizarlo requieren coordinación del operador. El recibo y los scripts son herramientas del operador local autorizado, no una frontera de autenticación contra una persona con acceso al sistema de archivos y a la cuenta de base de datos.

No existe una eliminación automática del lote: los registros pueden adquirir referencias históricas. Cualquier retirada posterior requiere una revisión explícita de dependencias.

## Pruebas aisladas

```powershell
& ./tests/datos-demostracion-sprint03.ps1
```

La suite crea una instancia nueva sin TCP, verifica su identidad antes de escribir y comprueba plan sin escrituras, rechazo de actor inexistente, rollback completo ante colisiones, conservación de registros ajenos, caracteres Unicode, capacidades, secuencias, tarifas sin solapamiento, clasificación e idempotencia. No carga `.env` ni se conecta a la base operativa.
