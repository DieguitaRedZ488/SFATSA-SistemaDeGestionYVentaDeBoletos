<?php
declare(strict_types=1);
namespace SFATSA\Services;

/** Canonical physical layout shared by templates, vehicle validation and trip snapshots. */
final class DistribucionAsientos
{
    public static function validar(mixed $entrada, int $capacidad): array
    {
        try {
            $datos = is_string($entrada) ? json_decode($entrada, true, 32, JSON_THROW_ON_ERROR) : $entrada;
        } catch (\JsonException) { throw new ErrorGestionSprint03(['distribucion'=>'La distribución no tiene un formato válido.']); }
        if (!is_array($datos) || !array_is_list($datos) || count($datos)<2 || count($datos)>120 || $capacidad<1 || $capacidad>30) {
            throw new ErrorGestionSprint03(['distribucion'=>'Configure de 1 a 30 asientos y un conductor.']);
        }
        $posiciones=[]; $numeros=[]; $conductor=0; $resultado=[];
        foreach ($datos as $celda) {
            if (!is_array($celda) || array_diff(array_keys($celda), ['fila','columna','tipo','numero'])!==[]
                || !in_array($celda['tipo']??null,['ASIENTO','CONDUCTOR','PASILLO','PUERTA'],true)) {
                throw new ErrorGestionSprint03(['distribucion'=>'Cada posición requiere un tipo válido.']);
            }
            foreach (['fila'=>20,'columna'=>8] as $campo=>$maximo) {
                if (!is_int($celda[$campo]??null) || $celda[$campo]<1 || $celda[$campo]>$maximo) {
                    throw new ErrorGestionSprint03(['distribucion'=>'Use filas 1–20 y columnas 1–8.']);
                }
            }
            $posicion=$celda['fila'].':'.$celda['columna'];
            if (isset($posiciones[$posicion])) { throw new ErrorGestionSprint03(['distribucion'=>'Hay posiciones superpuestas.']); }
            $posiciones[$posicion]=true;
            $numero=null;
            if ($celda['tipo']==='ASIENTO') {
                $numero=$celda['numero']??null;
                if (!is_int($numero) || $numero<1 || $numero>999 || isset($numeros[$numero])) {
                    throw new ErrorGestionSprint03(['distribucion'=>'Los asientos requieren números únicos de 1 a 999.']);
                }
                $numeros[$numero]=true;
            } elseif (($celda['numero']??null)!==null) {
                throw new ErrorGestionSprint03(['distribucion'=>'Solo los asientos comerciales pueden tener número.']);
            }
            if ($celda['tipo']==='CONDUCTOR') { $conductor++; }
            $resultado[]=['fila'=>$celda['fila'],'columna'=>$celda['columna'],'tipo'=>$celda['tipo'],'numero'=>$numero];
        }
        if ($conductor!==1 || count($numeros)!==$capacidad) {
            throw new ErrorGestionSprint03(['capacidad'=>'La capacidad debe coincidir con los asientos vendibles, excluyendo un único conductor.']);
        }
        usort($resultado,static fn($a,$b)=>[$a['fila'],$a['columna']]<=>[$b['fila'],$b['columna']]);
        return $resultado;
    }
    public static function json(array $datos): string { return json_encode($datos, JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); }
    public static function texto(mixed $valor, string $campo, int $maximo): string
    {
        if (!is_string($valor) || preg_match('//u',$valor)!==1 || preg_match('/[\p{Cc}\p{Cf}]/u',$valor)
            || ($valor=trim($valor))==='' || mb_strlen($valor)>$maximo) {
            throw new ErrorGestionSprint03([$campo=>'Complete este campo con texto válido.']);
        }
        return $valor;
    }
}
