<?php

declare(strict_types=1);

namespace SFATSA\Http;

use InvalidArgumentException;

final class Respuesta
{
    public function __construct(
        public readonly string $cuerpo,
        public readonly int $estado = 200,
        public readonly array $cabeceras = []
    ) {
    }

    public static function redirigir(string $destino): self
    {
        if (!in_array($destino, ['/', '/?ruta=inicio', '/?ruta=usuarios', '/?ruta=conductores', '/?ruta=vehiculos',
            '/?ruta=paradas', '/?ruta=tipos-servicio', '/?ruta=rutas', '/?ruta=tarifas', '/?ruta=viajes','/?ruta=plantillas'], true)) {
            throw new InvalidArgumentException('Destino de redirección no permitido.');
        }
        return new self('', 303, ['Location' => class_exists(\SFATSA\Config\Aplicacion::class)?\SFATSA\Config\Aplicacion::url($destino):$destino]);
    }

    public function enviar(): void
    {
        http_response_code($this->estado);
        foreach ($this->cabeceras as $nombre => $valor) {
            header($nombre . ': ' . $valor);
        }
        echo $this->cuerpo;
    }
}
