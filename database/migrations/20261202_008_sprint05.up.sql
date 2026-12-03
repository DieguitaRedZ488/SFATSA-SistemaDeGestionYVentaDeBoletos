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
