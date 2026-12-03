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
