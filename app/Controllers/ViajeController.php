<?php
declare(strict_types=1);
namespace SFATSA\Controllers;
use Closure;
use SFATSA\Http\{Respuesta,Vista};
use SFATSA\Models\UsuarioAutenticado;
use SFATSA\Security\SessionStore;
use SFATSA\Services\{ViajeService,CsrfService,AutorizacionService,ErrorGestionSprint03};
final class ViajeController extends OperacionController
{
    protected const MODULO='viajes';
    public function __construct(Closure $usuario,Closure $servicio,CsrfService $csrf,SessionStore $store,Vista $vista,AutorizacionService $autorizacion,private readonly ?Closure $disponibilidad=null){parent::__construct($usuario,$servicio,$csrf,$store,$vista,$autorizacion);}
    private function consultarViaje(UsuarioAutenticado $u,mixed $id): array
    {
        $v=($this->crearServicio)()->obtener($id);
        if($u->rol==='CAJERO'&&$v['estado']!=='PREPARADO'){throw new ErrorGestionSprint03([], 'El cajero solo puede consultar viajes preparados.',403);}return $v;
    }
    public function listar(array $consulta=[]): Respuesta
    {
        return $this->ejecutar(function($u)use($consulta){if($u->rol==='CAJERO'){$consulta['vista']='preparados';$consulta['estado']='PREPARADO';}return $this->vista('viajes/listado',$this->contexto($u)+($this->crearServicio)()->listar($consulta)+['exito'=>$this->flash()]);},true);
    }
    private function formulario(UsuarioAutenticado $u,array $datos=[],?ErrorGestionSprint03 $error=null): Respuesta
    {
        return $this->vista('viajes/preparar',$this->contexto($u)+['opciones'=>($this->crearServicio)()->opciones(),'valores'=>$this->valores($datos,ViajeService::CAMPOS),'error'=>$error?->getMessage()??'','errores'=>$error?->errores??[]],$error?->estado??200);
    }
    public function nuevo(array $consulta=[]): Respuesta {return $this->ejecutar(fn($u)=>$this->formulario($u));}
    public function preparar(array $datos,array $consulta=[]): Respuesta
    {
        return $this->ejecutar(function($u)use($datos){try{$entrada=$this->entrada($datos,ViajeService::CAMPOS,['confirmacion']);if(($datos['confirmacion']??null)!=='1'){throw new ErrorGestionSprint03([], 'Confirme la preparación.');}$id=($this->crearServicio)()->preparar($u->idUsuario,$entrada);}catch(ErrorGestionSprint03 $e){if(!in_array($e->estado,[409,422],true)){throw $e;}return $this->formulario($u,$datos,$e);}return $this->exito('Viaje #'.$id.' preparado. Recursos asignados.');});
    }
    public function detalle(array $consulta=[]): Respuesta
    {
        return $this->ejecutar(function($u)use($consulta){$v=$this->consultarViaje($u,$consulta['id']??null);$d=$this->disponibilidad===null?['configurada'=>false,'mensaje'=>'Consulta no disponible.']:($this->disponibilidad)()->paraViaje($v,$consulta['origen']??null,$consulta['destino']??null);return $this->vista('viajes/detalle',$this->contexto($u)+['viaje'=>$v,'disponibilidad'=>$d]);},true);
    }
    private function confirmar(array $consulta,string $accion): Respuesta
    {
        return $this->ejecutar(function($u)use($consulta,$accion){if($accion==='cancelar'&&$u->rol!=='ADMINISTRADOR'){throw new ErrorGestionSprint03([], 'La cancelación requiere administrador.',403);}$v=($this->crearServicio)()->obtener($consulta['id']??null);$esperado=$accion==='llegada'?'EN_CURSO':'PREPARADO';if($v['estado']!==$esperado){throw new ErrorGestionSprint03([], 'El estado del viaje no permite esta operación.',409);}return $this->vista('viajes/transicion',$this->contexto($u)+['viaje'=>$v,'accion'=>$accion]);});
    }
    public function confirmarSalida(array $consulta=[]): Respuesta {return $this->confirmar($consulta,'salida');}
    public function confirmarLlegada(array $consulta=[]): Respuesta {return $this->confirmar($consulta,'llegada');}
    public function confirmarCancelacion(array $consulta=[]): Respuesta {return $this->confirmar($consulta,'cancelar');}
    private function cambiar(array $datos,array $consulta,string $accion): Respuesta
    {
        return $this->ejecutar(function($u)use($datos,$consulta,$accion){$this->entrada($datos,[],['confirmacion','motivo']);if(($datos['confirmacion']??null)!=='1'){throw new ErrorGestionSprint03([], 'Confirme la operación.');}$s=($this->crearServicio)();$id=$consulta['id']??null;if($accion==='salida'){$s->salir($u->idUsuario,['id_viaje'=>$id]);}elseif($accion==='llegada'){$s->llegar($u->idUsuario,$id);}else{if($u->rol!=='ADMINISTRADOR'){throw new ErrorGestionSprint03([], 'La cancelación requiere administrador.',403);}$s->cancelar($u->idUsuario,$id,$datos['motivo']??null);}return $this->exito('Operación de viaje confirmada.');});
    }
    public function salir(array $datos,array $consulta=[]): Respuesta {return $this->cambiar($datos,$consulta,'salida');}
    public function llegar(array $datos,array $consulta=[]): Respuesta {return $this->cambiar($datos,$consulta,'llegada');}
    public function cancelar(array $datos,array $consulta=[]): Respuesta {return $this->cambiar($datos,$consulta,'cancelar');}
}
