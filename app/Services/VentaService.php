<?php
declare(strict_types=1);
namespace SFATSA\Services;
use SFATSA\Repositories\{PdoVentaRepository,PdoViajeRepository,PdoDisponibilidadRepository};

final class VentaService
{
    public const CAMPOS=['id_viaje','origen','destino','asientos','id_metodo_pago','recibido','referencia'];
    private readonly DisponibilidadService $disponibilidad;
    public function __construct(private readonly PdoVentaRepository $ventas,private readonly RelojOperacion $reloj)
    {
        $this->disponibilidad=new DisponibilidadService(new PdoViajeRepository($ventas->db),new PdoDisponibilidadRepository($ventas->db));
    }
    public function preparados(int $pagina=1): array {return array_map(ViajeService::historico(...),(new PdoViajeRepository($this->ventas->db))->listar(['vista'=>'preparados','pagina'=>$pagina]));}
    public function metodos(): array {return $this->ventas->metodos();}
    public function recientes(int $actor): array {return $this->ventas->recientes($actor);}
    public function oferta(mixed $viaje,mixed $origen=null,mixed $destino=null,bool $exigirTarifa=true): array
    {
        $d=$this->disponibilidad->consultar($viaje,$origen,$destino);
        if(!$d['configurada']||$d['viaje']['estado']!=='PREPARADO'){throw new ErrorGestionSprint03([], 'Solo se vende para viajes preparados con asientos verificados.',409);}
        try{$tarifa=$this->tarifa($d,false);return $d+['tarifa'=>$tarifa];}
        catch(ErrorGestionSprint03 $e){if($exigirTarifa){throw $e;}return $d+['tarifa'=>null,'aviso_tarifa'=>$e->getMessage()];}
    }
    private function tarifa(array $d,bool $bloquear): array
    {
        $t=$this->ventas->tarifa($d,$this->reloj->ahora(),$bloquear);
        if(count($t)!==1||Dinero::centavos((string)$t[0]['importe'])<=0){throw new ErrorGestionSprint03([], 'No existe una tarifa vigente única para este trayecto. Solicite revisión administrativa.',409);}
        return $t[0];
    }
    private function entrada(array $e): array
    {
        if(array_diff(array_keys($e),self::CAMPOS)!==[]){throw new ErrorGestionSprint03([], 'El formulario contiene campos no permitidos.');}
        $v=[];foreach(['id_viaje','origen','destino','id_metodo_pago']as$c){$v[$c]=ServicioOperacion::id($e[$c]??null);}
        $asientos=$e['asientos']??null;if(!is_array($asientos)||count($asientos)<1||count($asientos)>30){throw new ErrorGestionSprint03([], 'Seleccione entre uno y treinta asientos.');}
        $v['asientos']=array_map(ServicioOperacion::id(...),array_values($asientos));sort($v['asientos'],SORT_NUMERIC);
        if(count(array_unique($v['asientos']))!==count($v['asientos'])){throw new ErrorGestionSprint03([], 'No repita asientos.');}
        $v['recibido']=$e['recibido']??'';if(!is_string($v['recibido'])){throw new ErrorGestionSprint03([], 'Importe recibido inválido.');}
        $ref=$e['referencia']??'';if(!is_string($ref)||preg_match('//u',$ref)!==1||mb_strlen($ref)>120||preg_match('/[\x00-\x1f\x7f]/',$ref)){throw new ErrorGestionSprint03([], 'Referencia inválida.');}$v['referencia']=trim($ref);return $v;
    }
    private function pago(array $e,int $total,bool $bloquear=false): array
    {
        $m=$this->ventas->consulta('SELECT * FROM metodo_pago WHERE id_metodo_pago=?'.($bloquear?' FOR UPDATE':''),[$e['id_metodo_pago']])->fetch();
        if(!$m||(int)$m['activo']!==1||!in_array($m['nombre'],['EFECTIVO','TARJETA','TRANSFERENCIA'],true)){throw new ErrorGestionSprint03([], 'Seleccione un método de pago habilitado.');}
        $recibido=$m['nombre']==='EFECTIVO'?Dinero::centavos($e['recibido']):$total;
        if($m['nombre']!=='EFECTIVO'&&$e['recibido']!==''){throw new ErrorGestionSprint03([], 'El importe recibido solo se captura para efectivo.');}
        if($recibido<$total){throw new ErrorGestionSprint03([], 'El importe recibido es insuficiente.');}
        return ['metodo'=>$m['nombre'],'recibido'=>Dinero::decimal($recibido),'cambio'=>Dinero::decimal($recibido-$total)];
    }
    public function revisar(array $entrada): array
    {
        $e=$this->entrada($entrada);$d=$this->oferta($e['id_viaje'],$e['origen'],$e['destino']);$this->asientos($e,$d);
        $total=Dinero::centavos((string)$d['tarifa']['importe'])*count($e['asientos']);
        return ['entrada'=>$e,'oferta'=>$d,'importe_total'=>Dinero::decimal($total),'pago'=>$this->pago($e,$total),'tarifa_id'=>(int)$d['tarifa']['id_tarifa'],'precio'=>(string)$d['tarifa']['importe']];
    }
    private function asientos(array $e,array $d): void
    {
        if(array_diff($e['asientos'],$d['disponibles'])!==[]){throw new ErrorGestionSprint03([], 'Algún asiento no existe o ya está ocupado. Consulte nuevamente.',409);}
    }
    /** Trusted review is stored in the session, never accepted as posted prices. */
    public function confirmar(int $actor,array $revision,string $clave): array
    {
        if(!preg_match('/\A[a-f0-9]{64}\z/',$clave)){throw new ErrorGestionSprint03([], 'Confirmación inválida.');}
        $e=$this->entrada($revision['entrada']??[]);$huella=hash('sha256',json_encode([$e,$revision['tarifa_id']??null,$revision['precio']??null],JSON_THROW_ON_ERROR));$db=$this->ventas->db;
        if($db->inTransaction()){throw new ErrorGestionSprint03([], 'Operación no disponible.',503);}
        try{
            if(is_file(dirname(__DIR__,2).'/database/.sprint04-maintenance')){throw new ErrorGestionSprint03([], 'Mantenimiento en curso.',503);}
            $db->beginTransaction();
            // Only the actor row, not the shared CAJERO/ADMINISTRADOR role row.
            $u=$this->ventas->consulta('SELECT * FROM usuario WHERE id_usuario=? FOR UPDATE',[$actor])->fetch();
            if(is_file(dirname(__DIR__,2).'/database/.sprint04-maintenance')){throw new ErrorGestionSprint03([], 'Mantenimiento en curso.',503);}
            $rol=$u?$this->ventas->consulta('SELECT nombre FROM rol WHERE id_rol=?',[$u['id_rol']])->fetchColumn():null;
            if(!$u||(int)$u['activo']!==1||$rol!=='CAJERO'){throw new ErrorGestionSprint03([], 'Su cuenta no permite confirmar ventas.',403);}
            $anterior=$this->ventas->solicitud($actor,$clave);
            if($anterior){if(!hash_equals($anterior['solicitud_huella'],$huella)){throw new ErrorGestionSprint03([], 'Esta confirmación pertenece a otra operación.',409);}$db->commit();return $this->detalle($anterior['folio_venta'],$actor);}
            // Fare before trip/tickets: tariff administration also locks fare before tickets.
            $prev=$this->disponibilidad->consultar($e['id_viaje'],$e['origen'],$e['destino']);
            if(!$prev['configurada']){throw new ErrorGestionSprint03([], 'Configuración pendiente.',409);}
            $tarifa=$this->tarifa($prev,true);
            $d=$this->disponibilidad->paraConfirmacion($e['id_viaje'],$e['origen'],$e['destino']);$this->asientos($e,$d);
            // Recheck time after waiting for the departure/trip lock.
            $actual=$this->tarifa($d,true);
            if((int)$actual['id_tarifa']!==($revision['tarifa_id']??null)||(string)$actual['importe']!==($revision['precio']??null)||(int)$actual['id_tarifa']!==(int)$tarifa['id_tarifa']){throw new ErrorGestionSprint03([], 'La tarifa cambió. Revise una nueva operación.',409);}
            $total=Dinero::centavos((string)$actual['importe'])*count($e['asientos']);$p=$this->pago($e,$total,true);$importe=Dinero::decimal($total);$ahora=$this->reloj->ahora();
            if($ahora<$d['viaje']['fecha_preparacion']){throw new ErrorGestionSprint03([], 'Revise el reloj de operación.',409);}
            $folio='V-'.strtoupper(bin2hex(random_bytes(16)));$cajero=$u['nombres'].' '.$u['apellidos'];
            $this->ventas->consulta("INSERT INTO venta(folio_venta,id_cajero,id_metodo_pago,fecha_venta,importe_total,estado,solicitud_clave,solicitud_huella,cajero_historico) VALUES(?,?,?,?,?,'PAGADA',?,?,?)",[$folio,$actor,$e['id_metodo_pago'],$ahora,$importe,$clave,$huella,$cajero]);
            $this->ventas->consulta('INSERT INTO pago(folio_venta,id_metodo_pago,id_cajero,fecha_pago,importe,recibido,cambio,referencia) VALUES(?,?,?,?,?,?,?,?)',[$folio,$e['id_metodo_pago'],$actor,$ahora,$importe,$p['recibido'],$p['cambio'],$e['referencia']===''?null:$e['referencia']]);
            $vehiculo=$this->ventas->consulta('SELECT numero_economico,placa FROM vehiculo WHERE id_vehiculo=?',[$d['viaje']['id_vehiculo']])->fetch();
            foreach($e['asientos']as$a){
                $boleto='B-'.strtoupper(bin2hex(random_bytes(16)));$publico=bin2hex(random_bytes(32));
                $historico=['ruta'=>$d['recorrido']['ruta'],'servicio'=>$d['recorrido']['servicio_nombre'],'origen'=>$d['puntos'][$e['origen']-1]['nombre'],'destino'=>$d['puntos'][$e['destino']-1]['nombre'],'vehiculo'=>$vehiculo['numero_economico'],'placa'=>$vehiculo['placa'],'cajero'=>$cajero];
                $this->ventas->consulta('INSERT INTO boleto(folio_boleto,folio_venta,id_viaje,id_tarifa,numero_asiento,origen_orden,destino_orden,importe_historico,fecha_emision,identificador_publico,datos_emision) VALUES(?,?,?,?,?,?,?,?,?,?,?)',[$boleto,$folio,$e['id_viaje'],$actual['id_tarifa'],$a,$e['origen'],$e['destino'],$actual['importe'],$ahora,$publico,json_encode($historico,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
                (new PdoDisponibilidadRepository($db))->ocupar($boleto,$e['id_viaje'],$a,$e['origen'],$e['destino']);
            }
            $db->commit();return $this->detalle($folio,$actor);
        }catch(\Throwable $ex){
            if($db->inTransaction()){$db->rollBack();}
            if($ex instanceof ErrorGestionSprint03){throw $ex;}RegistroSeguro::error('venta_no_confirmada',$ex);
            throw new ErrorGestionSprint03([], 'No se pudo confirmar. Consulte sus ventas antes de repetir; puede reenviar la misma confirmación.',409);
        }
    }
    public function detalle(string $folio,int $actor): array {return $this->ventas->detalle($folio,$actor)??throw new ErrorGestionSprint03([], 'Venta no encontrada para su cuenta.',404);}
    public function buscar(mixed $folio,int $actor): array
    {
        if(!is_string($folio)||!preg_match('/\A[VB]-[A-F0-9]{32}\z/',$folio)){throw new ErrorGestionSprint03([], 'Ingrese un folio completo de venta o boleto.',422);}
        return $this->ventas->buscar($folio,$actor)??throw new ErrorGestionSprint03([], 'Venta no encontrada para su cuenta.',404);
    }
    public function verificar(mixed $token): ?array
    {
        if(!is_string($token)||!preg_match('/\A[a-f0-9]{64}\z/',$token)){return null;}
        $b=$this->ventas->verificar($token);if(!$b){return null;}
        $h=json_decode($b['datos_emision']??'{}',true,32,JSON_THROW_ON_ERROR);
        $estado=$b['estado']==='CANCELADO'||$b['estado_venta']!=='PAGADA'||$b['estado_viaje']==='CANCELADO'?'CANCELADO':match($b['estado_viaje']){'FINALIZADO'=>'FINALIZADO','EN_CURSO'=>'EN_CURSO',default=>'ACTIVO'};
        return ['folio'=>$b['folio_boleto'],'viaje'=>$b['id_viaje'],'asiento'=>$b['numero_asiento'],'ruta'=>$h['ruta']??'','servicio'=>$h['servicio']??'','origen'=>$h['origen']??'','destino'=>$h['destino']??'','valido'=>$estado==='ACTIVO','estado_publico'=>$estado];
    }
}
