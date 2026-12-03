<?php

declare(strict_types=1);

namespace SFATSA\Repositories;

use PDO;
use RuntimeException;

final class PdoVehiculoRepository implements VehiculoSprint04Repository
{
    private const COLUMNAS = 'id_vehiculo, numero_economico, placa, descripcion, capacidad, estado, marca, modelo, anio, id_plantilla, configuracion_verificada, fecha_verificacion, id_usuario_verificacion';

    public function __construct(private readonly PDO $connection)
    {
    }

    public function listar(string $busqueda): array
    {
        $sql = 'SELECT ' . self::COLUMNAS . ' FROM vehiculo';
        $parametros = [];
        if ($busqueda !== '') {
            $patron = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $busqueda) . '%';
            $sql .= " WHERE (placa LIKE :placa ESCAPE '!' OR numero_economico LIKE :economico ESCAPE '!')";
            $parametros = ['placa' => $patron, 'economico' => $patron];
        }
        $statement = $this->connection->prepare($sql . ' ORDER BY numero_economico, id_vehiculo');
        $statement->execute($parametros);
        return $statement->fetchAll();
    }

    public function buscar(int $idVehiculo, bool $bloquear = false): ?array
    {
        $statement = $this->connection->prepare(
            'SELECT ' . self::COLUMNAS . ' FROM vehiculo WHERE id_vehiculo = :id_vehiculo LIMIT 1'
            . ($bloquear ? ' FOR UPDATE' : '')
        );
        $statement->execute(['id_vehiculo' => $idVehiculo]);
        $fila = $statement->fetch();
        return $fila === false ? null : $fila;
    }

    public function existePlaca(string $placa, ?int $excepto = null): bool
    {
        return $this->existe('placa', $placa, $excepto);
    }

    public function existeNumeroEconomico(string $numeroEconomico, ?int $excepto = null): bool
    {
        return $this->existe('numero_economico', $numeroEconomico, $excepto);
    }

    /** La columna procede exclusivamente de los dos métodos de este repositorio. */
    private function existe(string $columna, string $valor, ?int $excepto): bool
    {
        $sql = 'SELECT id_vehiculo FROM vehiculo WHERE ' . $columna . ' = :valor';
        $parametros = ['valor' => $valor];
        if ($excepto !== null) {
            $sql .= ' AND id_vehiculo <> :excepto';
            $parametros['excepto'] = $excepto;
        }
        $statement = $this->connection->prepare($sql . ' LIMIT 1');
        $statement->execute($parametros);
        return $statement->fetch() !== false;
    }

    public function insertar(array $datos): void
    {
        $campos=['numero_economico','placa','descripcion','capacidad','estado'];
        if(array_key_exists('configuracion_verificada',$datos)){$campos=[...$campos,...array_keys($this->configuracion($datos))];$datos=array_replace($datos,$this->configuracion($datos));}
        $parametros=array_intersect_key($datos,array_flip($campos));
        $statement=$this->connection->prepare('INSERT INTO vehiculo ('.implode(',',$campos).') VALUES (:'.implode(',:',$campos).')');
        $statement->execute($parametros);
        if($statement->rowCount()!==1){throw new RuntimeException('Operación no disponible.');}
    }

    public function actualizar(int $idVehiculo,array $datos): void
    {
        $campos=['numero_economico','placa','descripcion','capacidad'];
        // Omitted metadata must remain unchanged for existing repository callers.
        if(array_key_exists('configuracion_verificada',$datos)){$campos=[...$campos,...array_keys($this->configuracion($datos))];$datos=array_replace($datos,$this->configuracion($datos));}
        $asignaciones=array_map(static fn($c)=>$c.' = :'.$c,$campos);
        $statement=$this->connection->prepare('UPDATE vehiculo SET '.implode(', ',$asignaciones).' WHERE id_vehiculo = :id_vehiculo');
        $statement->execute(array_intersect_key($datos,array_flip($campos))+['id_vehiculo'=>$idVehiculo]);
    }

    public function cambiarEstado(int $idVehiculo, string $nuevoEstado, string $estadoAnterior): void
    {
        $statement = $this->connection->prepare(
            'UPDATE vehiculo SET estado = :nuevo WHERE id_vehiculo = :id_vehiculo AND estado = :anterior'
        );
        $statement->execute(['nuevo' => $nuevoEstado, 'id_vehiculo' => $idVehiculo, 'anterior' => $estadoAnterior]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('Operación no disponible.');
        }
    }

    public function dependenciasVerificadas(): bool
    {
        $statement = $this->connection->prepare(
            'SELECT k.TABLE_NAME, k.COLUMN_NAME, r.DELETE_RULE'
            . ' FROM information_schema.KEY_COLUMN_USAGE k'
            . ' INNER JOIN information_schema.REFERENTIAL_CONSTRAINTS r'
            . ' ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME'
            . ' AND r.TABLE_NAME = k.TABLE_NAME'
            . ' WHERE k.CONSTRAINT_SCHEMA = DATABASE() AND k.REFERENCED_TABLE_NAME = :tabla'
            . ' AND k.REFERENCED_COLUMN_NAME IS NOT NULL'
        );
        $statement->execute(['tabla' => 'vehiculo']);
        $reales = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $fila) {
            $clave = $fila['TABLE_NAME'] . '.' . $fila['COLUMN_NAME'];
            if (!in_array($clave, ['mantenimiento.id_vehiculo', 'viaje.id_vehiculo'], true)
                || !in_array(strtoupper((string) $fila['DELETE_RULE']), ['RESTRICT', 'NO ACTION'], true)) {
                return false;
            }
            $reales[] = $clave;
        }
        sort($reales);
        return $reales === ['mantenimiento.id_vehiculo', 'viaje.id_vehiculo'];
    }

    public function tieneViajes(int $idVehiculo): bool
    {
        $statement = $this->connection->prepare('SELECT id_viaje FROM viaje WHERE id_vehiculo = :id LIMIT 1');
        $statement->execute(['id' => $idVehiculo]);
        return $statement->fetch() !== false;
    }
    private function configuracion(array $d): array
    {
        return array_replace(['marca'=>null,'modelo'=>null,'anio'=>null,'id_plantilla'=>null,'configuracion_verificada'=>0,'fecha_verificacion'=>null,'id_usuario_verificacion'=>null],array_intersect_key($d,array_flip(['marca','modelo','anio','id_plantilla','configuracion_verificada','fecha_verificacion','id_usuario_verificacion'])));
    }
    public function tieneViajesAbiertos(int $id): bool
    {
        $st=$this->connection->prepare("SELECT id_viaje FROM viaje WHERE id_vehiculo=:id AND estado IN ('PREPARADO','EN_CURSO') LIMIT 1 FOR UPDATE");$st->execute(['id'=>$id]);return $st->fetch()!==false;
    }

    public function tieneMantenimientos(int $idVehiculo): bool
    {
        $statement = $this->connection->prepare('SELECT id_mantenimiento FROM mantenimiento WHERE id_vehiculo = :id LIMIT 1');
        $statement->execute(['id' => $idVehiculo]);
        return $statement->fetch() !== false;
    }

    public function eliminar(int $idVehiculo): void
    {
        if (!$this->connection->inTransaction()) {
            throw new RuntimeException('Operación no disponible.');
        }
        $statement = $this->connection->prepare('DELETE FROM vehiculo WHERE id_vehiculo = :id');
        $statement->execute(['id' => $idVehiculo]);
        if ($statement->rowCount() !== 1) {
            throw new RuntimeException('Operación no disponible.');
        }
    }
}
