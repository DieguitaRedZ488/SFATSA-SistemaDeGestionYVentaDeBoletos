<?php
declare(strict_types=1);
namespace SFATSA\Services;

/** Integer cents only. Supported platforms must have 64-bit integers. */
final class Dinero
{
    public static function centavos(mixed $valor): int
    {
        if(PHP_INT_SIZE<8||!is_string($valor)||!preg_match('/\A(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?\z/',$valor)){
            throw new ErrorGestionSprint03([], 'Ingrese un importe válido con hasta dos decimales.');
        }
        [$entero,$decimal]=array_pad(explode('.',$valor,2),2,'');
        return (int)$entero*100+(int)str_pad($decimal,2,'0');
    }
    public static function decimal(int $centavos): string
    {
        if($centavos<0||$centavos>999999999999){throw new ErrorGestionSprint03([], 'Importe fuera del límite permitido.');}
        return intdiv($centavos,100).'.'.str_pad((string)($centavos%100),2,'0',STR_PAD_LEFT);
    }
}
