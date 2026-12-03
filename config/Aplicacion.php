<?php
declare(strict_types=1);
namespace SFATSA\Config;
final class Aplicacion
{
    private static string $base='';
    private static bool $aceptacion=false;
    public static function aceptacion(): bool {return self::$aceptacion;}
    public static function configurar(Environment $env): void
    {
        self::$aceptacion=$env->get('APP_ENV','')==='acceptance';
        $url=$env->get('APP_URL','');
        if($url===''){self::$base='';return;}
        $p=parse_url($url);
        if($p===false||!in_array($p['scheme']??'',['http','https'],true)||empty($p['host'])||isset($p['user'],$p['pass'])||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment'])||preg_match('/[\x00-\x20<>"\'\\\\]/',$url)||str_contains($p['path']??'','..')){throw new \RuntimeException('APP_URL no válida.');}
        self::$base=rtrim($url,'/');
    }
    public static function url(string $ruta): string
    {
        if(!str_starts_with($ruta,'/')||str_starts_with($ruta,'//')){throw new \InvalidArgumentException('Ruta interna no válida.');}
        return self::$base.$ruta;
    }
    public static function basePath(): string {return rtrim((string)(parse_url(self::$base,PHP_URL_PATH)??''),'/').'/';}
    public static function https(): bool {return str_starts_with(self::$base,'https://');}
    public static function html(string $html): string
    {
        if(self::$base===''){return $html;}
        $base=htmlspecialchars(self::$base,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        return preg_replace_callback('~\b(href|src|action)=("|\')(/(?!/)[^"\']*)\2~i',static fn($m)=>$m[1].'='.$m[2].$base.$m[3].$m[2],$html)??$html;
    }
}
