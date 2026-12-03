<?php
declare(strict_types=1);
namespace SFATSA\Repositories;
interface DisponibilidadRepository
{
    public function boletos(int $viaje,bool $bloquear=false): array;
    public function ocupar(string $folio,int $viaje,int $asiento,int $origen,int $destino): void;
    public function liberar(string $folio): void;
}
