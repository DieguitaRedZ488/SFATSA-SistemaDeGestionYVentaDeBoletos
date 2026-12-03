<?php

declare(strict_types=1);

namespace SFATSA\Services;

use SFATSA\Models\UsuarioAutenticado;

final class AutorizacionService
{
    public function puedeConsultarViajes(UsuarioAutenticado $usuario): bool
    {
        return in_array($usuario->rol,['ADMINISTRADOR','CHECADORA','CAJERO'],true);
    }
    public function puedeControlarViajes(UsuarioAutenticado $usuario): bool
    {
        return in_array($usuario->rol, ['CHECADORA', 'ADMINISTRADOR'], true);
    }

    public function puedeGestionar(UsuarioAutenticado $usuario): bool
    {
        return $usuario->rol === 'ADMINISTRADOR';
    }
}
