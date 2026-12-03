<?php
declare(strict_types=1);
namespace SFATSA\Console;
use SFATSA\Services\ErrorAdministradorInicial;
final class TerminalPosix implements Terminal
{
    private bool $verificada=false;
    private function stty(array $args): string
    {
        $p=@proc_open(['stty',...$args],[0=>STDIN,1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($p)){throw new ErrorAdministradorInicial('TERMINAL');}
        $out=stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        if(proc_close($p)!==0){throw new ErrorAdministradorInicial('TERMINAL');}return trim($out);
    }
    public function verificarEntradaOculta(): void
    {
        if(PHP_OS_FAMILY==='Windows'||!function_exists('proc_open')||!function_exists('stream_isatty')||!stream_isatty(STDIN)||!stream_isatty(STDOUT)){throw new ErrorAdministradorInicial('TERMINAL');}
        $this->stty(['-g']);$this->verificada=true;
    }
    public function leerTexto(string $pregunta): string
    {
        $this->escribir($pregunta);$line=fgets(STDIN,4098);if($line===false||!str_ends_with($line,"\n")){throw new ErrorAdministradorInicial('DATOS');}return rtrim($line,"\r\n");
    }
    public function leerSecreto(string $pregunta): string
    {
        if(!$this->verificada){throw new ErrorAdministradorInicial('TERMINAL');}
        $estado=$this->stty(['-g']);
        if(!preg_match('/\A[0-9a-f:]+\z/i',$estado)){throw new ErrorAdministradorInicial('TERMINAL');}
        try{$this->stty(['-echo']);return $this->leerTexto($pregunta);}finally{$this->stty([$estado]);$this->escribir("\n");}
    }
    public function escribir(string $mensaje,bool $error=false): void {fwrite($error?STDERR:STDOUT,$mensaje);}
}
