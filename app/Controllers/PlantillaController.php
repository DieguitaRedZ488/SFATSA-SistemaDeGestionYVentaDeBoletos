<?php
declare(strict_types=1);
namespace SFATSA\Controllers;
use SFATSA\Http\Respuesta;
use SFATSA\Services\ErrorGestionSprint03;
final class PlantillaController extends OperacionController
{
    protected const MODULO='plantillas';
    public function listar(array $consulta=[]): Respuesta {return $this->ejecutar(fn($u)=>$this->vista('plantillas/listado',$this->contexto($u)+['plantillas'=>($this->crearServicio)()->listar(),'exito'=>$this->flash()]));}
    public function nuevo(array $consulta=[]): Respuesta
    {
        return $this->ejecutar(function($u)use($consulta){$v=isset($consulta['id'])?($this->crearServicio)()->obtener($consulta['id']):[];if($v){$v['id_base']=$v['id_plantilla'];}return $this->vista('plantillas/formulario',$this->contexto($u)+['valores'=>$v,'error'=>'']);});
    }
    public function registrar(array $datos,array $consulta=[]): Respuesta
    {
        return $this->ejecutar(function($u)use($datos){$entrada=$this->entrada($datos,['codigo','nombre','marca','modelo','capacidad','distribucion','demostrativa','id_base']);try{($this->crearServicio)()->registrar($u->idUsuario,$entrada);}catch(ErrorGestionSprint03 $e){if(!in_array($e->estado,[409,422],true)){throw $e;}return $this->vista('plantillas/formulario',$this->contexto($u)+['valores'=>$entrada,'error'=>$e->getMessage().' '.implode(' ',$e->errores)],$e->estado);}return $this->exito('Nueva versión de plantilla registrada.');});
    }
}
