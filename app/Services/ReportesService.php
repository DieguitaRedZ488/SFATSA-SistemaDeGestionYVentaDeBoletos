<?php
declare(strict_types=1);
namespace SFATSA\Services;
use SFATSA\Repositories\{PdoVentaRepository,PdoReporteRepository,PdoViajeRepository,PdoDisponibilidadRepository};

final class ReportesService
{
    public function __construct(private readonly PdoVentaRepository $repo) {}
    public static function filtros(array $q,bool $periodoObligatorio=true): array
    {
        $hoy=substr((new RelojOperacion())->ahora(),0,10);$f=[];
        foreach(['desde','hasta']as$c){$valor=$q[$c]??($periodoObligatorio?$hoy:($c==='desde'?'2000-01-01':$hoy));$f[$c]=RelojOperacion::fecha($valor,$c);}
        if($f['desde']>$f['hasta']||$f['hasta']>'9999-12-30'){throw new ErrorGestionSprint03([], 'Periodo inválido.');}
        $f['fin_exclusivo']=(new \DateTimeImmutable($f['hasta']))->modify('+1 day')->format('Y-m-d').' 00:00:00';
        foreach(['id_cajero','id_ruta','id_viaje','id_metodo_pago','id_vehiculo','id_conductor']as$c){if(($q[$c]??'')!==''){$f[$c]=ServicioOperacion::id($q[$c]);}}
        if(($q['folio']??'')!==''){$f['folio']=ConsultaComercialService::folio($q['folio']);}
        foreach(['estado'=>['PENDIENTE','PAGADA','CANCELADA'],'estado_viaje'=>['PREPARADO','EN_CURSO','FINALIZADO','CANCELADO']]as$c=>$values){if(($q[$c]??'')!==''){if(!in_array($q[$c],$values,true)){throw new ErrorGestionSprint03([], 'Estado no válido.');}$f[$c]=$q[$c];}}
        $pagina=filter_var($q['pagina']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);if($pagina===false){throw new ErrorGestionSprint03([], 'Página inválida.');}$f['pagina']=$pagina;return $f;
    }
    private function lectura(\Closure $f): array
    {
        $db=$this->repo->db;if($db->inTransaction()){throw new ErrorGestionSprint03([], 'Reporte no disponible.',503);}
        try{$db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();$r=$f();$db->commit();return $r;}
        catch(\Throwable $e){if($db->inTransaction()){$db->rollBack();}if($e instanceof ErrorGestionSprint03){throw $e;}RegistroSeguro::error('consulta_reporte',$e);throw new ErrorGestionSprint03([], 'No se pudo generar el reporte.',503);}
    }
    /** Aggregates may exceed the size of one DECIMAL(12,2) payment. */
    public static function centavos(string $s): int
    {
        if(!preg_match('/\A([0-9]{1,16})\.([0-9]{2})\z/',$s,$m)){throw new \RuntimeException('Agregado monetario fuera de rango.');}return (int)$m[1]*100+(int)$m[2];
    }
    public static function importe(int $c): string {$signo=$c<0?'-':'';$c=abs($c);return $signo.intdiv($c,100).'.'.str_pad((string)($c%100),2,'0',STR_PAD_LEFT);}
    private static function total(array $rows): int
    {
        $n=0;foreach($rows as$r){$v=self::centavos((string)$r['importe']);if($n>PHP_INT_MAX-$v){throw new \RuntimeException('Total fuera de rango.');}$n+=$v;}return $n;
    }
    public function financiero(int $actor,array $q,bool $caja=false): array
    {
        foreach(['folio','estado','id_vehiculo','id_conductor','estado_viaje']as$campo){if(($q[$campo]??'')!==''){throw new ErrorGestionSprint03([], 'Ese filtro no corresponde al reporte financiero.');}}
        return $this->lectura(function()use($actor,$q,$caja){$consulta=new ConsultaComercialService($this->repo);$u=$consulta->actor($actor);if(!$caja&&$u['rol']!=='ADMINISTRADOR'){throw new ErrorGestionSprint03([], 'El reporte financiero requiere administrador.',403);}
            $f=self::filtros($q);$f['responsable_caja']=$caja;if($u['rol']==='CAJERO'){$f['id_cajero']=$actor;}$r=new PdoReporteRepository($this->repo);$grupos=[];
            foreach(['dia','metodo','cajero','ruta','servicio']as$g){$grupos[$g]=['cobros'=>$r->movimientos($f,false,$g),'devoluciones'=>$r->movimientos($f,true,$g)];}
            $pendientes=$r->pendientes($f);$bruto=self::total($grupos['metodo']['cobros']);$devuelto=self::total($grupos['metodo']['devoluciones']);
            $balances=[];foreach($grupos['metodo']as$tipo=>$rows){foreach($rows as$row){$m=$row['grupo'];$balances[$m]??=['metodo'=>$m,'cobrado'=>0,'devuelto'=>0,'recibido'=>0,'cambio'=>0,'operaciones'=>0];$balances[$m][$tipo==='cobros'?'cobrado':'devuelto']+=self::centavos((string)$row['importe']);$balances[$m]['recibido']+=self::centavos((string)($row['recibido']??'0.00'));$balances[$m]['cambio']+=self::centavos((string)($row['cambio']??'0.00'));$balances[$m]['operaciones']+=(int)$row['operaciones'];}}
            foreach($balances as&$b){$b['neto']=self::importe($b['cobrado']-$b['devuelto']);foreach(['cobrado','devuelto','recibido','cambio']as$campo){$b[$campo]=self::importe($b[$campo]);}}unset($b);
            return ['filtros'=>$f,'grupos'=>$grupos,'balances'=>$balances,'pendientes'=>$pendientes,'totales'=>['cobrado'=>self::importe($bruto),'devuelto'=>self::importe($devuelto),'neto'=>self::importe($bruto-$devuelto),'pendiente'=>self::importe(self::total($pendientes))],'ventas_dia'=>$r->ventasDia($f),'contadores'=>$r->contadores($f),'catalogos'=>$this->repo->catalogosComerciales($u),'generado'=>(new RelojOperacion())->ahora(),'caja'=>$caja];});
    }
    public function operativo(int $actor,array $q,bool $todos=false): array
    {
        foreach(['folio','estado','id_cajero','id_metodo_pago']as$campo){if(($q[$campo]??'')!==''){throw new ErrorGestionSprint03([], 'Ese filtro no corresponde al reporte operativo.');}}
        return $this->lectura(function()use($actor,$q,$todos){
            $u=$this->repo->consulta('SELECT u.activo,r.nombre AS rol FROM usuario u JOIN rol r USING(id_rol) WHERE u.id_usuario=?',[$actor])->fetch();if(!$u||(int)$u['activo']!==1||!in_array($u['rol'],['ADMINISTRADOR','CHECADORA'],true)){throw new ErrorGestionSprint03([], 'Su rol no permite el reporte operativo.',403);}
            $f=self::filtros($q);if($todos){$f['pagina']=1;}$r=new PdoReporteRepository($this->repo);$filas=$r->viajes($f,$todos);if(!$todos&&!$filas&&$f['pagina']>1){$f['pagina']=1;$filas=$r->viajes($f);}if(count($filas)>10000){throw new ErrorGestionSprint03([], 'Reduzca el periodo para exportar o imprimir hasta 10000 viajes.');}
            $d=new DisponibilidadService(new PdoViajeRepository($this->repo->db),new PdoDisponibilidadRepository($this->repo->db));
            foreach($filas as&$j){$j=ViajeService::historico($j);$ocupacion=$d->paraViaje($j);$j['ocupacion']=$ocupacion;$j['maxima']=$ocupacion['configurada']?max($ocupacion['segmentos']):null;$j['activos']=$ocupacion['configurada']?$ocupacion['boletos']:(int)$this->repo->consulta("SELECT COUNT(*) FROM boleto b JOIN venta v USING(folio_venta) WHERE b.id_viaje=? AND b.estado='EMITIDO' AND v.estado<>'CANCELADA'",[$j['id_viaje']])->fetchColumn();}unset($j);
            return ['filas'=>$filas,'filtros'=>$f,'demanda'=>$r->demanda($f),'resumen'=>$r->resumenOperativo($f),'catalogos'=>['rutas'=>$this->repo->consulta('SELECT id_ruta,nombre FROM ruta ORDER BY nombre')->fetchAll(),'vehiculos'=>$this->repo->consulta('SELECT id_vehiculo,numero_economico FROM vehiculo ORDER BY numero_economico')->fetchAll(),'conductores'=>$this->repo->consulta("SELECT id_conductor,CONCAT(nombres,' ',apellidos) AS nombre FROM conductor ORDER BY apellidos,nombres")->fetchAll()],'total'=>(int)($filas[0]['total_resultados']??0),'generado'=>(new RelojOperacion())->ahora()];});
    }
    public static function csv(array $filas): string
    {
        $fp=fopen('php://temp','w+');fwrite($fp,"\xEF\xBB\xBF");foreach($filas as$f){$segura=[];foreach($f as$v){$s=(string)$v;if(preg_match('/\A[\s\x00-\x20]*[=+@-]/u',$s)||preg_match('/\A[\t\r\n]/',$s)){$s="'".$s;}$segura[]=$s;}fputcsv($fp,$segura,',','"','',"\r\n");}rewind($fp);$s=stream_get_contents($fp);fclose($fp);return $s;
    }
}
