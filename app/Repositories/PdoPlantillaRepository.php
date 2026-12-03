<?php
declare(strict_types=1);
namespace SFATSA\Repositories;
final class PdoPlantillaRepository extends PdoRepositorioHU04 implements PlantillaRepository
{
    public function listar(): array { return $this->consulta('SELECT * FROM plantilla_distribucion ORDER BY codigo,version DESC')->fetchAll(); }
    public function buscar(int $id,bool $bloquear=false): ?array
    {
        if($bloquear){$this->transaccion();}
        $fila=$this->consulta('SELECT * FROM plantilla_distribucion WHERE id_plantilla=:id'.($bloquear?' FOR UPDATE':''),['id'=>$id])->fetch();
        return $fila===false?null:$fila;
    }
    public function ultimaVersion(string $codigo): int
    {
        $this->transaccion();
        $filas=$this->consulta('SELECT version FROM plantilla_distribucion WHERE codigo=:codigo ORDER BY version DESC FOR UPDATE',['codigo'=>$codigo])->fetchAll(\PDO::FETCH_COLUMN);
        return (int)($filas[0]??0);
    }
    public function insertar(array $datos): int
    {
        return $this->insertarId('INSERT INTO plantilla_distribucion (codigo,version,nombre,marca,modelo,capacidad,distribucion,demostrativa,fecha_creacion,id_usuario) VALUES (:codigo,:version,:nombre,:marca,:modelo,:capacidad,:distribucion,:demostrativa,:fecha_creacion,:id_usuario)',$datos);
    }
}
