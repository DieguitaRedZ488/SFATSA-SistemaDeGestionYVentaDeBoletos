<?php
declare(strict_types=1);
namespace SFATSA\Repositories;
final class PdoDisponibilidadRepository extends PdoRepositorioHU04 implements DisponibilidadRepository
{
    public function boletos(int $viaje,bool $bloquear=false): array
    {
        if($bloquear){$this->transaccion();}
        return $this->consulta("SELECT b.* FROM boleto b JOIN venta v USING(folio_venta) WHERE b.id_viaje=:id AND b.estado='EMITIDO' AND v.estado<>'CANCELADA'".($bloquear?' FOR UPDATE':''),['id'=>$viaje])->fetchAll();
    }
    /** Caller MUST hold the trip row, and insert the ticket in this same transaction. */
    public function ocupar(string $folio,int $viaje,int $asiento,int $origen,int $destino): void
    {
        $this->transaccion();
        $v=$this->consulta('SELECT * FROM viaje WHERE id_viaje=:id FOR UPDATE',['id'=>$viaje])->fetch();
        if(!$v||$v['estado']!=='PREPARADO'){throw new \RuntimeException('El viaje no admite ocupaciones.');}
        $b=$this->consulta('SELECT * FROM boleto WHERE folio_boleto=:folio FOR UPDATE',['folio'=>$folio])->fetch();
        if(!$b||(int)$b['id_viaje']!==$viaje||$b['estado']!=='EMITIDO'||(int)$b['numero_asiento']!==$asiento||(int)$b['origen_orden']!==$origen||(int)$b['destino_orden']!==$destino){throw new \RuntimeException('Boleto incompatible.');}
        $mapa=\SFATSA\Services\DistribucionAsientos::validar($v['distribucion_historica'],(int)$v['capacidad_preparada']);
        $numeros=array_column(array_filter($mapa,fn($c)=>$c['tipo']==='ASIENTO'),'numero');
        $puntos=json_decode($v['recorrido_historico'],true,32,JSON_THROW_ON_ERROR)['puntos'];
        if(!in_array($asiento,$numeros,true)||$origen<1||$destino<=$origen||$destino>count($puntos)){throw new \RuntimeException('Asiento o trayecto inválido.');}
        foreach(range($origen,$destino-1)as$tramo){$this->mutar('INSERT INTO boleto_tramo(folio_boleto,id_viaje,numero_asiento,orden_tramo) VALUES(:folio,:viaje,:asiento,:tramo)',compact('folio','viaje','asiento','tramo'));}
    }
    public function liberar(string $folio): void
    {
        $this->transaccion();
        $b=$this->consulta('SELECT estado FROM boleto WHERE folio_boleto=:folio FOR UPDATE',['folio'=>$folio])->fetch();
        if(!$b||$b['estado']!=='CANCELADO'){throw new \LogicException('Solo se libera la ocupación de boletos cancelados.');}
        $this->mutar("UPDATE boleto_tramo SET estado='CANCELADO' WHERE folio_boleto=:folio",['folio'=>$folio]);
    }
}
