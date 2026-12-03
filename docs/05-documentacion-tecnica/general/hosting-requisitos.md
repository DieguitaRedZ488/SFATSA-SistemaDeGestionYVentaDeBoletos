# SFATSA — Inventario para el futuro hosting

Preparación del 03/12/2026. No se consultó ni modificó el hosting anterior. Este documento describe requisitos y un procedimiento futuro; no acredita una instalación en Linux/MySQL ni autoriza desplegar.

## Plataforma

| Elemento | Obligatorio | Recomendado / comprobación pendiente |
|---|---|---|
| PHP | ≥8.2, 64 bits, sesiones y `random_bytes` disponibles | PHP 8.5 con su último parche; comprobar dependencias y aplicaciones del proveedor. El mínimo técnico no es una recomendación de soporte: PHP 8.2 termina soporte de seguridad el 31/12/2026. Verificar nuevamente al contratar, según [calendario oficial PHP](https://www.php.net/supported-versions.php) |
| Extensiones | `PDO`, `pdo_mysql`, `mbstring`; JSON, hash, filter, date, session, iconv y funciones estándar disponibles | OPcache; OpenSSL y CA actualizadas para TLS remoto/Composer. GD se usa en comprobaciones de lectura de QR, no para generar SVG en producción |
| Base | MariaDB ≥10.6 o MySQL ≥8.0.16; InnoDB, utf8mb4, transacciones, FK, CHECK efectivos, columnas generadas, JSON_VALID/JSON_EXTRACT y funciones de ventana | Una versión aún mantenida por el proveedor, preferentemente MariaDB LTS o MySQL 8.4 LTS. Los límites son de sintaxis, no garantía de soporte del fabricante. Validar instalación y concurrencia con la versión elegida |
| Web | Apache 2.4 o servidor equivalente configurado para PHP; HTTPS, sesiones persistentes entre peticiones | PHP-FPM, compresión y caché de assets sin cachear páginas autenticadas |
| Composer | Dependencias fijadas de `dependencies/qr/composer.lock`, autoload presente | Ejecutar Composer en build/SSH; si el hosting no lo ofrece, subir el directorio completo ya generado y validar plataforma en servidor |
| Almacenamiento | Espacio para código, dependencias, BD, logs privados, sesiones y al menos una restauración de ensayo | Medir con datos reales y reservar margen; rotar logs y respaldos, definir retención y cuota. No inventar capacidad necesaria a partir de una base DEMO pequeña |

Entorno comprobado localmente: Windows/XAMPP, PHP 8.5.12 y MariaDB 12.0.2. No se presenta esto como prueba de MySQL/Linux.

## Código público y archivos privados

- DocumentRoot debe ser **`public/`**. `app/`, `config/`, `database/`, `scripts/`, `tests/`, `.git`, `.env`, dependencias y respaldos quedan fuera del directorio servido.
- No existe obligación de introducir rewrite para las rutas actuales: funcionan mediante `index.php` y `?ruta=...`. Si se requiere `.htaccess`, el proveedor debe permitir las directivas necesarias con `AllowOverride`; desactivar listados y denegar archivos privados. No confiar solo en bloquear una extensión de respaldo.
- En alojamiento compartido, comprobar que se puede seleccionar `public/` como raíz. Si solo ofrece `public_html`, preparar un empaquetado con sus archivos públicos allí y el resto fuera, ajustando de manera probada la entrada. No copiar el proyecto completo bajo una raíz pública y darlo por protegido.
- Cuenta web de BD con SELECT, INSERT, UPDATE y DELETE exclusivamente sobre su esquema. Cuenta de instalación/migración separada, sin exponerla a PHP web. No otorgar ALL ni GRANT OPTION al usuario de aplicación.
- PHP debe leer código y configuración; escribir únicamente sesiones y logs privados (`logs/`). En Linux, como punto de partida, directorios 750/755 y archivos 640/644 según propietario/grupo; `.env` 600/640. Ajustar al modelo del proveedor, nunca `777`. En Windows usar ACL equivalentes. El proceso web no necesita modificar código ni dumps.
- Logs, respaldos y exportaciones con datos de empresa tienen permisos restringidos y quedan fuera de la web. Los CSV/PDF se entregan al usuario autorizado; no publicar una carpeta de exportaciones.

## Variables y dominio

Configurar un `.env` propio, UTF-8 sin BOM, fuera de Git:

| Variable | Valor esperado |
|---|---|
| `APP_URL` | URL canónica absoluta, por ejemplo `https://dominio-de-la-empresa/sistema`; sin query, fragmento ni credenciales |
| `APP_ENV` | `production` en el entorno real; `acceptance` solo muestra la identificación DEMO local, no concede privilegios ni cambia reglas |
| `DB_HOST`, `DB_PORT` | Servidor local/remoto y puerto real del proveedor |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Esquema (incluido prefijo de hosting), usuario de aplicación y secreto único; nunca root |
| `DB_CHARSET` | `utf8mb4` |
| `DB_SSL_CA` | Ruta absoluta a CA del servidor de BD para TLS verificado cuando corresponda; no desactivar verificación para resolver errores |

El lector `config/Environment.php` admite variables de proceso con prioridad sobre `.env`. Revisar PHP-FPM/Apache/panel para evitar valores heredados que seleccionen otra base.

El certificado debe corresponder al dominio y renovarse; configurar redirección HTTP→HTTPS en servidor. `Aplicacion::https()` determina la cookie Secure a partir de `APP_URL`: verificar sesión real con HTTPS y subdirectorio. No depender de encabezados Host/forwarded no confiables para construir enlaces.

QR: `chillerlan/php-qrcode` 6.0.1 y `chillerlan/php-settings-container` 3.3.0, fijados en lock; [fuente de la versión utilizada](https://github.com/chillerlan/php-qrcode/tree/6.0.1). Generación SVG local, sin servicio externo ni pasarela. La URL procede de `APP_URL` y el identificador del boleto consulta su estado en servidor. Mantener accesible el dominio impreso a largo plazo. `sfatsa.test` no es dominio público para teléfonos externos.

## Instalación limpia futura

1. Resolver aceptación y elegir hosting. Crear una base **vacía**, usuario instalador privado y usuario web restringido. No importar datos DEMO en producción.
2. Preparar el mismo código fuente con dependencias: `composer install --working-dir=dependencies/qr --no-dev --prefer-dist --no-interaction`. Ejecutar `composer check-platform-reqs --working-dir=dependencies/qr --no-dev` en el destino. El Composer de raíz contiene trabajo académico ajeno y no es el manifiesto de producción QR.
3. Definir DocumentRoot, HTTPS y `.env` de producción. Guardar la conexión de instalación fuera de la web y de Git.
4. Ejecutar `php scripts/instalar.php --aplicar --base=NOMBRE_REAL --conexion-privada=RUTA_PRIVADA`. `InstaladorEsquema` elimina la selección fija del SQL y respeta la base explícita, incluidos prefijos. Se niega a instalar si ya contiene tablas. La instalación ya incluye migraciones 001–009: no ejecutarlas otra vez.
5. Comprobar 18 tablas, 34 FK y restricciones; configurar el usuario web DML. Crear el primer administrador mediante `php scripts/crear-administrador-inicial.php` en terminal interactiva, siguiendo sus preguntas privadas.
6. Verificar acceso/roles, assets, QR con URL real, CSV, preparación→venta→salida→llegada y cancelación/devolución en un entorno de preproducción. Acordar datos reales verificados antes de cargar flota y tarifas.
7. Retirar acceso a herramientas de instalación, validar que `/.env`, `/database/`, `/scripts/` y `/.git/` no son públicos. No ejecutar los preparadores Windows/XAMPP de aceptación en el hosting.

## Migración de una instalación existente y recuperación

No usar `install.sql` sobre una BD con registros. Inventariar esquema/migraciones, registrar huellas de los scripts, respaldo y estado previo; ensayar la secuencia faltante en copia aislada. Las migraciones DDL no son una transacción reversible completa: si fallan, inspeccionar el estado antes de reintentar. No aplicar down scripts ni borrar registros financieros para «arreglar» una migración.

Antes de cada cambio: ventana de mantenimiento, finalizar transacciones activas, dump consistente de InnoDB con esquema/datos/índices/FK/triggers/rutinas/eventos según capacidades y permisos, sin contraseña en argv. Conservar configuración privada por separado. Calcular SHA-256 y verificar una restauración aislada mediante conteos, hashes de filas y estructura. El hash del archivo por sí solo no acredita restaurabilidad.

Para recuperar: identificar instancia y base destino, restringir escritura, restaurar primero en una base independiente, verificar integridad y permisos, ensayar lecturas y operación; solo entonces autorizar el cambio de conexión. Conservar respaldo y evidencias. Si hubo actividad después del respaldo, acordar cómo recuperarla antes de reemplazar la base. Definir responsables, frecuencia, retención, copias fuera del servidor y prueba periódica de recuperación.

## Diferencias Windows/Linux y pendientes

- Respetar mayúsculas/minúsculas exactas de archivos/clases/tablas: Linux puede distinguirlas. Usar `__DIR__`/`dirname`, no rutas `C:\...` en runtime portable. Las rutas Windows del preparador local y utilidades XAMPP son herramientas locales, no requisitos del sitio.
- Validar zona `America/Mexico_City`, reloj/NTP, locale, fin de línea UTF-8 y permisos de sesiones/logs. Los DATETIME operativos se manejan en CDMX; no convertir filas históricas arbitrariamente.
- MySQL y MariaDB difieren en DDL, metadatos de columnas generadas/CHECK y JSON. Verificar sobre la versión real; compatibilidad de sintaxis diseñada no equivale a ensayo completado.
- La impresión depende del navegador, controlador y térmica. Validar papel físico 58/80, escala y lector; los PDF comprobados no certifican hardware.
- Alojamiento sin DocumentRoot seguro, extensiones, transacciones/restricciones requeridas o instalación controlada no reúne los requisitos. No se realizó contratación, publicación ni modificación del hosting anterior.
