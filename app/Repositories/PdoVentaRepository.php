<?php
declare(strict_types=1);
namespace SFATSA\Repositories;
use PDO;

final class PdoVentaRepository
{
    public function __construct(public readonly PDO $db) {}
    public function consulta(string $sql,array $parametros=[]): \PDOStatement
    {
        $s=$this->db->prepare($sql);$s->execute($parametros);return $s;
    }
    public function solicitud(int $actor,string $clave): ?array
    {
        $r=$this->consulta('SELECT * FROM venta WHERE id_cajero=? AND solicitud_clave=? FOR UPDATE',[$actor,$clave])->fetch();return $r===false?null:$r;
    }
    public function metodos(): array
    {
        return $this->consulta("SELECT id_metodo_pago,nombre FROM metodo_pago WHERE activo=1 AND nombre IN ('EFECTIVO','TARJETA','TRANSFERENCIA') ORDER BY id_metodo_pago")->fetchAll();
    }
    public function recientes(int $actor): array
    {
        return $this->consulta('SELECT folio_venta,fecha_venta,importe_total,estado FROM venta WHERE id_cajero=? ORDER BY fecha_venta DESC,folio_venta DESC LIMIT 20',[$actor])->fetchAll();
    }
    public function tarifa(array $d,string $ahora,bool $bloquear=false): array
    {
        return $this->consulta('SELECT * FROM tarifa WHERE activa=1 AND id_tipo_servicio=? AND id_origen_ruta_parada=? AND id_destino_ruta_parada=? AND vigente_desde<=? AND (vigente_hasta IS NULL OR vigente_hasta>=?) ORDER BY id_tarifa'.($bloquear?' FOR UPDATE':''),[$d['viaje']['id_tipo_servicio'],$d['puntos'][$d['origen']-1]['id_ruta_parada'],$d['puntos'][$d['destino']-1]['id_ruta_parada'],$ahora,$ahora])->fetchAll();
    }
    public function detalle(string $folio,int $actor): ?array
    {
        $v=$this->consulta('SELECT v.*,p.importe,p.recibido,p.cambio,p.referencia,p.fecha_pago,m.nombre AS metodo FROM venta v LEFT JOIN pago p ON p.folio_venta=v.folio_venta JOIN metodo_pago m ON m.id_metodo_pago=v.id_metodo_pago WHERE v.folio_venta=? AND v.id_cajero=?',[$folio,$actor])->fetch();
        if($v===false){return null;}
        $v['boletos']=$this->consulta('SELECT * FROM boleto WHERE folio_venta=? ORDER BY numero_asiento,folio_boleto',[$folio])->fetchAll();return $v;
    }
    public function buscar(string $folio,int $actor): ?array
    {
        $v=$this->consulta('SELECT v.folio_venta FROM venta v LEFT JOIN boleto b ON b.folio_venta=v.folio_venta WHERE v.id_cajero=? AND (v.folio_venta=? OR b.folio_boleto=?) LIMIT 1',[$actor,$folio,$folio])->fetchColumn();
        return $v===false?null:$this->detalle($v,$actor);
    }
    public function verificar(string $identificador): ?array
    {
        $r=$this->consulta('SELECT b.folio_boleto,b.id_viaje,b.numero_asiento,b.estado,b.datos_emision,v.estado AS estado_venta,j.estado AS estado_viaje FROM boleto b JOIN venta v ON v.folio_venta=b.folio_venta JOIN viaje j ON j.id_viaje=b.id_viaje WHERE b.identificador_publico=?',[$identificador])->fetch();return $r===false?null:$r;
    }
}
