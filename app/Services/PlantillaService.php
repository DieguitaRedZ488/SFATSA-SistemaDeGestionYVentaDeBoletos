<?php
declare(strict_types=1);
namespace SFATSA\Services;
use SFATSA\Repositories\PlantillaRepository;
final class PlantillaService
{
    public function __construct(private readonly PlantillaRepository $repository,private readonly OperacionSprint03Service $operaciones,private readonly RelojOperacion $reloj) {}
    public function listar(): array { return $this->repository->listar(); }
    public function obtener(mixed $id): array { return $this->repository->buscar(ServicioOperacion::id($id))??throw new ErrorGestionSprint03([], 'Plantilla no encontrada.',404); }
    public function registrar(int $actor,array $entrada): int
    {
        $datos=[];
        foreach(['codigo'=>40,'nombre'=>120,'marca'=>80,'modelo'=>80] as $campo=>$limite){$datos[$campo]=DistribucionAsientos::texto($entrada[$campo]??null,$campo,$limite);}
        if(!preg_match('/\A[A-Z0-9_-]+\z/',$datos['codigo'])){throw new ErrorGestionSprint03(['codigo'=>'Use mayúsculas, números, guion o guion bajo.']);}
        $capacidad=filter_var($entrada['capacidad']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>30]]);
        if($capacidad===false){throw new ErrorGestionSprint03(['capacidad'=>'Indique de 1 a 30 pasajeros.']);}
        $datos['capacidad']=$capacidad;
        $datos['distribucion']=DistribucionAsientos::json(DistribucionAsientos::validar($entrada['distribucion']??null,$capacidad));
        if(!in_array($entrada['demostrativa']??'0',['0','1',0,1],true)){throw new ErrorGestionSprint03([], 'Tipo de plantilla inválido.');}
        $datos['demostrativa']=(int)($entrada['demostrativa']??0);
        $base=($entrada['id_base']??'')===''?null:ServicioOperacion::id($entrada['id_base']);
        return $this->operaciones->ejecutar($actor,'ADMINISTRADOR',function()use($datos,$base,$actor){
            if($base!==null){$anterior=$this->repository->buscar($base,true)??throw new ErrorGestionSprint03([], 'Versión no encontrada.',404);if($anterior['codigo']!==$datos['codigo']){throw new ErrorGestionSprint03([], 'Una nueva versión debe conservar el código de su plantilla.');}}
            $ultima=$this->repository->ultimaVersion($datos['codigo']);
            if($base!==null&&$ultima!==(int)$anterior['version']){throw new ErrorGestionSprint03([], 'Existe una versión posterior. Abra la última antes de modificar.',409);}
            if($base===null&&$ultima>0){throw new ErrorGestionSprint03(['codigo'=>'El código ya existe. Cree una nueva versión desde el listado.'], 'Código registrado.',409);}
            return $this->repository->insertar($datos+['version'=>$ultima+1,'fecha_creacion'=>$this->reloj->ahora(),'id_usuario'=>$actor]);
        });
    }
}
