<?php
declare(strict_types=1);
namespace SFATSA\Services;
final class RegistroSeguro
{
    /** Never persist exception messages, arguments, SQL, credentials or request bodies. */
    public static function error(string $evento,\Throwable $error): void
    {
        try{
            if(!preg_match('/\A[a-z0-9_]{1,50}\z/',$evento)){return;}
            $dir=dirname(__DIR__,2).'/logs';if(!is_dir($dir)&&!@mkdir($dir,0700,true)){return;}
            $linea=json_encode(['fecha_utc'=>gmdate('c'),'evento'=>$evento,'tipo'=>$error instanceof \PDOException?'persistencia':'aplicacion','referencia'=>bin2hex(random_bytes(8))],JSON_THROW_ON_ERROR)."\n";
            @file_put_contents($dir.'/operaciones.log',$linea,FILE_APPEND|LOCK_EX);
        }catch(\Throwable){/* Logging must not expose or replace an operational error. */}
    }
}
