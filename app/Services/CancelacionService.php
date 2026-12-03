<?php
declare(strict_types=1);
namespace SFATSA\Services;
use SFATSA\Repositories\{PdoVentaRepository,PdoDisponibilidadRepository,PdoGestionUsuarioRepository,PdoViajeRepository};

/** Scoped administrative authorization; never changes the cashier session. */
final class CancelacionService
{
    public function __construct(private readonly PdoVentaRepository $repo,private readonly RelojOperacion $reloj) {}
    private function ejecutar(int $actor,#[\SensitiveParameter] array $credenciales,\Closure $accion): mixed
    {
        $db=$this->repo->db;if($db->inTransaction()){throw new ErrorGestionSprint03([], 'Operación no disponible.',503);}
        try{
            $db->beginTransaction();(new PdoGestionUsuarioRepository($db))->bloquearAdministracion();
            $nombre=$credenciales['autorizador']??null;$clave=$credenciales['autorizacion_clave']??null;
            if(!is_string($nombre)||mb_strlen($nombre)>50||!is_string($clave)||strlen($clave)>72||mb_strlen($clave)<12||str_contains($clave,"\0")){throw new ErrorGestionSprint03([], 'La autorización administrativa no es válida.',403);}
            $id=$this->repo->consulta('SELECT id_usuario FROM usuario WHERE usuario=?',[$nombre])->fetchColumn();
            $ids=array_unique([$actor,(int)$id]);sort($ids,SORT_NUMERIC);$usuarios=[];
            foreach($ids as$i){$fila=$this->repo->consulta('SELECT * FROM usuario WHERE id_usuario=? FOR UPDATE',[$i])->fetch();if($fila){$fila['rol']=$this->repo->consulta('SELECT nombre FROM rol WHERE id_rol=?',[$fila['id_rol']])->fetchColumn();$usuarios[$i]=$fila;}}
            $u=$usuarios[$actor]??null;$admin=$usuarios[(int)$id]??null;
            $hash=$admin['hash_contrasena']??'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi';$coincide=password_verify($clave,$hash);unset($clave,$credenciales);
            if(!$u||(int)$u['activo']!==1||!in_array($u['rol'],['ADMINISTRADOR','CAJERO'],true)||!$coincide||!$admin||(int)$admin['activo']!==1||$admin['rol']!=='ADMINISTRADOR'){throw new ErrorGestionSprint03([], 'La autorización administrativa no es válida.',403);}
            $r=$accion($u,(int)$admin['id_usuario']);$db->commit();return $r;
        }catch(\Throwable $e){if($db->inTransaction()){$db->rollBack();}if($e instanceof ErrorGestionSprint03){throw $e;}RegistroSeguro::error('cancelacion_reembolso',$e);throw new ErrorGestionSprint03([], 'La operación no se confirmó. Consulte el estado antes de repetir.',409);}
    }
    private static function motivo(mixed $motivo): string {return DistribucionAsientos::texto($motivo,'motivo',255);}
    private function bloquearViajeVenta(string $folio): array
    {
        $ids=$this->repo->consulta('SELECT DISTINCT id_viaje FROM boleto WHERE folio_venta=?',[$folio])->fetchAll(\PDO::FETCH_COLUMN);
        if(count($ids)!==1){throw new ErrorGestionSprint03([], 'La venta no tiene un único viaje verificable.',409);}
        $j=$this->repo->consulta('SELECT * FROM viaje WHERE id_viaje=? FOR UPDATE',[$ids[0]])->fetch();
        if(!$j||$j['estado']!=='PREPARADO'){throw new ErrorGestionSprint03([], 'Solo se cancelan ventas de viajes preparados.',409);}return $j;
    }
    private function cancelarBloqueada(string $folio,array $actor,int $admin,string $motivo,int $viaje,?string $instante=null): void
    {
        $v=$this->repo->consulta('SELECT * FROM venta WHERE folio_venta=? FOR UPDATE',[$folio])->fetch();
        if(!$v||($actor['rol']==='CAJERO'&&(int)$v['id_cajero']!==(int)$actor['id_usuario'])){throw new ErrorGestionSprint03([], 'Venta no encontrada para su cuenta.',404);}
        if($v['estado']!=='PAGADA'){throw new ErrorGestionSprint03([], 'La venta ya fue cancelada o no está pagada.',409);}
        $p=$this->repo->consulta('SELECT * FROM pago WHERE folio_venta=? FOR UPDATE',[$folio])->fetch();
        $boletos=$this->repo->consulta('SELECT * FROM boleto WHERE folio_venta=? ORDER BY folio_boleto FOR UPDATE',[$folio])->fetchAll();
        $suma=0;foreach($boletos as$b){if((int)$b['id_viaje']!==$viaje||$b['estado']!=='EMITIDO'||$b['importe_historico']===null){throw new ErrorGestionSprint03([], 'La operación necesita revisión de integridad.',409);}$suma+=Dinero::centavos((string)$b['importe_historico']);}
        if(!$boletos||!$p||$p['importe']!==$v['importe_total']||Dinero::decimal($suma)!==$p['importe']){throw new ErrorGestionSprint03([], 'El pago y los boletos requieren revisión de integridad.',409);}
        $ahora=$instante??$this->reloj->ahora();if($ahora<$p['fecha_pago']){throw new ErrorGestionSprint03([], 'Revise el reloj de operación.',409);}
        $this->repo->consulta("UPDATE venta SET estado='CANCELADA',fecha_cancelacion=?,id_usuario_cancelacion=?,id_usuario_solicitud_cancelacion=?,motivo_cancelacion=? WHERE folio_venta=?",[$ahora,$admin,$actor['id_usuario'],$motivo,$folio]);
        foreach($boletos as$b){$this->repo->consulta("UPDATE boleto SET estado='CANCELADO' WHERE folio_boleto=?",[$b['folio_boleto']]);(new PdoDisponibilidadRepository($this->repo->db))->liberar($b['folio_boleto']);}
        // No reimbursement row yet: the full original payment is pending delivery.
    }
    public function cancelar(int $actor,mixed $folio,mixed $motivo,#[\SensitiveParameter] array $credenciales): void
    {
        $folio=ConsultaComercialService::folio($folio);$motivo=self::motivo($motivo);
        $this->ejecutar($actor,$credenciales,function($u,$admin)use($folio,$motivo){$j=$this->bloquearViajeVenta($folio);$this->cancelarBloqueada($folio,$u,$admin,$motivo,(int)$j['id_viaje']);});
    }
    public function reembolsar(int $actor,mixed $folio,array $datos,#[\SensitiveParameter] array $credenciales): void
    {
        if(array_diff(array_keys($datos),['id_metodo_pago','motivo','referencia','entregado'])!==[]){throw new ErrorGestionSprint03([], 'Datos de devolución no permitidos.');}
        $folio=ConsultaComercialService::folio($folio);$motivo=self::motivo($datos['motivo']??null);$metodo=ServicioOperacion::id($datos['id_metodo_pago']??null);
        if(($datos['entregado']??null)!=='1'){throw new ErrorGestionSprint03([], 'Confirme que la devolución ya fue entregada al cliente.');}
        $ref=$datos['referencia']??'';if(!is_string($ref)||preg_match('//u',$ref)!==1||mb_strlen($ref)>120||preg_match('/[\p{Cc}\p{Cf}]/u',$ref)){throw new ErrorGestionSprint03([], 'Referencia no válida.');}
        $this->ejecutar($actor,$credenciales,function($u,$admin)use($folio,$motivo,$metodo,$ref){
            $v=$this->repo->consulta('SELECT * FROM venta WHERE folio_venta=? FOR UPDATE',[$folio])->fetch();
            if(!$v||($u['rol']==='CAJERO'&&(int)$v['id_cajero']!==(int)$u['id_usuario'])){throw new ErrorGestionSprint03([], 'Venta no encontrada para su cuenta.',404);}
            if($v['estado']!=='CANCELADA'){throw new ErrorGestionSprint03([], 'Solo se devuelve una venta cancelada.',409);}
            if($this->repo->consulta('SELECT id_reembolso FROM reembolso WHERE folio_venta=? FOR UPDATE',[$folio])->fetch()){throw new ErrorGestionSprint03([], 'La devolución ya fue registrada.',409);}
            $p=$this->repo->consulta('SELECT * FROM pago WHERE folio_venta=? FOR UPDATE',[$folio])->fetch();$m=$this->repo->consulta("SELECT id_metodo_pago FROM metodo_pago WHERE id_metodo_pago=? AND activo=1 AND nombre IN ('EFECTIVO','TARJETA','TRANSFERENCIA') FOR UPDATE",[$metodo])->fetch();
            if(!$p||!$m||$p['importe']!==$v['importe_total']||Dinero::centavos((string)$p['importe'])<=0){throw new ErrorGestionSprint03([], 'Pago o método de devolución no válido.',409);}
            $ahora=$this->reloj->ahora();if($ahora<$v['fecha_cancelacion']||$ahora<$p['fecha_pago']){throw new ErrorGestionSprint03([], 'Revise el reloj de operación.',409);}
            $this->repo->consulta('INSERT INTO reembolso(folio_venta,importe,id_metodo_pago,fecha_reembolso,id_usuario,motivo,id_usuario_autorizacion,referencia) VALUES(?,?,?,?,?,?,?,?)',[$folio,$p['importe'],$metodo,$ahora,$u['id_usuario'],$motivo,$admin,trim($ref)===''?null:trim($ref)]);
        });
    }
    public function cancelarViaje(int $actor,mixed $id,mixed $motivo,string $huella,#[\SensitiveParameter] array $credenciales): void
    {
        $id=ServicioOperacion::id($id);$motivo=self::motivo($motivo);
        $this->ejecutar($actor,$credenciales,function($u,$admin)use($id,$motivo,$huella){
            if($u['rol']!=='ADMINISTRADOR'){throw new ErrorGestionSprint03([], 'Este procedimiento requiere sesión administrativa.',403);}
            $j=$this->repo->consulta('SELECT * FROM viaje WHERE id_viaje=? FOR UPDATE',[$id])->fetch();
            if(!$j||$j['estado']!=='PREPARADO'){throw new ErrorGestionSprint03([], 'Solo se cancela un viaje preparado.',409);}
            $ahora=$this->reloj->ahora();if(!$j['fecha_preparacion']||$ahora<$j['fecha_preparacion']){throw new ErrorGestionSprint03([], 'El reloj es anterior a la preparación del viaje.',409);}
            $ventas=$this->repo->ventasViaje($id,true);
            if(!hash_equals(ConsultaComercialService::huellaViaje($ventas),$huella)){throw new ErrorGestionSprint03([], 'Las ventas del viaje cambiaron. Revise nuevamente las afectadas.',409);}
            foreach($ventas as$v){if($v['estado']==='PAGADA'){$this->cancelarBloqueada($v['folio_venta'],$u,$admin,$motivo,$id,$ahora);}elseif($v['estado']!=='CANCELADA'){throw new ErrorGestionSprint03([], 'Hay operaciones pendientes de revisión.',409);}}
            if($this->repo->consulta("SELECT folio_boleto FROM boleto WHERE id_viaje=? AND estado='EMITIDO' LIMIT 1 FOR UPDATE",[$id])->fetch()){throw new ErrorGestionSprint03([], 'Persisten boletos activos; no se liberan los recursos.',409);}
            if(!(new PdoViajeRepository($this->repo->db))->cancelar($id,$ahora,$admin,$motivo)){throw new ErrorGestionSprint03([], 'El viaje cambió.',409);}
        });
    }
}
