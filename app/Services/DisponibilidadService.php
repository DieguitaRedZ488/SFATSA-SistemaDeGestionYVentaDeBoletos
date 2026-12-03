<?php
declare(strict_types=1);
namespace SFATSA\Services;
use SFATSA\Repositories\{ViajeRepository,DisponibilidadRepository};
final class DisponibilidadService
{
    public function __construct(private readonly ViajeRepository $viajes,private readonly DisponibilidadRepository $ocupacion) {}
    /** Future sales must use this inside their transaction, before inserting any financial rows. */
    public function paraConfirmacion(mixed $id,mixed $origen,mixed $destino): array
    {
        $resultado=$this->consultar($id,$origen,$destino,true);
        if($resultado['viaje']['estado']!=='PREPARADO'||!$resultado['configurada']){throw new ErrorGestionSprint03([], 'Solo se permite confirmar lugares en un viaje preparado y configurado.',409);}
        return $resultado;
    }
    public function consultar(mixed $id,mixed $origen=null,mixed $destino=null,bool $bloquear=false): array
    {
        $viaje=$this->viajes->buscar(ServicioOperacion::id($id),$bloquear)??throw new ErrorGestionSprint03([], 'Viaje no encontrado.',404);
        return $this->paraViaje($viaje,$origen,$destino,$bloquear);
    }
    public function paraViaje(array $viaje,mixed $origen=null,mixed $destino=null,bool $bloquear=false): array
    {
        if(!$viaje['distribucion_historica']||!$viaje['recorrido_historico']){return ['configurada'=>false,'viaje'=>$viaje,'mensaje'=>'El viaje histórico no tiene una distribución física registrada.'];}
        $capacidad=(int)$viaje['capacidad_preparada'];
        $mapa=DistribucionAsientos::validar($viaje['distribucion_historica'],$capacidad);
        $recorrido=json_decode($viaje['recorrido_historico'],true,32,JSON_THROW_ON_ERROR);
        $puntos=$recorrido['puntos'];
        $origen=$origen===null||$origen===''?1:ServicioOperacion::id($origen);
        $destino=$destino===null||$destino===''?count($puntos):ServicioOperacion::id($destino);
        if($origen>=$destino||!isset($puntos[$origen-1],$puntos[$destino-1])||(($recorrido['servicio_codigo']??'')==='DIRECTO'&&($origen!==1||$destino!==count($puntos)))){throw new ErrorGestionSprint03([], 'Seleccione un origen y destino válidos, en ese orden.');}
        $boletos=$this->ocupacion->boletos((int)$viaje['id_viaje'],$bloquear);$ocupados=[];$segmentos=array_fill(1,count($puntos)-1,0);
        $asientos=array_column(array_filter($mapa,fn($c)=>$c['tipo']==='ASIENTO'),'numero');$porTramo=[];
        foreach($boletos as$b){
            $o=(int)$b['origen_orden'];$d=(int)$b['destino_orden'];$a=(int)$b['numero_asiento'];
            if($o<1||$d<=$o||$d>count($puntos)||!in_array($a,$asientos,true)){throw new ErrorGestionSprint03([], 'La ocupación requiere revisión administrativa.',409);}
            if($o<$destino&&$origen<$d){$ocupados[$a]=true;}
            foreach(range($o,$d-1)as$t){if(isset($porTramo[$t][$a])){throw new ErrorGestionSprint03([], 'Se detectó ocupación incompatible.',409);}$porTramo[$t][$a]=true;$segmentos[$t]++;}
        }
        $libres=array_values(array_filter($asientos,fn($a)=>!isset($ocupados[$a])));
        return ['configurada'=>true,'viaje'=>$viaje,'distribucion'=>$mapa,'recorrido'=>$recorrido,'puntos'=>$puntos,'origen'=>$origen,'destino'=>$destino,'capacidad'=>$capacidad,'ocupados'=>array_keys($ocupados),'disponibles'=>$libres,'segmentos'=>$segmentos,'boletos'=>count($boletos)];
    }
}
