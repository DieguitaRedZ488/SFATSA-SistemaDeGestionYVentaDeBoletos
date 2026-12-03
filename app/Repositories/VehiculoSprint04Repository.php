<?php
declare(strict_types=1);
namespace SFATSA\Repositories;
interface VehiculoSprint04Repository extends VehiculoRepository
{
    public function tieneViajesAbiertos(int $id): bool;
}
