<?php
declare(strict_types=1);
namespace SFATSA\Services;
use SFATSA\Repositories\{ViajeRepository,ViajeSprint04Repository,CatalogoOperacionRepository,PlantillaRepository};

final class ViajeService extends ServicioOperacion
{
    public const CAMPOS=['id_ruta','id_tipo_servicio','id_vehiculo','id_conductor'];
    public function __construct(private readonly ViajeRepository $repository,CatalogoOperacionRepository $catalogos,OperacionSprint03Service $operaciones,RelojOperacion $reloj,private readonly ?PlantillaRepository $plantillas=null){parent::__construct($catalogos,$operaciones,$reloj);}
    private function sprint04(): ViajeSprint04Repository
    {
        return $this->repository instanceof ViajeSprint04Repository?$this->repository:throw new ErrorGestionSprint03([], 'El repositorio requiere Sprint IV.',503);
    }
    private function recursos(int $vehiculo,int $conductor): array
    {
        // Shared order: administration -> actor -> route/catalogues -> vehicle -> driver -> trip.
        $v=$this->catalogos->vehiculo($vehiculo,true);$c=$this->catalogos->conductor($conductor,true);
        if($v===null||$v['estado']!=='ACTIVO'){throw new ErrorGestionSprint03(['id_vehiculo'=>'Seleccione un vehículo activo.']);}
        if($c===null||(int)$c['activo']!==1){throw new ErrorGestionSprint03(['id_conductor'=>'Seleccione un conductor activo.']);}
        if($this->sprint04()->mantenimiento($vehiculo,$this->reloj->ahora())){throw new ErrorGestionSprint03(['id_vehiculo'=>'El vehículo tiene mantenimiento vigente.'], 'Recurso en mantenimiento.',409);}
        if((int)($v['configuracion_verificada']??0)!==1||!$v['id_plantilla']){throw new ErrorGestionSprint03(['id_vehiculo'=>'La configuración física del vehículo está pendiente de verificación.']);}
        $p=$this->plantillas?->buscar((int)$v['id_plantilla'],true);
        if($p===null||(int)$p['demostrativa']!==0||(int)$p['capacidad']!==(int)$v['capacidad']||mb_strtoupper($p['marca'])!==mb_strtoupper($v['marca'])||mb_strtoupper($p['modelo'])!==mb_strtoupper($v['modelo'])){throw new ErrorGestionSprint03(['id_vehiculo'=>'La plantilla no es compatible con el vehículo.']);}
        DistribucionAsientos::validar($p['distribucion'],(int)$v['capacidad']);
        return [$v,$p];
    }
    public function preparar(int $actor,array $entrada): int
    {
        $this->campos($entrada,self::CAMPOS);$datos=[];
        foreach(self::CAMPOS as$campo){if($campo==='id_tipo_servicio'&&($entrada[$campo]??'')===''){continue;}$datos[$campo]=self::id($entrada[$campo]??null);}
        return $this->operaciones->ejecutar($actor,'CHECADORA',function()use($datos,$actor){
            $ruta=$this->validarRuta($datos['id_ruta'],$datos['id_tipo_servicio']??null);$datos['id_tipo_servicio']=$ruta['id_tipo_servicio'];
            [$v,$p]=$this->recursos($datos['id_vehiculo'],$datos['id_conductor']);
            foreach(['id_vehiculo','id_conductor']as$campo){if($this->repository->ocupado($campo,$datos[$campo])){throw new ErrorGestionSprint03([$campo=>'El recurso ya está asignado a un viaje preparado o en curso.'], 'Recurso ocupado.',409);}}
            return $this->sprint04()->preparar($datos+['fecha_preparacion'=>$this->reloj->ahora(),'id_usuario_preparacion'=>$actor,'capacidad_preparada'=>(int)$v['capacidad'],'distribucion_historica'=>$p['distribucion'],'recorrido_historico'=>DistribucionAsientos::json($ruta['historico'])]);
        });
    }
    /** Confirm an existing prepared trip. Never creates an EN_CURSO row. */
    public function salir(int $actor,array $entrada): int
    {
        $this->campos($entrada,['id_viaje']);$id=self::id($entrada['id_viaje']??null);
        $this->operaciones->ejecutar($actor,'CHECADORA',function()use($id,$actor){
            // Read identity before locks, then verify it again after acquiring resource locks.
            $prev=$this->repository->buscar($id)??throw new ErrorGestionSprint03([], 'Viaje no encontrado.',404);
            $this->validarRuta((int)$prev['id_ruta'],(int)$prev['id_tipo_servicio']);
            [$v,$p]=$this->recursos((int)$prev['id_vehiculo'],(int)$prev['id_conductor']);
            $viaje=$this->repository->buscar($id,true)??throw new ErrorGestionSprint03([], 'Viaje no encontrado.',404);
            if($viaje['estado']!=='PREPARADO'){throw new ErrorGestionSprint03([], 'Solo un viaje preparado puede registrar salida.',409);}
            if((int)$viaje['id_vehiculo']!==(int)$prev['id_vehiculo']||(int)$viaje['id_conductor']!==(int)$prev['id_conductor']||(int)$viaje['capacidad_preparada']!==(int)$v['capacidad']||$viaje['distribucion_historica']!==$p['distribucion']){throw new ErrorGestionSprint03([], 'Los recursos cambiaron. Revise el viaje.',409);}
            $ahora=$this->reloj->ahora();if($ahora<$viaje['fecha_preparacion']){throw new ErrorGestionSprint03([], 'El reloj es anterior a la preparación.',409);}
            if(!$this->sprint04()->confirmarSalida($id,$ahora,$actor)){throw new ErrorGestionSprint03([], 'El viaje cambió.',409);}
        });return $id;
    }
    public function obtener(mixed $id): array
    {
        return $this->leer(function()use($id){$fila=$this->repository->buscar(self::id($id))??throw new ErrorGestionSprint03([], 'No se encontró el viaje.',404);return self::historico($fila);});
    }
    public static function historico(array $fila): array
    {
        if(!empty($fila['recorrido_historico'])){$h=json_decode($fila['recorrido_historico'],true,32,JSON_THROW_ON_ERROR);$fila['ruta']=$h['ruta'];$fila['servicio']=$h['servicio_nombre'];}
        return $fila;
    }
    public function llegar(int $actor,mixed $id): void
    {
        $id=self::id($id);$this->operaciones->ejecutar($actor,'CHECADORA',function()use($id,$actor){
            $v=$this->repository->buscar($id,true)??throw new ErrorGestionSprint03([], 'Viaje no encontrado.',404);
            if($v['estado']!=='EN_CURSO'||$v['llegada_real']!==null){throw new ErrorGestionSprint03([], 'El viaje no está en curso o ya finalizó.',409);}
            $ahora=$this->reloj->ahora();if($ahora<$v['salida_real']){throw new ErrorGestionSprint03([], 'La hora del servidor es anterior a la salida.',409);}
            if(!$this->repository->finalizar($id,$ahora,$actor)){throw new ErrorGestionSprint03([], 'El viaje cambió.',409);}
        });
    }
    public function cancelar(int $actor,mixed $id,mixed $motivo): void
    {
        $id=self::id($id);$motivo=DistribucionAsientos::texto($motivo,'motivo',255);
        $this->operaciones->ejecutar($actor,'ADMINISTRADOR',function()use($id,$motivo,$actor){
            $v=$this->repository->buscar($id,true)??throw new ErrorGestionSprint03([], 'Viaje no encontrado.',404);
            if($v['estado']!=='PREPARADO'){throw new ErrorGestionSprint03([], 'Solo se puede cancelar un viaje preparado.',409);}
            if($this->sprint04()->tieneBoletos($id)){throw new ErrorGestionSprint03([], 'El viaje tiene boletos. Requiere el procedimiento comercial de cancelación.',409);}
            if(!$this->sprint04()->cancelar($id,$this->reloj->ahora(),$actor,$motivo)){throw new ErrorGestionSprint03([], 'El viaje cambió.',409);}
        });
    }
    public function listar(array $consulta=[]): array
    {
        $vista=$consulta['vista']??'preparados';if(!in_array($vista,['preparados','curso','historial','cancelados','todos'],true)){throw new ErrorGestionSprint03([], 'Vista no válida.',400);}
        $filtros=['vista'=>$vista];
        if(($consulta['estado']??'')!==''){if(!in_array($consulta['estado'],['PREPARADO','EN_CURSO','FINALIZADO','CANCELADO'],true)){throw new ErrorGestionSprint03([], 'Estado no válido.',400);}$filtros['estado']=$consulta['estado'];}
        foreach(['id_ruta','id_vehiculo','id_conductor']as$c){if(($consulta[$c]??'')!==''){$filtros[$c]=self::id($consulta[$c]);}}
        foreach(['fecha_desde','fecha_hasta']as$c){if(($consulta[$c]??'')!==''){$filtros[$c]=RelojOperacion::fecha($consulta[$c],$c);}}
        if(isset($filtros['fecha_desde'],$filtros['fecha_hasta'])&&$filtros['fecha_hasta']<$filtros['fecha_desde']){throw new ErrorGestionSprint03([], 'Periodo invertido.');}
        $filtros['q']=self::busqueda($consulta['q']??'');$filtros['pagina']=self::pagina($consulta['pagina']??1);
        return $this->leer(function()use($filtros){$r=$this->paginar(fn($f)=>$this->repository->listar($f),$filtros,'viajes');$r['viajes']=array_map(self::historico(...),$r['viajes']);return $r+['catalogos'=>$this->sprint04()->filtros()];});
    }
}
