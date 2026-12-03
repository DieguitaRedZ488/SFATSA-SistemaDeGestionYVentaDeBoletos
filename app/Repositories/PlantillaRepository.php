<?php
declare(strict_types=1);
namespace SFATSA\Repositories;
interface PlantillaRepository
{
    public function listar(): array;
    public function buscar(int $id, bool $bloquear=false): ?array;
    public function ultimaVersion(string $codigo): int;
    public function insertar(array $datos): int;
}
