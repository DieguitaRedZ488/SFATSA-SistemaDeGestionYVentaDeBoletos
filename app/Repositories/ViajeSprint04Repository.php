<?php
declare(strict_types=1);
namespace SFATSA\Repositories;
interface ViajeSprint04Repository extends ViajeRepository
{
    public function preparar(array $datos): int;
    public function confirmarSalida(int $id,string $fecha,int $actor): bool;
    public function cancelar(int $id,string $fecha,int $actor,string $motivo): bool;
    public function tieneBoletos(int $id): bool;
    public function mantenimiento(int $vehiculo,string $fecha): bool;
    public function filtros(): array;
}
