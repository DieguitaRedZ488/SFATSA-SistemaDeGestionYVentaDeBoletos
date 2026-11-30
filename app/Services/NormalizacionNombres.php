<?php

declare(strict_types=1);

namespace SFATSA\Services;

/** Sólo nombres personales y de catálogos; nunca identificadores ni contraseñas. */
final class NormalizacionNombres
{
    public static function convertir(string $valor): string
    {
        // El servicio del dominio valida UTF-8 y caracteres permitidos antes de llamar.
        if (class_exists(\Normalizer::class)) {
            $valor = \Normalizer::normalize($valor, \Normalizer::FORM_C) ?: $valor;
        }
        $valor = preg_replace('/[\s\p{Z}]+/u', ' ', $valor) ?? $valor;
        return mb_strtoupper(trim($valor), 'UTF-8');
    }
}
