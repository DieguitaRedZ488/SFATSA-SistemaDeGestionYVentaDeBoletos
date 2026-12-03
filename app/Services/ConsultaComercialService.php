<?php
declare(strict_types=1);
namespace SFATSA\Services;
use SFATSA\Repositories\PdoVentaRepository;

final class ConsultaComercialService
{
    public function __construct(private readonly PdoVentaRepository $repo) {}
    public static function folio(mixed $folio): string
    {
        if(!is_string($folio)||!preg_match('/\A[VB]-[A-F0-9]{32}\z/',$folio)){throw new ErrorGestionSprint03([], 'Ingrese un folio completo de venta o boleto.');}return $folio;
    }
    public function actor(int $actor): array
    {
        $u=$this->repo->consulta('SELECT u.id_usuario,u.activo,r.nombre AS rol FROM usuario u JOIN rol r USING(id_rol) WHERE u.id_usuario=?',[$actor])->fetch();
        if(!$u||(int)$u['activo']!==1||!in_array($u['rol'],['ADMINISTRADOR','CAJERO'],true)){throw new ErrorGestionSprint03([], 'Su cuenta no permite consultar operaciones comerciales.',403);}return $u;
    }
    public function metodos(): array {return $this->repo->metodos();}
    public function listar(int $actor,array $q): array
    {
        $u=$this->actor($actor);$f=ReportesService::filtros($q,false);
        if($u['rol']==='CAJERO'){$f['id_cajero']=$actor;}
        $filas=$this->repo->listarComercial($f);if(!$filas&&$f['pagina']>1){$f['pagina']=1;$filas=$this->repo->listarComercial($f);}return ['filas'=>$filas,'filtros'=>$f,'total'=>(int)($filas[0]['total_resultados']??0),'catalogos'=>$this->repo->catalogosComerciales($u)];
    }
    public function detalle(int $actor,mixed $folio): array
    {
        $u=$this->actor($actor);$folio=self::folio($folio);return $this->repo->detalleComercial($folio,$u['rol']==='ADMINISTRADOR'?null:$actor)??throw new ErrorGestionSprint03([], 'Venta no encontrada para su cuenta.',404);
    }
    public static function huellaViaje(array $ventas): string {return hash('sha256',json_encode(array_map(fn($v)=>[$v['folio_venta'],$v['importe_total'],$v['estado']],$ventas),JSON_THROW_ON_ERROR));}
    public function viaje(int $actor,mixed $id): array
    {
        if($this->actor($actor)['rol']!=='ADMINISTRADOR'){throw new ErrorGestionSprint03([], 'Requiere administrador.',403);}$id=ServicioOperacion::id($id);
        $j=(new \SFATSA\Repositories\PdoViajeRepository($this->repo->db))->buscar($id)??throw new ErrorGestionSprint03([], 'Viaje inexistente.',404);$v=$this->repo->ventasViaje($id);return ['viaje'=>$j,'ventas'=>$v,'huella'=>self::huellaViaje($v)];
    }
}
