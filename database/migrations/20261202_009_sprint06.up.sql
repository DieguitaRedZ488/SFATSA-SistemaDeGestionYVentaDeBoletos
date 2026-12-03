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
