<?php
declare(strict_types=1);
namespace SFATSA\Console;
use PDO;
final class InstaladorEsquema
{
    /** Installs into the explicitly selected, existing EMPTY DB, including shared hosting prefixes. */
    public static function instalar(PDO $db,string $archivo): void
    {
        if(!$db->query('SELECT DATABASE()')->fetchColumn()||(int)$db->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn()!==0){throw new \RuntimeException('La instalación requiere una base seleccionada y vacía.');}
        $version=$db->query('SELECT VERSION()')->fetchColumn();
        preg_match('/\d+\.\d+\.\d+/',$version,$m);
        if(!$m||version_compare($m[0],str_contains($version,'MariaDB')?'10.6.0':'8.0.16','<')){throw new \RuntimeException('Se requiere MariaDB 10.6+ o MySQL 8.0.16+.');}
        $sql=preg_replace('/^--.*$/m','',file_get_contents($archivo));
        $sql=preg_replace('/CREATE DATABASE sfatza\s+CHARACTER SET utf8mb4\s+COLLATE utf8mb4_unicode_ci\s*;/','',$sql,1,$n);
        if($n!==1){throw new \RuntimeException('Inicializador no reconocido.');}
        $sql=preg_replace('/\bUSE sfatza\s*;/','',$sql,1,$n);
        if($n!==1){throw new \RuntimeException('Selección de base no reconocida.');}
        foreach(explode(';',$sql)as$statement){if(trim($statement)!==''){$db->exec($statement);}}
    }
}
