# Normalización de nombres

Decisión adicional autorizada durante el refinamiento del Sprint III: las altas y las actualizaciones de nombres personales y de catálogos guardan su representación en mayúsculas Unicode, sin espacios exteriores y con un solo espacio entre palabras.

## Alcance

Se aplica a `usuario.nombres`, `usuario.apellidos`, `conductor.nombres`, `conductor.apellidos`, `ruta.nombre` y `parada.nombre`. También se aplica al nombre y apellido del administrador inicial creado mediante el mecanismo CLI existente.

No se aplica a nombres de usuario, contraseñas, referencias de paradas, teléfonos ni identificadores. Los códigos de rutas, licencias, placas y números económicos conservan sus validaciones independientes. En particular, el nombre de acceso mantiene el comportamiento previo de cada mecanismo; no se convierte a mayúsculas por esta regla.

`NormalizacionNombres` utiliza `mb_strtoupper` con UTF-8 y conserva acentos, eñes, diéresis, apóstrofos, guiones y demás caracteres admitidos por la validación de cada dominio. Si la extensión `intl` está disponible, compone Unicode en NFC. Los límites de longitud se comprueban después de normalizar, incluidas las letras cuya conversión a mayúsculas aumenta la longitud.

Ejemplo: `  María   de la Peña ` se guarda como `MARÍA DE LA PEÑA`; `Güémez` se guarda como `GÜÉMEZ`.

## Integridad y registros existentes

No se ejecuta una actualización masiva de datos existentes. Consultar una lista, activar o desactivar un registro no normaliza automáticamente su nombre. La nueva representación se guarda al registrar o actualizar explícitamente los datos del formulario correspondiente.

Dos personas pueden tener el mismo nombre completo. No se fusionan personas ni se rechazan por ese motivo: la unicidad de usuario se comprueba por nombre de acceso y la de conductor por licencia. Las rutas siguen identificándose por su código; compartir nombre no impide registrar recorridos legítimamente diferentes. Las paradas conservan su regla previa de nombre normalizado único, incluso si están inactivas, y sus asociaciones se mantienen.

## Navegador y backend

`public/assets/js/normalizacion-nombres.js` se activa sólo en entradas marcadas con `data-normalizar-nombre`. Convierte mayúsculas durante la captura y al pegar, respeta la composición del teclado y conserva la posición de escritura. Permite el espacio final mientras se escribe; lo recorta al salir del campo o enviar el formulario.

No modifica los scripts académicos locales de usuarios, rutas ni placas. La validación y normalización PHP se ejecutan siempre, aunque JavaScript esté deshabilitado o la solicitud HTTP se construya manualmente.

## Verificación

Las pruebas focalizadas funcionan con repositorios en memoria y DOM simulado; no leen `.env` ni abren conexiones reales:

```text
php tests/normalizacion-nombres.php
node tests/normalizacion-nombres.js
php tests/usuarios.php
php tests/conductores.php
php tests/administrador-inicial.php
php tests/hu04-ajustes.php
```

Las expectativas antiguas de conservación de mayúsculas/minúsculas y espacios interiores se actualizaron únicamente en estos scripts autónomos para expresar la regla nueva. No se modificaron las suites académicas de `tests/Backend` ni `tests/Frontend`.
