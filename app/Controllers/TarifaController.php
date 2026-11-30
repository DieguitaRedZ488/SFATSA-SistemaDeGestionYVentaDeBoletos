<?php
declare(strict_types=1);
namespace SFATSA\Controllers;

use SFATSA\Http\Respuesta;
use SFATSA\Models\UsuarioAutenticado;
use SFATSA\Services\{TarifaService,ErrorGestionSprint03,ServicioOperacion};

final class TarifaController extends OperacionController
{
    protected const MODULO='tarifas';
    private function formulario(UsuarioAutenticado $u,array $datos=[],?int $id=null,mixed $version='',?ErrorGestionSprint03 $error=null,bool $individual=false): Respuesta
    {
        if($error!==null&&!in_array($error->estado,[409,422],true)){return $this->mensaje($error->getMessage(),$error->estado);}
        $servicio=($this->crearServicio)();$opciones=$servicio->opciones();$hoy=$opciones['hoy'];
        $minimo=$hoy;
        if($id!==null){$original=$servicio->obtener($id);$minimo=min($hoy,$original['fecha_inicial']);}
        if($id===null&&$error===null&&!array_key_exists('fecha_inicial',$datos)){$datos['fecha_inicial']=$hoy;}
        $configuracion=null;if($id===null&&($datos['id_ruta']??'')!==''){try{$configuracion=$servicio->trayectos($datos['id_ruta']);}catch(ErrorGestionSprint03){}}
        return $this->vista($id===null&&!$individual?'tarifas/registro-multiple':'tarifas/formulario',$this->contexto($u)+['opciones'=>$opciones,'configuracion'=>$configuracion,'seleccionados'=>is_array($datos['trayectos']??null)?array_slice($datos['trayectos'],0,10):[],'hoy'=>$hoy,'fechaInicialMinima'=>$minimo,'valores'=>$this->valores($datos,TarifaService::CAMPOS),'id'=>$id,'version'=>is_string($version)?$version:'','error'=>$error?->getMessage()??'','errores'=>$error?->errores??[]],$error?->estado??200);
    }
    public function listar(array $consulta=[]): Respuesta {return $this->ejecutar(fn($u)=>$this->vista('tarifas/listado',$this->contexto($u)+($this->crearServicio)()->listar($consulta)+['opciones'=>($this->crearServicio)()->opciones(),'exito'=>$this->flash()]));}
    public function nuevo(array $consulta=[]): Respuesta {return $this->ejecutar(fn($u)=>$this->formulario($u,isset($consulta['id_ruta'])?['id_ruta'=>$consulta['id_ruta']]:[],individual:($consulta['individual']??'')==='1'));}
    public function trayectos(array $consulta=[]): Respuesta {return $this->ejecutar(fn($u)=>new Respuesta(json_encode(($this->crearServicio)()->trayectos($consulta['id_ruta']??null),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),200,['Content-Type'=>'application/json; charset=UTF-8']));}
    public function editar(array $consulta=[]): Respuesta {return $this->ejecutar(function($u)use($consulta){$f=($this->crearServicio)()->obtener($consulta['id']??null);return $this->formulario($u,$f,(int)$f['id_tarifa'],$f['version']);});}
    public function registrar(array $datos,array $consulta=[]): Respuesta
    {
        return $this->ejecutar(function($u)use($datos){try{$e=$this->entrada($datos,TarifaService::CAMPOS,['trayectos']);if(array_key_exists('trayectos',$datos)){($this->crearServicio)()->registrarLote($u->idUsuario,array_intersect_key($datos,array_flip(['id_ruta','id_tipo_servicio','fecha_inicial','fecha_final','trayectos'])));}else{($this->crearServicio)()->registrar($u->idUsuario,$e);}}catch(ErrorGestionSprint03 $e){return $this->formulario($u,$datos,error:$e);}return $this->exito('Tarifas registradas correctamente.');});
    }
    public function modificar(array $datos,array $consulta=[]): Respuesta
    {
        return $this->ejecutar(function($u)use($datos,$consulta){$id=ServicioOperacion::id($consulta['id']??null);try{$e=$this->entrada($datos,TarifaService::CAMPOS,['version']);($this->crearServicio)()->modificar($u->idUsuario,$id,$e,$datos['version']??null);}catch(ErrorGestionSprint03 $e){return $this->formulario($u,$datos,$id,$datos['version']??'',$e);}return $this->exito('Tarifa actualizada correctamente.');});
    }
    public function confirmarEliminacion(array $consulta=[]): Respuesta
    {
        return $this->ejecutar(function($u)use($consulta){$tarifa=($this->crearServicio)()->obtener($consulta['id']??null);return $this->vista('tarifas/eliminar',$this->contexto($u)+['tarifa'=>$tarifa]);});
    }
    public function eliminar(array $datos,array $consulta=[]): Respuesta
    {
        return $this->ejecutar(function($u)use($datos,$consulta){$this->entrada($datos,[],['version','confirmacion']);if(($datos['confirmacion']??null)!=='1'){throw new ErrorGestionSprint03(['confirmacion'=>'Confirme la eliminación de la tarifa.']);}($this->crearServicio)()->eliminar($u->idUsuario,$consulta['id']??null,$datos['version']??null);return $this->exito('Tarifa eliminada correctamente.');});
    }
}
