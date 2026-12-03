<?php
declare(strict_types=1);
namespace SFATSA\Controllers;
use Closure;
use SFATSA\Http\{Respuesta,Vista};
use SFATSA\Security\SessionStore;
use SFATSA\Services\{VentaService,CsrfService,ErrorGestionSprint03,BoletoQrService,RegistroSeguro};

final class VentaController
{
    public function __construct(private readonly Closure $usuarioActual,private readonly Closure $crearServicio,private readonly CsrfService $csrf,private readonly SessionStore $store,private readonly Vista $vista) {}
    private function ejecutar(Closure $f): Respuesta
    {
        try{$u=($this->usuarioActual)();if(!$u){return Respuesta::redirigir('/');}if($u->rol!=='CAJERO'){return $this->error('Su rol no permite operar ventas.',403);}return $f($u,($this->crearServicio)());}
        catch(ErrorGestionSprint03 $e){return $this->error($e->getMessage(),$e->estado);}
        catch(\Throwable $e){RegistroSeguro::error('controlador_ventas',$e);return $this->error('No se pudo procesar la operación. Consulte sus ventas antes de repetir.',503);}
    }
    private function error(string $mensaje,int $estado): Respuesta {return new Respuesta($this->vista->renderizar('mensaje',['titulo'=>'Venta de boletos','mensaje'=>$mensaje,'destinoMensaje'=>'/?ruta=ventas','etiquetaDestino'=>'Volver a ventas y consultar operaciones']),$estado);}
    private function render(string $nombre,array $datos): Respuesta {return new Respuesta($this->vista->renderizar('ventas/'.$nombre,$datos+['token'=>$this->csrf->token()]));}
    private function campos(array $p,array $permitidos): array
    {
        if(!$this->csrf->validar($p['csrf']??null)){throw new ErrorGestionSprint03([], 'El formulario expiró. Vuelva a abrir ventas.',403);}
        if(array_diff(array_keys($p),[...$permitidos,'csrf'])!==[]){throw new ErrorGestionSprint03([], 'El formulario contiene campos no permitidos.');}
        return array_intersect_key($p,array_flip($permitidos));
    }
    public function listado(array $q): Respuesta
    {
        return $this->ejecutar(function($u,VentaService $s)use($q){$venta=null;if(($q['folio']??'')!==''){$venta=$s->buscar($q['folio'],$u->idUsuario);}
            $pagina=filter_var($q['pagina']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000]]);if($pagina===false){throw new ErrorGestionSprint03([], 'Página inválida.',400);}
            return $this->render('listado',['usuario'=>$u,'viajes'=>$s->preparados($pagina),'venta'=>$venta,'pagina'=>$pagina,'recientes'=>$s->recientes($u->idUsuario)]);});
    }
    public function nueva(array $q): Respuesta
    {
        return $this->ejecutar(fn($u,VentaService $s)=>$this->render('formulario',['usuario'=>$u,'oferta'=>$s->oferta($q['viaje']??null,$q['origen']??null,$q['destino']??null,false),'metodos'=>$s->metodos()]));
    }
    public function revisar(array $p,array $q=[]): Respuesta
    {
        return $this->ejecutar(function($u,VentaService $s)use($p){$entrada=$this->campos($p,VentaService::CAMPOS);BoletoQrService::svg(str_repeat('0',64));$revision=$s->revisar($entrada);$clave=bin2hex(random_bytes(32));
            $revisiones=$this->store->obtener('ventas_revisiones');if(!is_array($revisiones)){$revisiones=[];}$revisiones[$clave]=['actor'=>$u->idUsuario,'fecha'=>time(),'revision'=>$revision];$revisiones=array_slice($revisiones,-8,null,true);$this->store->guardar('ventas_revisiones',$revisiones);
            return $this->render('revision',['usuario'=>$u,'revision'=>$revision,'clave'=>$clave]);});
    }
    public function confirmar(array $p,array $q=[]): Respuesta
    {
        return $this->ejecutar(function($u,VentaService $s)use($p){$datos=$this->campos($p,['clave','confirmacion']);$clave=$datos['clave']??null;
            if(!is_string($clave)||!preg_match('/\A[a-f0-9]{64}\z/',$clave)||($datos['confirmacion']??null)!=='1'){throw new ErrorGestionSprint03([], 'Confirme expresamente la venta.');}
            $revisiones=$this->store->obtener('ventas_revisiones');$r=is_array($revisiones)?($revisiones[$clave]??null):null;
            if(!$r||$r['actor']!==$u->idUsuario||$r['fecha']<time()-900){throw new ErrorGestionSprint03([], 'El resumen expiró. Consulte sus ventas antes de iniciar otra operación.',409);}
            $venta=$s->confirmar($u->idUsuario,$r['revision'],$clave);
            // PRG prevents refresh from re-posting. The persistent key also protects retries.
            return new Respuesta('',303,['Location'=>\SFATSA\Config\Aplicacion::url('/?ruta=ventas.detalle&folio='.rawurlencode($venta['folio_venta']))]);});
    }
    public function detalle(array $q): Respuesta
    {
        return $this->ejecutar(function($u,VentaService $s)use($q){$venta=$s->buscar($q['folio']??null,$u->idUsuario);$ancho=$q['ancho']??'80';if(!in_array($ancho,['58','80'],true)){throw new ErrorGestionSprint03([], 'Formato de impresión inválido.');}return $this->render('detalle',['usuario'=>$u,'venta'=>$venta,'ancho'=>$ancho]);});
    }
    public function verificar(array $q): Respuesta
    {
        try{$b=($this->crearServicio)()->verificar($q['codigo']??null);return new Respuesta($this->vista->renderizar('ventas/verificar',['boleto'=>$b]),$b?200:404);}
        catch(\Throwable $e){RegistroSeguro::error('verificacion_boleto',$e);return $this->error('No se pudo consultar la validez. Intente nuevamente.',503);}
    }
    public function qr(array $q): Respuesta
    {
        try{$b=($this->crearServicio)()->verificar($q['codigo']??null);if(!$b){return new Respuesta('Boleto no encontrado.',404);}return new Respuesta(BoletoQrService::svg($q['codigo']),200,['Content-Type'=>'image/svg+xml; charset=UTF-8']);}
        catch(\Throwable $e){RegistroSeguro::error('imagen_boleto',$e);return new Respuesta('QR no disponible.',503);}
    }
}
