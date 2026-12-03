<?php
declare(strict_types=1);
namespace SFATSA\Repositories;

final class PdoReporteRepository
{
    public function __construct(private readonly PdoVentaRepository $repo) {}
    private function ambito(array $f,string $v='v',string $j='j'): array
    {
        $sql='';$p=[];if(isset($f['id_cajero'])){$sql.=" AND $v.id_cajero=?";$p[]=$f['id_cajero'];}
        foreach(['id_ruta','id_viaje']as$c){if(isset($f[$c])){$sql.=" AND $j.$c=?";$p[]=$f[$c];}}return [$sql,$p];
    }
    private const VIAJE=' JOIN viaje j ON j.id_viaje=(SELECT MIN(b.id_viaje) FROM boleto b WHERE b.folio_venta=v.folio_venta) ';
    public function movimientos(array $f,bool $devoluciones,string $agrupacion): array
    {
        $tabla=$devoluciones?'reembolso':'pago';$alias='x';$fecha=$devoluciones?'fecha_reembolso':'fecha_pago';
        $grupo=match($agrupacion){'dia'=>"DATE(x.$fecha)",'metodo'=>'m.nombre','cajero'=>'COALESCE(v.cajero_historico,u.usuario)','ruta'=>"COALESCE(JSON_UNQUOTE(JSON_EXTRACT(j.recorrido_historico,'$.ruta')),r.nombre)",'servicio'=>"COALESCE(JSON_UNQUOTE(JSON_EXTRACT(j.recorrido_historico,'$.servicio_nombre')),t.nombre)",default=>throw new \InvalidArgumentException('Agrupación no válida.')};
        $responsable=$devoluciones?'x.id_usuario':'x.id_cajero';
        if(($f['responsable_caja']??false)&&$agrupacion==='cajero'){$grupo='u.usuario';}
        $clave=match($agrupacion){'cajero'=>($f['responsable_caja']??false)?$responsable:'v.id_cajero','ruta'=>'j.id_ruta','servicio'=>'j.id_tipo_servicio',default=>$grupo};
        [$where,$p]=$this->ambito($f);$sql="SELECT $clave AS clave,$grupo AS grupo,COUNT(*) AS operaciones,SUM(x.importe) AS importe".(!$devoluciones?",SUM(CASE WHEN m.nombre='EFECTIVO' THEN x.recibido ELSE 0 END) AS recibido,SUM(CASE WHEN m.nombre='EFECTIVO' THEN x.cambio ELSE 0 END) AS cambio":'')." FROM $tabla x JOIN venta v ON v.folio_venta=x.folio_venta".self::VIAJE.' JOIN usuario u ON u.id_usuario=v.id_cajero JOIN ruta r ON r.id_ruta=j.id_ruta JOIN tipo_servicio t ON t.id_tipo_servicio=j.id_tipo_servicio JOIN metodo_pago m ON m.id_metodo_pago=x.id_metodo_pago '." WHERE x.$fecha>=? AND x.$fecha<?".$where;
        $params=[$f['desde'].' 00:00:00',$f['fin_exclusivo'],...$p];if(isset($f['id_metodo_pago'])){$sql.=' AND x.id_metodo_pago=?';$params[]=$f['id_metodo_pago'];}
        if($f['responsable_caja']??false){$sql=str_replace('JOIN usuario u ON u.id_usuario=v.id_cajero','JOIN usuario u ON u.id_usuario='.$responsable,$sql);if(isset($f['id_cajero'])){$sql=str_replace(' AND v.id_cajero=?',' AND '.$responsable.'=?',$sql);}}
        return $this->repo->consulta($sql." GROUP BY $clave,$grupo ORDER BY $grupo",$params)->fetchAll();
    }
    public function pendientes(array $f): array
    {
        [$where,$p]=$this->ambito($f);$sql='SELECT v.folio_venta,v.id_cajero,v.cajero_historico,v.fecha_cancelacion,p.importe FROM venta v JOIN pago p ON p.folio_venta=v.folio_venta'.self::VIAJE.' LEFT JOIN reembolso r ON r.folio_venta=v.folio_venta WHERE v.estado=\'CANCELADA\' AND v.fecha_cancelacion<? AND (r.id_reembolso IS NULL OR r.fecha_reembolso>=?)'.$where;$params=[$f['fin_exclusivo'],$f['fin_exclusivo'],...$p];
        if(isset($f['id_metodo_pago'])){$sql.=' AND p.id_metodo_pago=?';$params[]=$f['id_metodo_pago'];}
        return $this->repo->consulta($sql.' ORDER BY v.fecha_cancelacion,v.folio_venta',$params)->fetchAll();
    }
    public function contadores(array $f): array
    {
        [$where,$p]=$this->ambito($f);$method='';$params=[$f['desde'].' 00:00:00',$f['fin_exclusivo'],...$p];if(isset($f['id_metodo_pago'])){$method=' AND v.id_metodo_pago=?';$params[]=$f['id_metodo_pago'];}
        $base=' FROM venta v '.self::VIAJE;$ventas=(int)$this->repo->consulta('SELECT COUNT(*)'.$base.' WHERE v.fecha_venta>=? AND v.fecha_venta<?'.$where.$method,$params)->fetchColumn();
        $emitidos=(int)$this->repo->consulta('SELECT COUNT(*) FROM boleto b JOIN venta v USING(folio_venta) JOIN viaje j ON j.id_viaje=b.id_viaje WHERE b.fecha_emision>=? AND b.fecha_emision<?'.$where.$method,$params)->fetchColumn();
        $cancelados=(int)$this->repo->consulta("SELECT COUNT(*) FROM boleto b JOIN venta v USING(folio_venta) JOIN viaje j ON j.id_viaje=b.id_viaje WHERE b.estado='CANCELADO' AND v.fecha_cancelacion>=? AND v.fecha_cancelacion<?".$where.$method,$params)->fetchColumn();
        return compact('ventas','emitidos','cancelados');
    }
    public function ventasDia(array $f): array
    {
        [$where,$p]=$this->ambito($f);$params=[$f['desde'].' 00:00:00',$f['fin_exclusivo'],...$p];if(isset($f['id_metodo_pago'])){$where.=' AND v.id_metodo_pago=?';$params[]=$f['id_metodo_pago'];}
        return $this->repo->consulta('SELECT DATE(v.fecha_venta) AS dia,COUNT(*) AS ventas,SUM(v.importe_total) AS importe_operaciones FROM venta v'.self::VIAJE.' WHERE v.fecha_venta>=? AND v.fecha_venta<?'.$where.' GROUP BY DATE(v.fecha_venta) ORDER BY dia',$params)->fetchAll();
    }
    public function viajes(array $f,bool $todos=false): array
    {
        $sql="SELECT j.*,r.nombre AS ruta,t.nombre AS servicio,v.numero_economico,CONCAT(c.nombres,' ',c.apellidos) AS conductor,COUNT(*) OVER() AS total_resultados,TIMESTAMPDIFF(SECOND,j.salida_real,j.llegada_real) AS duracion_segundos FROM viaje j JOIN ruta r USING(id_ruta) JOIN tipo_servicio t ON t.id_tipo_servicio=j.id_tipo_servicio JOIN vehiculo v USING(id_vehiculo) LEFT JOIN conductor c USING(id_conductor) WHERE COALESCE(j.salida_real,j.fecha_preparacion)>=? AND COALESCE(j.salida_real,j.fecha_preparacion)<?";$p=[$f['desde'].' 00:00:00',$f['fin_exclusivo']];
        foreach(['id_ruta','id_viaje','id_vehiculo','id_conductor']as$c){if(isset($f[$c])){$sql.=" AND j.$c=?";$p[]=$f[$c];}}
        if(isset($f['estado_viaje'])){$sql.=' AND j.estado=?';$p[]=$f['estado_viaje'];}
        $limite=$todos?10001:20;$offset=$todos?0:($f['pagina']-1)*20;return $this->repo->consulta($sql." ORDER BY COALESCE(j.salida_real,j.fecha_preparacion) DESC,j.id_viaje DESC LIMIT $limite OFFSET $offset",$p)->fetchAll();
    }
    public function demanda(array $f): array
    {
        [$where,$p]=$this->ambito($f);foreach(['id_vehiculo','id_conductor']as$c){if(isset($f[$c])){$where.=" AND j.$c=?";$p[]=$f[$c];}}if(isset($f['estado_viaje'])){$where.=' AND j.estado=?';$p[]=$f['estado_viaje'];}
        return $this->repo->consulta("SELECT j.id_ruta,COALESCE(JSON_UNQUOTE(JSON_EXTRACT(j.recorrido_historico,'$.ruta')),r.nombre) AS ruta,COUNT(*) AS boletos_vendidos,SUM(CASE WHEN b.estado='CANCELADO' THEN 1 ELSE 0 END) AS cancelados FROM boleto b JOIN venta v USING(folio_venta) JOIN viaje j ON j.id_viaje=b.id_viaje JOIN ruta r ON r.id_ruta=j.id_ruta WHERE b.fecha_emision>=? AND b.fecha_emision<?".$where.' GROUP BY j.id_ruta,ruta ORDER BY boletos_vendidos DESC,j.id_ruta',[$f['desde'].' 00:00:00',$f['fin_exclusivo'],...$p])->fetchAll();
    }
    public function resumenOperativo(array $f): array
    {
        $where=' WHERE COALESCE(j.salida_real,j.fecha_preparacion)>=? AND COALESCE(j.salida_real,j.fecha_preparacion)<?';$p=[$f['desde'].' 00:00:00',$f['fin_exclusivo']];
        foreach(['id_ruta','id_viaje','id_vehiculo','id_conductor']as$c){if(isset($f[$c])){$where.=" AND j.$c=?";$p[]=$f[$c];}}if(isset($f['estado_viaje'])){$where.=' AND j.estado=?';$p[]=$f['estado_viaje'];}
        $estados=$this->repo->consulta('SELECT j.estado,COUNT(*) AS cantidad FROM viaje j'.$where.' GROUP BY j.estado',$p)->fetchAll();$recursos=$this->repo->consulta("SELECT COUNT(DISTINCT j.id_vehiculo) AS vehiculos,COUNT(DISTINCT j.id_conductor) AS conductores,SUM(CASE WHEN j.estado='FINALIZADO' THEN TIMESTAMPDIFF(SECOND,j.salida_real,j.llegada_real) ELSE 0 END) AS duracion_total_segundos FROM viaje j".$where,$p)->fetch();return ['estados'=>$estados,'recursos'=>$recursos];
    }
}
