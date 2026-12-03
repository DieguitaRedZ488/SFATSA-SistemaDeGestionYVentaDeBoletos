-- SFATSA initial schema for a NEW local installation only.
-- This script creates the database and all 18 tables; it is not a migration.
-- The plain CREATE DATABASE is intentional: it fails if sfatza already exists.
-- Run only for a new installation, with a MariaDB client that stops on errors.
-- DDL is not one transaction; after an error, stop and inspect, do not rerun or drop blindly.
-- It includes the result of migration 20261013_001 (separate names/apellidos)
-- and the target of 20261013_002 (conductor.numero_licencia NOT NULL).
-- It also includes migrations 003 through 009 (Sprints IV, V and VI).
-- Do not run either migration after this script. Do not run this on an
-- existing database. It creates no SQL users or application administrator.
-- The only inserted rows are the three non-personal catalogs below.

CREATE DATABASE sfatza
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE sfatza;

SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE `rol` (
  `id_rol` smallint(5) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(30) NOT NULL,
  PRIMARY KEY (`id_rol`),
  UNIQUE KEY `nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `metodo_pago` (
  `id_metodo_pago` tinyint(3) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(30) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_metodo_pago`),
  UNIQUE KEY `nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tipo_servicio` (
  `id_tipo_servicio` tinyint(3) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(40) NOT NULL,
  `controla_capacidad` tinyint(1) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_tipo_servicio`),
  UNIQUE KEY `nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `conductor` (
  `id_conductor` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombres` varchar(120) NOT NULL,
  `apellidos` varchar(120) NOT NULL,
  `numero_licencia` varchar(40) NOT NULL,
  `telefono` varchar(25) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_conductor`),
  UNIQUE KEY `numero_licencia` (`numero_licencia`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `parada` (
  `id_parada` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(120) NOT NULL,
  `referencia` varchar(255) DEFAULT NULL,
  `nombre_normalizado` varchar(360) GENERATED ALWAYS AS (UPPER(TRIM(REGEXP_REPLACE(nombre,'[[:space:]]+',' ')))) STORED,
  UNIQUE KEY `nombre` (`nombre_normalizado`),
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_parada`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ruta` (
  `id_tipo_servicio` tinyint unsigned NOT NULL,
  CONSTRAINT `fk_ruta_tipo_servicio` FOREIGN KEY (`id_tipo_servicio`) REFERENCES `tipo_servicio` (`id_tipo_servicio`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  `id_ruta` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `codigo` varchar(30) NOT NULL,
  `nombre` varchar(120) NOT NULL,
  `activa` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_ruta`),
  UNIQUE KEY `codigo` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `vehiculo` (
  `id_vehiculo` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `numero_economico` varchar(30) NOT NULL,
  `placa` varchar(20) NOT NULL,
  `descripcion` varchar(100) DEFAULT NULL,
  `capacidad` smallint(5) unsigned NOT NULL,
  `estado` enum('ACTIVO','INACTIVO') NOT NULL DEFAULT 'ACTIVO',
  PRIMARY KEY (`id_vehiculo`),
  UNIQUE KEY `numero_economico` (`numero_economico`),
  UNIQUE KEY `placa` (`placa`),
  CONSTRAINT `chk_vehiculo_capacidad` CHECK (`capacidad` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `usuario` (
  `id_usuario` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_rol` smallint(5) unsigned NOT NULL,
  `nombres` varchar(120) NOT NULL,
  `apellidos` varchar(120) NOT NULL,
  `usuario` varchar(50) NOT NULL,
  `hash_contrasena` varchar(255) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_usuario`),
  UNIQUE KEY `usuario` (`usuario`),
  KEY `fk_usuario_rol` (`id_rol`),
  CONSTRAINT `fk_usuario_rol` FOREIGN KEY (`id_rol`) REFERENCES `rol` (`id_rol`)
    ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `mantenimiento` (
  `id_mantenimiento` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_vehiculo` bigint(20) unsigned NOT NULL,
  `fecha_inicio` datetime NOT NULL,
  `fecha_fin` datetime DEFAULT NULL,
  `descripcion` text NOT NULL,
  `costo` decimal(12,2) DEFAULT NULL,
  PRIMARY KEY (`id_mantenimiento`),
  KEY `fk_mant_vehiculo` (`id_vehiculo`),
  CONSTRAINT `fk_mant_vehiculo` FOREIGN KEY (`id_vehiculo`) REFERENCES `vehiculo` (`id_vehiculo`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `chk_mant_fechas` CHECK (`fecha_fin` is null or `fecha_fin` >= `fecha_inicio`),
  CONSTRAINT `chk_mant_costo` CHECK (`costo` is null or `costo` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ruta_parada` (
  `id_ruta_parada` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_ruta` bigint(20) unsigned NOT NULL,
  `id_parada` bigint(20) unsigned NOT NULL,
  `orden` smallint(5) unsigned NOT NULL,
  `distancia_acumulada_km` decimal(8,2) DEFAULT NULL,
  PRIMARY KEY (`id_ruta_parada`),
  UNIQUE KEY `uq_ruta_orden` (`id_ruta`,`orden`),
  UNIQUE KEY `uq_ruta_parada` (`id_ruta`,`id_parada`),
  KEY `fk_rp_parada` (`id_parada`),
  CONSTRAINT `fk_rp_parada` FOREIGN KEY (`id_parada`) REFERENCES `parada` (`id_parada`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_rp_ruta` FOREIGN KEY (`id_ruta`) REFERENCES `ruta` (`id_ruta`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `chk_rp_orden` CHECK (`orden` > 0),
  CONSTRAINT `chk_rp_distancia` CHECK (`distancia_acumulada_km` is null or `distancia_acumulada_km` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `tarifa` (
  `id_tarifa` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_tipo_servicio` tinyint(3) unsigned NOT NULL,
  `id_origen_ruta_parada` bigint(20) unsigned NOT NULL,
  `id_destino_ruta_parada` bigint(20) unsigned NOT NULL,
  `importe` decimal(10,2) NOT NULL,
  `vigente_desde` datetime NOT NULL,
  `vigente_hasta` datetime DEFAULT NULL,
  `activa` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_tarifa`),
  KEY `ix_tarifa_busqueda` (`id_tipo_servicio`,`id_origen_ruta_parada`,`id_destino_ruta_parada`,`vigente_desde`),
  KEY `fk_tarifa_origen` (`id_origen_ruta_parada`),
  KEY `fk_tarifa_destino` (`id_destino_ruta_parada`),
  CONSTRAINT `fk_tarifa_destino` FOREIGN KEY (`id_destino_ruta_parada`) REFERENCES `ruta_parada` (`id_ruta_parada`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_tarifa_origen` FOREIGN KEY (`id_origen_ruta_parada`) REFERENCES `ruta_parada` (`id_ruta_parada`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_tarifa_servicio` FOREIGN KEY (`id_tipo_servicio`) REFERENCES `tipo_servicio` (`id_tipo_servicio`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `chk_tarifa_importe` CHECK (`importe` >= 0),
  CONSTRAINT `chk_tarifa_fechas` CHECK (`vigente_hasta` is null or `vigente_hasta` > `vigente_desde`),
  CONSTRAINT `chk_tarifa_paradas` CHECK (`id_origen_ruta_parada` <> `id_destino_ruta_parada`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `viaje` (
  `id_viaje` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `id_ruta` bigint(20) unsigned NOT NULL,
  `id_tipo_servicio` tinyint(3) unsigned NOT NULL,
  `id_vehiculo` bigint(20) unsigned NOT NULL,
  `id_conductor` bigint(20) unsigned DEFAULT NULL,
  `salida_real` datetime NOT NULL,
  `llegada_real` datetime DEFAULT NULL,
  `id_usuario_salida` bigint(20) unsigned NOT NULL,
  `id_usuario_llegada` bigint(20) unsigned DEFAULT NULL,
  `capacidad_al_salir` smallint(5) unsigned NOT NULL,
  `estado` enum('EN_CURSO','FINALIZADO','CANCELADO') NOT NULL DEFAULT 'EN_CURSO',
  `observaciones` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_viaje`),
  KEY `ix_viaje_salida` (`salida_real`),
  KEY `fk_viaje_ruta` (`id_ruta`),
  KEY `fk_viaje_servicio` (`id_tipo_servicio`),
  KEY `fk_viaje_vehiculo` (`id_vehiculo`),
  KEY `fk_viaje_conductor` (`id_conductor`),
  KEY `fk_viaje_usuario_salida` (`id_usuario_salida`),
  KEY `fk_viaje_usuario_llegada` (`id_usuario_llegada`),
  CONSTRAINT `fk_viaje_conductor` FOREIGN KEY (`id_conductor`) REFERENCES `conductor` (`id_conductor`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_viaje_ruta` FOREIGN KEY (`id_ruta`) REFERENCES `ruta` (`id_ruta`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_viaje_servicio` FOREIGN KEY (`id_tipo_servicio`) REFERENCES `tipo_servicio` (`id_tipo_servicio`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_viaje_usuario_llegada` FOREIGN KEY (`id_usuario_llegada`) REFERENCES `usuario` (`id_usuario`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_viaje_usuario_salida` FOREIGN KEY (`id_usuario_salida`) REFERENCES `usuario` (`id_usuario`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_viaje_vehiculo` FOREIGN KEY (`id_vehiculo`) REFERENCES `vehiculo` (`id_vehiculo`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `chk_viaje_capacidad` CHECK (`capacidad_al_salir` > 0),
  CONSTRAINT `chk_viaje_tiempos` CHECK (`llegada_real` is null or `llegada_real` >= `salida_real`),
  CONSTRAINT `chk_viaje_llegada` CHECK (`estado` <> 'FINALIZADO' or `llegada_real` is not null and `id_usuario_llegada` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `venta` (
  `folio_venta` varchar(40) NOT NULL,
  `id_cajero` bigint(20) unsigned NOT NULL,
  `id_metodo_pago` tinyint(3) unsigned NOT NULL,
  `fecha_venta` datetime NOT NULL DEFAULT current_timestamp(),
  `nombre_comprador` varchar(120) DEFAULT NULL,
  `importe_total` decimal(12,2) NOT NULL DEFAULT 0.00,
  `estado` enum('PENDIENTE','PAGADA','CANCELADA') NOT NULL DEFAULT 'PENDIENTE',
  `fecha_cancelacion` datetime DEFAULT NULL,
  `id_usuario_cancelacion` bigint(20) unsigned DEFAULT NULL,
  `motivo_cancelacion` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`folio_venta`),
  KEY `fk_venta_cajero` (`id_cajero`),
  KEY `fk_venta_metodo_pago` (`id_metodo_pago`),
  KEY `fk_venta_usuario_cancelacion` (`id_usuario_cancelacion`),
  CONSTRAINT `fk_venta_cajero` FOREIGN KEY (`id_cajero`) REFERENCES `usuario` (`id_usuario`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_venta_metodo_pago` FOREIGN KEY (`id_metodo_pago`) REFERENCES `metodo_pago` (`id_metodo_pago`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_venta_usuario_cancelacion` FOREIGN KEY (`id_usuario_cancelacion`) REFERENCES `usuario` (`id_usuario`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `chk_venta_importe` CHECK (`importe_total` >= 0),
  CONSTRAINT `chk_venta_cancelacion` CHECK (`estado` <> 'CANCELADA' and `fecha_cancelacion` is null or `estado` = 'CANCELADA' and `fecha_cancelacion` is not null)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `boleto` (
  `folio_boleto` varchar(40) NOT NULL,
  `folio_venta` varchar(40) NOT NULL,
  `id_viaje` bigint(20) unsigned NOT NULL,
  `id_tarifa` bigint(20) unsigned NOT NULL,
  `nombre_pasajero` varchar(120) DEFAULT NULL,
  `numero_asiento` smallint(5) unsigned DEFAULT NULL,
  `estado` enum('EMITIDO','CANCELADO') NOT NULL DEFAULT 'EMITIDO',
  `fecha_emision` datetime NOT NULL DEFAULT current_timestamp(),
  `asiento_activo` smallint(5) unsigned GENERATED ALWAYS AS (case when `estado` = 'EMITIDO' then `numero_asiento` else NULL end) STORED,
  PRIMARY KEY (`folio_boleto`),
  UNIQUE KEY `uq_asiento_activo` (`id_viaje`,`asiento_activo`),
  KEY `ix_boleto_venta` (`folio_venta`),
  KEY `ix_boleto_viaje_estado` (`id_viaje`,`estado`),
  KEY `fk_boleto_tarifa` (`id_tarifa`),
  CONSTRAINT `fk_boleto_tarifa` FOREIGN KEY (`id_tarifa`) REFERENCES `tarifa` (`id_tarifa`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_boleto_venta` FOREIGN KEY (`folio_venta`) REFERENCES `venta` (`folio_venta`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_boleto_viaje` FOREIGN KEY (`id_viaje`) REFERENCES `viaje` (`id_viaje`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `chk_boleto_asiento` CHECK (`numero_asiento` is null or `numero_asiento` > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reembolso` (
  `id_reembolso` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `folio_venta` varchar(40) NOT NULL,
  `importe` decimal(12,2) NOT NULL,
  `id_metodo_pago` tinyint(3) unsigned NOT NULL,
  `fecha_reembolso` datetime NOT NULL DEFAULT current_timestamp(),
  `id_usuario` bigint(20) unsigned NOT NULL,
  `motivo` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id_reembolso`),
  UNIQUE KEY `uq_reembolso_venta` (`folio_venta`),
  KEY `fk_reembolso_metodo_pago` (`id_metodo_pago`),
  KEY `fk_reembolso_usuario` (`id_usuario`),
  CONSTRAINT `fk_reembolso_metodo_pago` FOREIGN KEY (`id_metodo_pago`) REFERENCES `metodo_pago` (`id_metodo_pago`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_reembolso_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuario` (`id_usuario`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_reembolso_venta` FOREIGN KEY (`folio_venta`) REFERENCES `venta` (`folio_venta`)
    ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `rol` (`id_rol`, `nombre`) VALUES
  (1, 'ADMINISTRADOR'),
  (2, 'CAJERO'),
  (3, 'CHECADORA');

INSERT INTO `metodo_pago` (`id_metodo_pago`, `nombre`, `activo`) VALUES
  (1, 'EFECTIVO', 1),
  (2, 'TARJETA', 1),
  (3, 'TRANSFERENCIA', 1);

INSERT INTO `tipo_servicio` (`id_tipo_servicio`, `nombre`, `controla_capacidad`, `activo`) VALUES
  (1, 'DIRECTO', 1, 1),
  (2, 'PARADAS_CONTINUAS', 0, 1);

-- Sprint IV target schema. For new installations only; do not reapply 006/007.
-- Sprint IV. Run with scripts/sprint04-migrar.php after backup/isolated rehearsal.
-- MariaDB DDL commits implicitly. Never execute automatically on web requests.
CREATE TABLE plantilla_distribucion (
 id_plantilla bigint unsigned NOT NULL AUTO_INCREMENT,
 codigo varchar(40) NOT NULL,
 version smallint unsigned NOT NULL,
 nombre varchar(120) NOT NULL,
 marca varchar(80) NOT NULL,
 modelo varchar(80) NOT NULL,
 capacidad smallint unsigned NOT NULL,
 distribucion longtext NOT NULL CHECK (json_valid(distribucion)),
 demostrativa tinyint(1) NOT NULL DEFAULT 0,
 fecha_creacion datetime NOT NULL,
 id_usuario bigint unsigned NOT NULL,
 PRIMARY KEY(id_plantilla), UNIQUE KEY uq_plantilla_version(codigo,version),
 FOREIGN KEY(id_usuario) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CHECK(capacidad BETWEEN 1 AND 30)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE conductor MODIFY numero_licencia varchar(40) NOT NULL;
ALTER TABLE tipo_servicio ADD codigo varchar(40) NULL;
UPDATE tipo_servicio SET codigo=CASE nombre WHEN 'DIRECTO' THEN 'DIRECTO' WHEN 'PARADAS_CONTINUAS' THEN 'PARADAS_CONTINUAS' ELSE CONCAT('SERVICIO_',id_tipo_servicio) END, controla_capacidad=1;
ALTER TABLE tipo_servicio MODIFY codigo varchar(40) NOT NULL, ADD UNIQUE KEY uq_servicio_codigo(codigo), ADD CONSTRAINT chk_servicio_capacidad CHECK(controla_capacidad=1);

ALTER TABLE vehiculo
 ADD marca varchar(80) NULL, ADD modelo varchar(80) NULL, ADD anio smallint unsigned NULL,
 ADD id_plantilla bigint unsigned NULL,
 ADD configuracion_verificada tinyint(1) NOT NULL DEFAULT 0,
 ADD fecha_verificacion datetime NULL, ADD id_usuario_verificacion bigint unsigned NULL,
 ADD FOREIGN KEY(id_plantilla) REFERENCES plantilla_distribucion(id_plantilla) ON DELETE RESTRICT ON UPDATE RESTRICT,
 ADD FOREIGN KEY(id_usuario_verificacion) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE RESTRICT,
 ADD CONSTRAINT chk_vehiculo_verificado CHECK(configuracion_verificada=0 OR (id_plantilla IS NOT NULL AND marca IS NOT NULL AND modelo IS NOT NULL AND anio IS NOT NULL AND fecha_verificacion IS NOT NULL AND id_usuario_verificacion IS NOT NULL));

ALTER TABLE viaje
 MODIFY estado enum('PREPARADO','EN_CURSO','FINALIZADO','CANCELADO') NOT NULL DEFAULT 'PREPARADO',
 MODIFY salida_real datetime NULL, MODIFY id_usuario_salida bigint unsigned NULL,
 MODIFY capacidad_al_salir smallint unsigned NULL,
 ADD fecha_preparacion datetime NULL, ADD id_usuario_preparacion bigint unsigned NULL,
 ADD capacidad_preparada smallint unsigned NULL,
 ADD distribucion_historica longtext NULL CHECK(distribucion_historica IS NULL OR json_valid(distribucion_historica)),
 ADD recorrido_historico longtext NULL CHECK(recorrido_historico IS NULL OR json_valid(recorrido_historico)),
 ADD fecha_cancelacion datetime NULL, ADD id_usuario_cancelacion bigint unsigned NULL, ADD motivo_cancelacion varchar(255) NULL,
 ADD vehiculo_abierto bigint unsigned GENERATED ALWAYS AS (CASE WHEN estado IN ('PREPARADO','EN_CURSO') THEN id_vehiculo ELSE NULL END) STORED,
 ADD conductor_abierto bigint unsigned GENERATED ALWAYS AS (CASE WHEN estado IN ('PREPARADO','EN_CURSO') THEN id_conductor ELSE NULL END) STORED,
 ADD UNIQUE KEY uq_viaje_vehiculo_abierto(vehiculo_abierto),
 ADD UNIQUE KEY uq_viaje_conductor_abierto(conductor_abierto),
 ADD KEY ix_viaje_estado_preparacion(estado,fecha_preparacion),
 ADD FOREIGN KEY(id_usuario_preparacion) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE RESTRICT,
 ADD FOREIGN KEY(id_usuario_cancelacion) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE RESTRICT,
 ADD CONSTRAINT chk_viaje_preparado CHECK(estado<>'PREPARADO' OR (fecha_preparacion IS NOT NULL AND id_usuario_preparacion IS NOT NULL AND id_conductor IS NOT NULL AND capacidad_preparada IS NOT NULL AND capacidad_preparada>0 AND distribucion_historica IS NOT NULL AND recorrido_historico IS NOT NULL AND salida_real IS NULL AND id_usuario_salida IS NULL AND llegada_real IS NULL)),
 ADD CONSTRAINT chk_viaje_salida_real CHECK(estado NOT IN ('EN_CURSO','FINALIZADO') OR (salida_real IS NOT NULL AND id_usuario_salida IS NOT NULL AND capacidad_al_salir IS NOT NULL AND capacidad_al_salir>0)),
 ADD CONSTRAINT chk_viaje_cancelacion_s04 CHECK(fecha_cancelacion IS NULL OR (estado='CANCELADO' AND id_usuario_cancelacion IS NOT NULL AND motivo_cancelacion IS NOT NULL));

ALTER TABLE boleto ADD origen_orden smallint unsigned NULL, ADD destino_orden smallint unsigned NULL,
 ADD importe_historico decimal(10,2) NULL,
 ADD UNIQUE KEY uq_boleto_viaje(folio_boleto,id_viaje,numero_asiento),
 ADD CONSTRAINT chk_boleto_trayecto CHECK((origen_orden IS NULL AND destino_orden IS NULL) OR (origen_orden>0 AND destino_orden>origen_orden)),
 ADD CONSTRAINT chk_boleto_precio CHECK(importe_historico IS NULL OR importe_historico>=0);

CREATE TABLE boleto_tramo (
 folio_boleto varchar(40) NOT NULL,
 id_viaje bigint unsigned NOT NULL,
 numero_asiento smallint unsigned NOT NULL,
 orden_tramo smallint unsigned NOT NULL,
 estado enum('ACTIVO','CANCELADO') NOT NULL DEFAULT 'ACTIVO',
 asiento_activo smallint unsigned GENERATED ALWAYS AS (CASE WHEN estado='ACTIVO' THEN numero_asiento ELSE NULL END) STORED,
 PRIMARY KEY(folio_boleto,orden_tramo),
 UNIQUE KEY uq_ocupacion_tramo(id_viaje,orden_tramo,asiento_activo),
 FOREIGN KEY(folio_boleto,id_viaje,numero_asiento) REFERENCES boleto(folio_boleto,id_viaje,numero_asiento) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CHECK(numero_asiento>0 AND orden_tramo>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- uq_asiento_activo is removed separately, only after isolated exclusion tests pass.

-- Requires 006 and a verified isolated exclusion test. No ticket rows are deleted.
ALTER TABLE boleto DROP INDEX uq_asiento_activo;

-- Additive migration. Existing historical values are never reconstructed.
ALTER TABLE venta
 ADD solicitud_clave char(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 ADD solicitud_huella char(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 ADD cajero_historico varchar(250) NULL,
 ADD UNIQUE KEY uq_venta_solicitud(id_cajero,solicitud_clave),
 ADD KEY ix_venta_cajero_fecha(id_cajero,fecha_venta);

ALTER TABLE boleto
 ADD identificador_publico char(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
 ADD datos_emision longtext NULL,
 ADD UNIQUE KEY uq_boleto_publico(identificador_publico),
 ADD CONSTRAINT chk_boleto_emision_json CHECK(datos_emision IS NULL OR JSON_VALID(datos_emision));

CREATE TABLE pago (
 id_pago bigint unsigned NOT NULL AUTO_INCREMENT,
 folio_venta varchar(40) NOT NULL,
 id_metodo_pago tinyint unsigned NOT NULL,
 id_cajero bigint unsigned NOT NULL,
 fecha_pago datetime NOT NULL,
 importe decimal(12,2) NOT NULL,
 recibido decimal(12,2) NOT NULL,
 cambio decimal(12,2) NOT NULL DEFAULT 0,
 referencia varchar(120) NULL,
 PRIMARY KEY(id_pago),
 UNIQUE KEY uq_pago_venta(folio_venta),
 KEY ix_pago_fecha_metodo(fecha_pago,id_metodo_pago),
 CONSTRAINT fk_pago_venta FOREIGN KEY(folio_venta) REFERENCES venta(folio_venta) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT fk_pago_metodo FOREIGN KEY(id_metodo_pago) REFERENCES metodo_pago(id_metodo_pago) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT fk_pago_cajero FOREIGN KEY(id_cajero) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT chk_pago_importes CHECK(importe>0 AND recibido>=importe AND cambio=recibido-importe)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pending refunds are cancelled paid sales without a reimbursement row.
-- A reimbursement row represents only money actually returned.
ALTER TABLE venta
 ADD id_usuario_solicitud_cancelacion bigint unsigned NULL,
 ADD CONSTRAINT fk_venta_solicitante_cancelacion FOREIGN KEY(id_usuario_solicitud_cancelacion) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE RESTRICT,
 ADD KEY ix_venta_cancelacion(fecha_cancelacion),
 ADD KEY ix_venta_fecha(fecha_venta);

ALTER TABLE boleto ADD KEY ix_boleto_emision(fecha_emision);

ALTER TABLE reembolso
 ADD id_usuario_autorizacion bigint unsigned NULL,
 ADD referencia varchar(120) NULL,
 ADD CONSTRAINT fk_reembolso_autorizador FOREIGN KEY(id_usuario_autorizacion) REFERENCES usuario(id_usuario) ON DELETE RESTRICT ON UPDATE RESTRICT,
 ADD CONSTRAINT chk_reembolso_positivo CHECK(importe>0),
 ADD KEY ix_reembolso_fecha(fecha_reembolso,id_metodo_pago);
