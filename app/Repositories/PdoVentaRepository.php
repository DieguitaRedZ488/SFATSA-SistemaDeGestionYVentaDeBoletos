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
    public function ventasViaje(int $id,bool $bloquear=false): array
    {
        return $this->consulta('SELECT v.* FROM venta v WHERE EXISTS(SELECT 1 FROM boleto b WHERE b.folio_venta=v.folio_venta AND b.id_viaje=?) ORDER BY v.folio_venta'.($bloquear?' FOR UPDATE':''),[$id])->fetchAll();
    }
    public function detalleComercial(string $folio,?int $actor): ?array
    {
        $sql='SELECT v.*,m.nombre AS metodo,p.importe,p.recibido,p.cambio,p.referencia,p.fecha_pago,r.id_reembolso,r.importe AS importe_devuelto,r.fecha_reembolso,r.motivo AS motivo_devolucion,r.referencia AS referencia_devolucion,mr.nombre AS metodo_devolucion,sol.usuario AS solicitante,aut.usuario AS autorizador,ur.usuario AS responsable_devolucion,ar.usuario AS autorizador_devolucion FROM venta v JOIN metodo_pago m ON m.id_metodo_pago=v.id_metodo_pago LEFT JOIN pago p ON p.folio_venta=v.folio_venta LEFT JOIN reembolso r ON r.folio_venta=v.folio_venta LEFT JOIN metodo_pago mr ON mr.id_metodo_pago=r.id_metodo_pago LEFT JOIN usuario sol ON sol.id_usuario=v.id_usuario_solicitud_cancelacion LEFT JOIN usuario aut ON aut.id_usuario=v.id_usuario_cancelacion LEFT JOIN usuario ur ON ur.id_usuario=r.id_usuario LEFT JOIN usuario ar ON ar.id_usuario=r.id_usuario_autorizacion WHERE (v.folio_venta=? OR EXISTS(SELECT 1 FROM boleto b WHERE b.folio_venta=v.folio_venta AND b.folio_boleto=?))';$p=[$folio,$folio];if($actor!==null){$sql.=' AND v.id_cajero=?';$p[]=$actor;}
        $r=$this->consulta($sql,$p)->fetch();if(!$r){return null;}$r['boletos']=$this->consulta('SELECT b.*,j.estado AS estado_viaje FROM boleto b JOIN viaje j USING(id_viaje) WHERE b.folio_venta=? ORDER BY b.numero_asiento,b.folio_boleto',[$r['folio_venta']])->fetchAll();return $r;
    }
    public function listarComercial(array $f): array
    {
        $sql='SELECT v.*,COUNT(*) OVER() AS total_resultados,m.nombre AS metodo,(SELECT COUNT(*) FROM boleto b WHERE b.folio_venta=v.folio_venta) AS boletos,CASE WHEN v.estado=\'CANCELADA\' THEN CASE WHEN r.id_reembolso IS NULL THEN \'PENDIENTE\' ELSE \'EFECTUADO\' END ELSE \'NO APLICA\' END AS devolucion FROM venta v JOIN metodo_pago m ON m.id_metodo_pago=v.id_metodo_pago LEFT JOIN reembolso r ON r.folio_venta=v.folio_venta WHERE v.fecha_venta>=? AND v.fecha_venta<?';$p=[$f['desde'].' 00:00:00',$f['fin_exclusivo']];
        foreach(['id_cajero','id_metodo_pago','estado']as$c){if(isset($f[$c])){$sql.=" AND v.$c=?";$p[]=$f[$c];}}
        if(isset($f['folio'])){$sql.=' AND (v.folio_venta=? OR EXISTS(SELECT 1 FROM boleto b WHERE b.folio_venta=v.folio_venta AND b.folio_boleto=?))';array_push($p,$f['folio'],$f['folio']);}
        foreach(['id_ruta'=>'j.id_ruta','id_viaje'=>'b.id_viaje']as$c=>$col){if(isset($f[$c])){$sql.=" AND EXISTS(SELECT 1 FROM boleto b JOIN viaje j USING(id_viaje) WHERE b.folio_venta=v.folio_venta AND $col=?)";$p[]=$f[$c];}}
        $offset=($f['pagina']-1)*20;return $this->consulta($sql." ORDER BY v.fecha_venta DESC,v.folio_venta DESC LIMIT 20 OFFSET $offset",$p)->fetchAll();
    }
    public function catalogosComerciales(array $u): array
    {
        return ['cajeros'=>$u['rol']==='ADMINISTRADOR'?$this->consulta('SELECT id_usuario,usuario FROM usuario ORDER BY usuario')->fetchAll():[],'rutas'=>$this->consulta('SELECT id_ruta,nombre FROM ruta ORDER BY nombre')->fetchAll(),'metodos'=>$this->metodos()];
    }
}
