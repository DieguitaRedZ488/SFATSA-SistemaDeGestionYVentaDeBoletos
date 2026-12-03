<?php
declare(strict_types=1);
namespace SFATSA\Services;

use SFATSA\Repositories\CatalogoOperacionRepository;

abstract class ServicioOperacion
{
    public function __construct(protected readonly CatalogoOperacionRepository $catalogos, protected readonly OperacionSprint03Service $operaciones, protected readonly RelojOperacion $reloj) {}
    public static function id(mixed $id): int
    {
        if ((!is_string($id) && !is_int($id)) || preg_match('/\A[1-9][0-9]*\z/', (string)$id)!==1 || filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false) { throw new ErrorGestionSprint03([], 'Identificador no válido.', 400); }
        return (int)$id;
    }
    protected function campos(array $datos, array $permitidos): void
    {
        foreach (array_keys($datos) as $campo) { if (!in_array($campo,$permitidos,true)) { throw new ErrorGestionSprint03([(string)$campo=>'Este campo no está permitido.']); } }
    }
    protected function leer(\Closure $accion): mixed
    {
        try { return $accion(); } catch (ErrorGestionSprint03 $e) { throw $e; } catch (\Throwable) { throw new ErrorGestionSprint03([], 'No se pudo consultar la información.', 503); }
    }
    public function opciones(): array
    {
        return $this->leer(function (): array {
            $opciones=$this->catalogos->opciones();
            $tipos=array_column($opciones['tipos'],null,'id_tipo_servicio');
            $opciones['rutas']=array_values(array_filter($opciones['rutas'],static function(array $ruta)use($tipos,$opciones):bool {
                $puntos=array_values(array_filter($opciones['puntos'],static fn(array $p):bool=>(int)$p['id_ruta']===(int)$ruta['id_ruta']));
                return self::recorridoValido($tipos[$ruta['id_tipo_servicio']]['codigo']??$tipos[$ruta['id_tipo_servicio']]['nombre']??'', $puntos);
            }));
            $ids=array_column($opciones['rutas'],'id_ruta');
            $opciones['puntos']=array_values(array_filter($opciones['puntos'],static fn(array $p):bool=>in_array($p['id_ruta'],$ids,false)&&(int)$p['activo']===1));
            return $opciones+['hoy'=>substr($this->reloj->ahora(),0,10)];
        });
    }
    /** Un recorrido operativo tiene una secuencia completa, distinta y habilitada. */
    public static function recorridoValido(string $servicio,array $puntos): bool
    {
        $cantidad=count($puntos);
        if(!in_array($servicio,['DIRECTO','PARADAS_CONTINUAS'],true)||$cantidad<2||$cantidad>5||($servicio==='DIRECTO'&&$cantidad!==2)){return false;}
        $ids=[];$asociaciones=[];
        foreach($puntos as$i=>$p){
            if((int)($p['activo']??0)!==1||(int)($p['orden']??0)!==$i+1){return false;}
            $id=(int)($p['id_parada']??0);$asociacion=(int)($p['id_ruta_parada']??0);
            if($id<1||$asociacion<1||isset($ids[$id])||isset($asociaciones[$asociacion])){return false;}
            $ids[$id]=true;$asociaciones[$asociacion]=true;
        }
        return true;
    }
    /** Deriva el servicio de la ruta bloqueada y verifica cualquier valor enviado. */
    protected function validarRuta(int $ruta, ?int $tipo): array
    {
        $r=$this->catalogos->ruta($ruta,true);
        $tipoReal=(int)($r['id_tipo_servicio']??0);
        $s=$tipoReal>0?$this->catalogos->tipo($tipoReal,true):null;
        if ($r===null || (int)$r['activa']!==1 || $s===null || (int)$s['activo']!==1 || ($tipo!==null&&$tipoReal!==$tipo)) {
            throw new ErrorGestionSprint03(['id_ruta'=>'Seleccione una ruta habilitada y su tipo de servicio correspondiente.']);
        }
        $puntos=$this->catalogos->puntos($ruta,true);
        if(!self::recorridoValido((string)($s['codigo']??$s['nombre']??''),$puntos)){
            throw new ErrorGestionSprint03(['id_ruta'=>'La ruta no tiene un recorrido operativo válido. Revise sus paradas habilitadas y su secuencia.']);
        }
        return ['id_tipo_servicio'=>$tipoReal,'puntos'=>$puntos,'historico'=>['ruta'=>$r['nombre'],'codigo_ruta'=>$r['codigo'],'servicio_codigo'=>$s['codigo']??$s['nombre'],'servicio_nombre'=>$s['nombre'],'puntos'=>array_map(static fn($p)=>['id_ruta_parada'=>(int)$p['id_ruta_parada'],'id_parada'=>(int)$p['id_parada'],'orden'=>(int)$p['orden'],'nombre'=>$p['nombre'],'distancia_acumulada_km'=>$p['distancia_acumulada_km']??null],$puntos)]];
    }
    protected static function busqueda(mixed $q): string
    {
        if(!is_string($q)||preg_match('//u',$q)!==1||mb_strlen($q,'UTF-8')>120||preg_match('/[\p{Cc}\p{Cf}]/u',$q)){throw new ErrorGestionSprint03([], 'Búsqueda no válida.',400);}
        return trim($q);
    }
    protected static function pagina(mixed $pagina): int
    {
        if((!is_string($pagina)&&!is_int($pagina))||filter_var($pagina,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]])===false){throw new ErrorGestionSprint03([], 'Página no válida.',400);}
        return (int)$pagina;
    }
    /** COUNT OVER evita cargar el listado completo y conserva el contrato de filas. */
    protected function paginar(\Closure $listar,array $filtros,string $clave): array
    {
        $pagina=$filtros['pagina'];$filtros['por_pagina']=20;
        $filas=$listar($filtros);$reconsultar=$filas===[]&&$pagina>1;
        if($reconsultar){$filas=$listar(array_replace($filtros,['pagina'=>1]));}
        $total=(int)($filas[0]['total_resultados']??count($filas));$paginas=max(1,(int)ceil($total/20));
        if($pagina>$paginas||$reconsultar){$pagina=min($pagina,$paginas);$filas=$listar(array_replace($filtros,['pagina'=>$pagina]));}
        foreach($filas as&$fila){unset($fila['total_resultados']);}unset($fila);
        $filtros['pagina']=$pagina;unset($filtros['por_pagina'],$filtros['ahora']);
        return [$clave=>$filas,'filtros'=>$filtros,'paginacion'=>['pagina'=>$pagina,'por_pagina'=>20,'total'=>$total,'paginas'=>$paginas]];
    }
    public static function version(array $fila): string { return hash('sha256',serialize(array_map(static fn ($v) => $v===null?null:(string)$v,$fila))); }
}
