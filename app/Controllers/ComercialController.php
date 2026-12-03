<?php
declare(strict_types=1);
namespace SFATSA\Controllers;
use Closure;
use SFATSA\Http\{Respuesta,Vista};
use SFATSA\Security\SessionStore;
use SFATSA\Services\{CsrfService,ConsultaComercialService,CancelacionService,ReportesService,ErrorGestionSprint03,RegistroSeguro};

final class ComercialController
{
    public function __construct(private readonly Closure $usuarioActual,private readonly Closure $consulta,private readonly Closure $cancelaciones,private readonly Closure $reportes,private readonly CsrfService $csrf,private readonly SessionStore $store,private readonly Vista $vista) {}
    private function ejecutar(Closure $f,array $roles=['ADMINISTRADOR','CAJERO']): Respuesta
    {
        try{$u=($this->usuarioActual)();if(!$u){return Respuesta::redirigir('/');}if(!in_array($u->rol,$roles,true)){throw new ErrorGestionSprint03([], 'Su rol no permite esta operación.',403);}return $f($u);}
        catch(ErrorGestionSprint03 $e){return new Respuesta($this->vista->renderizar('mensaje',['titulo'=>'Operaciones SFATSA','mensaje'=>$e->getMessage(),'destinoMensaje'=>'/?ruta=inicio','etiquetaDestino'=>'Volver al inicio']),$e->estado);}
        catch(\Throwable $e){RegistroSeguro::error('controlador_comercial',$e);return new Respuesta($this->vista->renderizar('mensaje',['titulo'=>'Operación no disponible','mensaje'=>'No se confirmó la operación. Consulte su estado antes de repetir.']),503);}
    }
    private function render(string $v,array $datos): Respuesta {return new Respuesta($this->vista->renderizar($v,$datos+['token'=>$this->csrf->token()]));}
    private function campos(array $p,array $campos): array
    {
        if(!$this->csrf->validar($p['csrf']??null)){throw new ErrorGestionSprint03([], 'El formulario expiró. Vuelva a consultar la operación.',403);}
        if(array_diff(array_keys($p),[...$campos,'csrf'])!==[]){throw new ErrorGestionSprint03([], 'Campos no permitidos.');}return array_intersect_key($p,array_flip($campos));
    }
    public function listado(array $q): Respuesta {return $this->ejecutar(fn($u)=>$this->render('comercial/listado',($this->consulta)()->listar($u->idUsuario,$q)+['usuario'=>$u]));}
    public function detalle(array $q): Respuesta {return $this->ejecutar(fn($u)=>$this->render('comercial/detalle',['usuario'=>$u,'venta'=>($this->consulta)()->detalle($u->idUsuario,$q['folio']??null),'metodos'=>($this->consulta)()->metodos()]));}
    public function imprimir(array $q): Respuesta
    {
        return $this->ejecutar(function($u)use($q){$a=$q['ancho']??'80';if(!in_array($a,['58','80'],true)){throw new ErrorGestionSprint03([], 'Formato no válido.');}return $this->render('ventas/detalle',['usuario'=>$u,'venta'=>($this->consulta)()->detalle($u->idUsuario,$q['folio']??null),'ancho'=>$a,'comercial'=>true]);});
    }
    private function autorizada(Closure $f): void
    {
        $intentos=$this->store->obtener('comercial_intentos');if(!is_array($intentos)||($intentos['desde']??0)<time()-600){$intentos=['desde'=>time(),'cantidad'=>0];}
        if($intentos['cantidad']>=5){throw new ErrorGestionSprint03([], 'Demasiados intentos de autorización. Espere diez minutos.',429);}
        try{$f();$this->store->quitar('comercial_intentos');}catch(ErrorGestionSprint03 $e){if($e->estado===403){$intentos['cantidad']++;$this->store->guardar('comercial_intentos',$intentos);}throw $e;}
    }
    public function cancelar(array $p,array $q=[]): Respuesta
    {
        return $this->ejecutar(function($u)use($p){$e=$this->campos($p,['folio','motivo','confirmacion','autorizador','autorizacion_clave']);if(($e['confirmacion']??null)!=='1'){throw new ErrorGestionSprint03([], 'Confirme la cancelación completa.');}$this->autorizada(fn()=>($this->cancelaciones)()->cancelar($u->idUsuario,$e['folio']??null,$e['motivo']??null,$e));return $this->destino($e['folio']);});
    }
    public function reembolsar(array $p,array $q=[]): Respuesta
    {
        return $this->ejecutar(function($u)use($p){$e=$this->campos($p,['folio','motivo','id_metodo_pago','referencia','entregado','autorizador','autorizacion_clave']);$datos=array_intersect_key($e,array_flip(['motivo','id_metodo_pago','referencia','entregado']));$this->autorizada(fn()=>($this->cancelaciones)()->reembolsar($u->idUsuario,$e['folio']??null,$datos,$e));return $this->destino($e['folio']);});
    }
    private function destino(mixed $folio): Respuesta {return new Respuesta('',303,['Location'=>\SFATSA\Config\Aplicacion::url('/?ruta=operaciones.detalle&folio='.rawurlencode(ConsultaComercialService::folio($folio)))]);}
    public function viaje(array $q): Respuesta {return $this->ejecutar(fn($u)=>$this->render('comercial/viaje',($this->consulta)()->viaje($u->idUsuario,$q['viaje']??null)+['usuario'=>$u]),['ADMINISTRADOR']);}
    public function cancelarViaje(array $p,array $q=[]): Respuesta
    {
        return $this->ejecutar(function($u)use($p){$e=$this->campos($p,['viaje','motivo','confirmacion','huella','autorizador','autorizacion_clave']);if(($e['confirmacion']??null)!=='1'||!is_string($e['huella']??null)){throw new ErrorGestionSprint03([], 'Confirme el procedimiento y vuelva a revisar las ventas.');}$this->autorizada(fn()=>($this->cancelaciones)()->cancelarViaje($u->idUsuario,$e['viaje']??null,$e['motivo']??null,$e['huella'],$e));return new Respuesta('',303,['Location'=>\SFATSA\Config\Aplicacion::url('/?ruta=operaciones.viaje&viaje='.(int)$e['viaje'])]);},['ADMINISTRADOR']);
    }
    public function financiero(array $q): Respuesta {return $this->reporte($q,'financiero');}
    public function caja(array $q): Respuesta {return $this->reporte($q,'caja');}
    public function operativo(array $q): Respuesta {return $this->reporte($q,'operativo');}
    private function reporte(array $q,string $tipo): Respuesta
    {
        $roles=match($tipo){'operativo'=>['ADMINISTRADOR','CHECADORA'],'caja'=>['ADMINISTRADOR','CAJERO'],default=>['ADMINISTRADOR']};
        return $this->ejecutar(function($u)use($q,$tipo){$csv=($q['formato']??'')==='csv';$impresion=($q['formato']??'')==='imprimir';$s=($this->reportes)();$r=$tipo==='operativo'?$s->operativo($u->idUsuario,$q,$csv||$impresion):$s->financiero($u->idUsuario,$q,$tipo==='caja');
            if($csv){return new Respuesta(ReportesService::csv($this->filasCsv($r,$tipo)),200,['Content-Type'=>'text/csv; charset=UTF-8','Content-Disposition'=>'attachment; filename="sfatsa-'.$tipo.'.csv"']);}
            return $this->render('reportes/'.$tipo,$r+['usuario'=>$u,'impresion'=>$impresion,'reporteActual'=>$tipo]);},$roles);
    }
    private function filasCsv(array $r,string $tipo): array
    {
        $rows=[['SFATSA',$tipo],['Periodo',$r['filtros']['desde'],$r['filtros']['hasta']],['Generado CDMX',$r['generado']],['Filtros',json_encode($r['filtros'],JSON_UNESCAPED_UNICODE)]];
        if($tipo==='operativo'){$rows[]=['Viaje','Ruta','Estado','Unidad','Conductor','Capacidad histórica','Boletos activos','Máxima simultánea','Duración segundos','Ocupación por segmentos'];foreach($r['filas']as$j){$rows[]=[$j['id_viaje'],$j['ruta'],$j['estado'],$j['numero_economico'],$j['conductor'],$j['capacidad_preparada']??$j['capacidad_al_salir'],$j['activos'],$j['maxima']??'Sin configuración',$j['duracion_segundos']??'',json_encode($j['ocupacion']['segmentos']??[])];}$rows[]=['Demanda por ruta','Boletos vendidos','Cancelados'];foreach($r['demanda']as$d){$rows[]=[$d['ruta'],$d['boletos_vendidos'],$d['cancelados']];}}
        else{$rows[]=['Ventas por fecha de venta','Cantidad','Importe de operaciones'];foreach($r['ventas_dia'] as $dia){$rows[]=[$dia['dia'],$dia['ventas'],$dia['importe_operaciones']];}$rows[]=['Balance por método','Recibido efectivo','Cambio','Cobros','Devoluciones','Neto','Operaciones'];foreach($r['balances'] as $balance){$rows[]=[$balance['metodo'],$balance['recibido'],$balance['cambio'],$balance['cobrado'],$balance['devuelto'],$balance['neto'],$balance['operaciones']];}$rows[]=['Cobrado','Devuelto','Neto','Pendiente al final'];$rows[]=array_values($r['totales']);$rows[]=['Ventas','Boletos emitidos','Boletos cancelados'];$rows[]=array_values($r['contadores']);foreach($r['grupos']as$nombre=>$g){foreach($g as$movimiento=>$datos){$rows[]=[$nombre,$movimiento,'Operaciones','Importe MXN','Recibido','Cambio'];foreach($datos as$d){$rows[]=[$nombre,$d['grupo'],$d['operaciones'],$d['importe'],$d['recibido']??'',$d['cambio']??''];}}}$rows[]=['Devoluciones pendientes al final del periodo','Cancelación','Importe'];foreach($r['pendientes']as$p){$rows[]=[$p['folio_venta'],$p['fecha_cancelacion'],$p['importe']];}}
        return $rows;
    }
}
