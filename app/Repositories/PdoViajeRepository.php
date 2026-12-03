<?php
declare(strict_types=1);
namespace SFATSA\Repositories;

final class PdoViajeRepository extends PdoRepositorioHU04 implements ViajeSprint04Repository
{
    private const SELECT = 'SELECT v.*,COUNT(*) OVER() AS total_resultados,r.nombre AS ruta,t.nombre AS servicio,a.numero_economico,a.placa,CONCAT(c.nombres,\' \',c.apellidos) AS conductor,u.usuario AS usuario_salida,l.usuario AS usuario_llegada,p.usuario AS usuario_preparacion,x.usuario AS usuario_cancelacion FROM viaje v JOIN ruta r USING(id_ruta) JOIN tipo_servicio t ON t.id_tipo_servicio=v.id_tipo_servicio JOIN vehiculo a USING(id_vehiculo) LEFT JOIN conductor c USING(id_conductor) LEFT JOIN usuario u ON u.id_usuario=v.id_usuario_salida LEFT JOIN usuario l ON l.id_usuario=v.id_usuario_llegada LEFT JOIN usuario p ON p.id_usuario=v.id_usuario_preparacion LEFT JOIN usuario x ON x.id_usuario=v.id_usuario_cancelacion';
    public function listar(array $filtros): array
    {
        $sql = self::SELECT . ' WHERE 1=1'; $params = [];
        if(($filtros['vista']??'')==='curso'){$sql.=" AND v.estado='EN_CURSO'";}
        if(($filtros['vista']??'')==='preparados'){$sql.=" AND v.estado='PREPARADO'";}
        if(($filtros['vista']??'')==='cancelados'){$sql.=" AND v.estado='CANCELADO'";}
        if(($filtros['vista']??'')==='historial'){$sql.=" AND v.estado IN ('FINALIZADO','CANCELADO')";}
        if (isset($filtros['estado'])) { $sql .= ' AND v.estado=:estado'; $params['estado'] = $filtros['estado']; }
        if (isset($filtros['fecha'])) { $sql .= ' AND v.salida_real BETWEEN :desde AND :hasta'; $params += ['desde'=>$filtros['fecha'].' 00:00:00','hasta'=>$filtros['fecha'].' 23:59:59']; }
        if(isset($filtros['fecha_desde'])){$sql.=' AND COALESCE(v.salida_real,v.fecha_preparacion)>=:fecha_desde';$params['fecha_desde']=$filtros['fecha_desde'].' 00:00:00';}
        if(isset($filtros['fecha_hasta'])){$sql.=' AND COALESCE(v.salida_real,v.fecha_preparacion)<=:fecha_hasta';$params['fecha_hasta']=$filtros['fecha_hasta'].' 23:59:59';}
        foreach(['id_ruta','id_vehiculo','id_conductor'] as $campo){if(isset($filtros[$campo])){$sql.=" AND v.$campo=:$campo";$params[$campo]=$filtros[$campo];}}
        if(($filtros['q']??'')!==''){
            $patron='%'.str_replace(['!','%','_'],['!!','!%','!_'],$filtros['q']).'%';
            $sql.=" AND (r.nombre LIKE :q1 ESCAPE '!' OR a.numero_economico LIKE :q2 ESCAPE '!' OR a.placa LIKE :q3 ESCAPE '!' OR CONCAT(c.nombres,' ',c.apellidos) LIKE :q4 ESCAPE '!' OR CAST(v.id_viaje AS CHAR) LIKE :q5 ESCAPE '!')";
            foreach(range(1,5)as$i){$params['q'.$i]=$patron;}
        }
        $limite=20;$offset=(max(1,(int)($filtros['pagina']??1))-1)*$limite;
        return $this->consulta($sql . " ORDER BY (v.estado='PREPARADO') DESC,COALESCE(v.salida_real,v.fecha_preparacion) DESC,v.id_viaje DESC LIMIT $limite OFFSET $offset", $params)->fetchAll();
    }
    public function buscar(int $id, bool $bloquear = false): ?array
    {
        if ($bloquear) { $this->transaccion(); }
        // Bloqueo limitado a viaje; presentación y joins solo para lectura.
        $sql = $bloquear ? 'SELECT * FROM viaje v' : self::SELECT;
        $fila = $this->consulta($sql . ' WHERE v.id_viaje=:id' . ($bloquear ? ' FOR UPDATE' : ''), ['id'=>$id])->fetch();
        if($fila===false){return null;}unset($fila['total_resultados']);return $fila;
    }
    public function ocupado(string $recurso, int $id): bool
    {
        $this->transaccion();
        if (!in_array($recurso, ['id_vehiculo','id_conductor'], true)) { throw new \InvalidArgumentException('Recurso no permitido.'); }
        return $this->consulta("SELECT id_viaje FROM viaje WHERE $recurso=:id AND estado IN ('PREPARADO','EN_CURSO') LIMIT 1 FOR UPDATE", ['id'=>$id])->fetch() !== false;
    }
    public function insertar(array $datos): int
    {
        throw new \LogicException('Prepare el viaje antes de registrar su salida.');
    }
    public function preparar(array $datos): int
    {
        return $this->insertarId("INSERT INTO viaje(id_ruta,id_tipo_servicio,id_vehiculo,id_conductor,fecha_preparacion,id_usuario_preparacion,capacidad_preparada,distribucion_historica,recorrido_historico,estado) VALUES(:id_ruta,:id_tipo_servicio,:id_vehiculo,:id_conductor,:fecha_preparacion,:id_usuario_preparacion,:capacidad_preparada,:distribucion_historica,:recorrido_historico,'PREPARADO')",$datos);
    }
    public function confirmarSalida(int $id,string $fecha,int $actor): bool
    {
        return $this->mutar("UPDATE viaje SET estado='EN_CURSO',salida_real=:fecha,id_usuario_salida=:actor,capacidad_al_salir=capacidad_preparada WHERE id_viaje=:id AND estado='PREPARADO' AND salida_real IS NULL",compact('id','fecha','actor'))->rowCount()===1;
    }
    public function cancelar(int $id,string $fecha,int $actor,string $motivo): bool
    {
        return $this->mutar("UPDATE viaje SET estado='CANCELADO',fecha_cancelacion=:fecha,id_usuario_cancelacion=:actor,motivo_cancelacion=:motivo WHERE id_viaje=:id AND estado='PREPARADO'",compact('id','fecha','actor','motivo'))->rowCount()===1;
    }
    public function tieneBoletos(int $id): bool
    {
        $this->transaccion();return $this->consulta('SELECT folio_boleto FROM boleto WHERE id_viaje=:id LIMIT 1 FOR UPDATE',['id'=>$id])->fetch()!==false;
    }
    public function mantenimiento(int $vehiculo,string $fecha): bool
    {
        $this->transaccion();return $this->consulta('SELECT id_mantenimiento FROM mantenimiento WHERE id_vehiculo=:id AND fecha_inicio<=:f1 AND (fecha_fin IS NULL OR fecha_fin>=:f2) LIMIT 1 FOR UPDATE',['id'=>$vehiculo,'f1'=>$fecha,'f2'=>$fecha])->fetch()!==false;
    }
    public function filtros(): array
    {
        return ['rutas'=>$this->consulta('SELECT id_ruta,nombre FROM ruta ORDER BY nombre')->fetchAll(),'vehiculos'=>$this->consulta('SELECT id_vehiculo,numero_economico FROM vehiculo ORDER BY numero_economico')->fetchAll(),'conductores'=>$this->consulta("SELECT id_conductor,CONCAT(nombres,' ',apellidos) AS nombre FROM conductor ORDER BY apellidos,nombres")->fetchAll()];
    }
    public function finalizar(int $id, string $llegada, int $actor): bool
    {
        return $this->mutar("UPDATE viaje SET llegada_real=:llegada,id_usuario_llegada=:actor,estado='FINALIZADO' WHERE id_viaje=:id AND estado='EN_CURSO' AND llegada_real IS NULL AND id_usuario_llegada IS NULL", ['id'=>$id,'llegada'=>$llegada,'actor'=>$actor])->rowCount() === 1;
    }
}
