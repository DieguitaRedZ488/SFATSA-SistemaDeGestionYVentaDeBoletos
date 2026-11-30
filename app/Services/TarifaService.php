<?php
declare(strict_types=1);
namespace SFATSA\Services;

use SFATSA\Repositories\{TarifaRepository,CatalogoOperacionRepository};

final class TarifaService extends ServicioOperacion
{
    public const CAMPOS=['id_ruta','id_tipo_servicio','id_origen_ruta_parada','id_destino_ruta_parada','importe','fecha_inicial','fecha_final'];
    public function __construct(private readonly TarifaRepository $repository,CatalogoOperacionRepository $catalogos,OperacionSprint03Service $operaciones,RelojOperacion $reloj) { parent::__construct($catalogos,$operaciones,$reloj); }
    private function validar(array $datos): array
    {
        $this->campos($datos,self::CAMPOS); $validos=[];
        foreach (array_slice(self::CAMPOS,0,4) as $campo) { if($campo==='id_tipo_servicio'&&(!array_key_exists($campo,$datos)||$datos[$campo]==='')){continue;} try { $validos[$campo]=self::id($datos[$campo]??null); } catch(ErrorGestionSprint03) { throw new ErrorGestionSprint03([$campo=>'Seleccione una opción válida.']); } }
        $importe=$datos['importe']??null;
        if (!is_string($importe) || preg_match('/\A(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?\z/',$importe)!==1) { throw new ErrorGestionSprint03(['importe'=>'Introduzca de 0.01 a 99999999.99 MXN, con máximo dos decimales.']); }
        [$entero,$decimal]=array_pad(explode('.',$importe),2,''); $importe=$entero.'.'.str_pad($decimal,2,'0');
        if ($importe==='0.00') { throw new ErrorGestionSprint03(['importe'=>'El importe debe ser mayor que cero.']); }
        $desde=RelojOperacion::fecha($datos['fecha_inicial']??null,'fecha_inicial'); $hasta=RelojOperacion::fecha($datos['fecha_final']??null,'fecha_final');
        if ($hasta<$desde) { throw new ErrorGestionSprint03(['fecha_final'=>'La fecha final no puede ser anterior a la inicial.']); }
        return $validos+['importe'=>$importe,'vigente_desde'=>$desde.' 00:00:00','vigente_hasta'=>$hasta.' 23:59:59'];
    }
    private function referencias(array $datos): array
    {
        $ruta=$this->validarRuta($datos['id_ruta'],$datos['id_tipo_servicio']??null);
        $datos['id_tipo_servicio']=$ruta['id_tipo_servicio'];
        $puntos=array_column($ruta['puntos'],null,'id_ruta_parada');
        $o=$puntos[$datos['id_origen_ruta_parada']]??null; $d=$puntos[$datos['id_destino_ruta_parada']]??null;
        if ($o===null || $d===null || (int)$o['activo']!==1 || (int)$d['activo']!==1 || (int)$o['orden']>=(int)$d['orden']) {
            throw new ErrorGestionSprint03(['id_destino_ruta_parada'=>'Seleccione dos paradas habilitadas de la misma ruta, con origen anterior al destino.']);
        }
        return $datos;
    }
    private function vigenciaOperativa(array $datos,?array $anterior=null): array
    {
        $hoy=substr($this->reloj->ahora(),0,10);
        $inicio=substr($datos['vigente_desde'],0,10);
        // Una tarifa histórica sin boletos conserva su inicio original; no puede
        // trasladarse a otro inicio pasado ni cambiar de trayecto retroactivamente.
        if($inicio<$hoy&&($anterior===null||$inicio!==substr($anterior['vigente_desde'],0,10))){
            throw new ErrorGestionSprint03(['fecha_inicial'=>'La fecha inicial de una nueva vigencia debe ser hoy o posterior.']);
        }
        if($inicio<$hoy&&$anterior!==null){
            foreach(['id_ruta','id_tipo_servicio','id_origen_ruta_parada','id_destino_ruta_parada']as$campo){
                if((int)$datos[$campo]!== (int)$anterior[$campo]){throw new ErrorGestionSprint03(['fecha_inicial'=>'Para otro trayecto registre una tarifa con vigencia actual o futura.']);}
            }
            $datos['vigente_desde']=$anterior['vigente_desde'];
        }
        return $datos;
    }
    public function registrar(int $actor,array $entrada): int
    {
        $datos=$this->validar($entrada);
        return $this->operaciones->ejecutar($actor,'ADMINISTRADOR',function()use($datos):int { $datos=$this->vigenciaOperativa($this->referencias($datos)); if($this->repository->solapa($datos)){throw new ErrorGestionSprint03([], 'Ya existe una tarifa con vigencia superpuesta para este servicio y trayecto.',409);} return $this->repository->insertar($datos); });
    }
    public function trayectos(mixed $id): array
    {
        $id=self::id($id);$opciones=$this->opciones();
        $ruta=null;foreach($opciones['rutas']as$f){if((int)$f['id_ruta']===$id){$ruta=$f;break;}}
        if($ruta===null){throw new ErrorGestionSprint03([], 'Seleccione una ruta habilitada con recorrido válido.',422);}
        $puntos=array_values(array_filter($opciones['puntos'],static fn($p)=>(int)$p['id_ruta']===$id));
        usort($puntos,static fn($a,$b)=>(int)$a['orden']<=>(int)$b['orden']);
        $existentes=[];$pagina=1;
        do{$filas=$this->leer(fn()=>$this->repository->listar(['id_ruta'=>$id,'pagina'=>$pagina]));foreach($filas as$f){$clave=$f['id_origen_ruta_parada'].'-'.$f['id_destino_ruta_parada'];$existentes[$clave][]=['importe'=>$f['importe'],'desde'=>$f['vigente_desde'],'hasta'=>$f['vigente_hasta'],'activa'=>(int)$f['activa']];}$total=(int)($filas[0]['total_resultados']??count($filas));$pagina++;}while(($pagina-1)*20<$total&&$filas!==[]);
        $tramos=[];foreach($puntos as$i=>$o){foreach(array_slice($puntos,$i+1)as$d){$clave=$o['id_ruta_parada'].'-'.$d['id_ruta_parada'];$tramos[]=['origen'=>(int)$o['id_ruta_parada'],'destino'=>(int)$d['id_ruta_parada'],'nombre_origen'=>$o['nombre'],'nombre_destino'=>$d['nombre'],'existentes'=>$existentes[$clave]??[]];}}
        return ['id_ruta'=>$id,'id_tipo_servicio'=>(int)$ruta['id_tipo_servicio'],'servicio'=>$ruta['servicio'],'trayectos'=>$tramos];
    }
    public function registrarLote(int $actor,array $entrada): array
    {
        $this->campos($entrada,['id_ruta','id_tipo_servicio','fecha_inicial','fecha_final','trayectos']);
        $tramos=$entrada['trayectos']??null;
        if(!is_array($tramos)||$tramos===[]||count($tramos)>10){throw new ErrorGestionSprint03([], 'Seleccione entre uno y diez trayectos con su importe.');}
        $datos=[];$vistos=[];
        foreach($tramos as$n=>$tramo){
            if(!is_array($tramo)){throw new ErrorGestionSprint03([], 'Los datos del trayecto no son válidos.');}
            $this->campos($tramo,['id_origen_ruta_parada','id_destino_ruta_parada','importe']);
            try{$fila=$this->validar(array_diff_key($entrada,['trayectos'=>true])+$tramo);}catch(ErrorGestionSprint03 $e){throw new ErrorGestionSprint03($e->errores,'Trayecto '.(count($datos)+1).': '.$e->getMessage(),$e->estado);}
            $clave=$fila['id_origen_ruta_parada'].'-'.$fila['id_destino_ruta_parada'];
            if(isset($vistos[$clave])){throw new ErrorGestionSprint03([], 'El mismo trayecto está seleccionado más de una vez.',409);}$vistos[$clave]=true;$datos[]=$fila;
        }
        return $this->operaciones->ejecutar($actor,'ADMINISTRADOR',function()use($datos):array{
            $validados=[];
            foreach($datos as$fila){
                $etiqueta='#'.$fila['id_origen_ruta_parada'].' → #'.$fila['id_destino_ruta_parada'];
                foreach($this->catalogos->puntos($fila['id_ruta'],true)as$p){if((int)$p['id_ruta_parada']===$fila['id_origen_ruta_parada']){$origen=$p['nombre'];}if((int)$p['id_ruta_parada']===$fila['id_destino_ruta_parada']){$destino=$p['nombre'];}}
                if(isset($origen,$destino)){$etiqueta=$origen.' → '.$destino;}unset($origen,$destino);
                try{$fila=$this->vigenciaOperativa($this->referencias($fila));if($this->repository->solapa($fila)){throw new ErrorGestionSprint03([], 'Su vigencia se superpone con una tarifa existente.',409);}}catch(ErrorGestionSprint03 $e){throw new ErrorGestionSprint03($e->errores,$etiqueta.': '.$e->getMessage().' No se registró ninguna tarifa.',$e->estado);}
                $validados[]=$fila;
            }
            $ids=[];foreach($validados as$fila){$ids[]=$this->repository->insertar($fila);}return $ids;
        });
    }
    public function obtener(mixed $id): array
    {
        $id=self::id($id);
        return $this->leer(function()use($id):array { $fila=$this->repository->buscar($id)??throw new ErrorGestionSprint03([], 'No se encontró la tarifa.',404);return $fila+['version'=>self::version($fila),'fecha_inicial'=>substr($fila['vigente_desde'],0,10),'fecha_final'=>$fila['vigente_hasta']===null?'':substr($fila['vigente_hasta'],0,10)]; });
    }
    public function modificar(int $actor,mixed $id,array $entrada,mixed $version): void
    {
        $id=self::id($id);$datos=$this->validar($entrada);
        $this->operaciones->ejecutar($actor,'ADMINISTRADOR',function()use($id,$datos,$version):void {
            $fila=$this->repository->buscar($id,true)??throw new ErrorGestionSprint03([], 'No se encontró la tarifa.',404);
            if(!is_string($version)||!hash_equals(self::version($fila),$version)){throw new ErrorGestionSprint03([], 'La tarifa cambió. Vuelva a consultarla antes de guardar.',409);}
            if($this->repository->utilizada($id)){throw new ErrorGestionSprint03([], 'Esta tarifa tiene boletos asociados y debe conservarse. Registre una nueva tarifa con vigencia compatible.',409);}
            $datos=$this->vigenciaOperativa($this->referencias($datos),$fila);
            if($this->repository->solapa($datos,$id)){throw new ErrorGestionSprint03([], 'La vigencia se superpone con otra tarifa del mismo servicio y trayecto.',409);}
            $this->repository->actualizar($id,$datos);
        });
    }
    public function eliminar(int $actor,mixed $id,mixed $version): void
    {
        $id=self::id($id);
        $this->operaciones->ejecutar($actor,'ADMINISTRADOR',function()use($id,$version):void{
            $fila=$this->repository->buscar($id,true)??throw new ErrorGestionSprint03([], 'No se encontró la tarifa.',404);
            if(!is_string($version)||!hash_equals(self::version($fila),$version)){throw new ErrorGestionSprint03([], 'La tarifa cambió. Vuelva a consultarla antes de eliminar.',409);}
            if(!$this->repository->dependenciasVerificadas()){throw new ErrorGestionSprint03([], 'El esquema de dependencias no está verificado; la eliminación está deshabilitada.',503);}
            if($this->repository->utilizada($id)){throw new ErrorGestionSprint03([], 'No se puede eliminar esta tarifa porque tiene boletos asociados. Su información histórica debe conservarse.',409);}
            if(!$this->repository->eliminar($id)){throw new ErrorGestionSprint03([], 'La tarifa cambió. Consulte nuevamente.',409);}
        });
    }
    public function listar(array $consulta=[]): array
    {
        $filtros=[];
        foreach(['id_ruta','id_tipo_servicio']as$campo){if(($consulta[$campo]??'')!==''){$filtros[$campo]=self::id($consulta[$campo]);}}
        $filtros['q']=self::busqueda($consulta['q']??'');
        if(($consulta['situacion']??'')!==''){if(!in_array($consulta['situacion'],['PROGRAMADA','VIGENTE','VENCIDA'],true)){throw new ErrorGestionSprint03([], 'Situación no válida.',400);}$filtros['situacion']=$consulta['situacion'];}
        $filtros['pagina']=self::pagina($consulta['pagina']??1);$filtros['ahora']=$this->reloj->ahora();
        return $this->leer(fn()=>$this->paginar(fn(array $f)=>$this->repository->listar($f),$filtros,'tarifas')+['ahora'=>$filtros['ahora']]);
    }
    public function vigente(int $tipo,int $origen,int $destino): ?array
    {
        return $this->leer(function()use($tipo,$origen,$destino){$filas=$this->repository->vigentes($tipo,$origen,$destino,$this->reloj->ahora());if(count($filas)>1){throw new ErrorGestionSprint03([], 'Hay tarifas vigentes incompatibles. Revise sus periodos.',409);}return $filas[0]??null;});
    }
}
