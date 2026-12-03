-- Requires 006 and a verified isolated exclusion test. No ticket rows are deleted.
ALTER TABLE boleto DROP INDEX uq_asiento_activo;
