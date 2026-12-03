<?php
declare(strict_types=1);
namespace SFATSA\Services;
use SFATSA\Config\Aplicacion;

final class BoletoQrService
{
    public static function url(string $identificador): string
    {
        if(!preg_match('/\A[a-f0-9]{64}\z/',$identificador)){throw new \InvalidArgumentException('Identificador inválido.');}
        $url=Aplicacion::url('/?ruta=boletos.verificar&codigo='.$identificador);
        if(!preg_match('~\Ahttps?://~',$url)||strlen($url)>512){throw new ErrorGestionSprint03([], 'Configure APP_URL con el dominio y subdirectorio del sistema antes de emitir boletos.',503);}
        return $url;
    }
    public static function svg(string $identificador): string
    {
        require_once dirname(__DIR__,2).'/dependencies/qr/vendor/autoload.php';
        $options=new \chillerlan\QRCode\QROptions(['outputBase64'=>false,'addQuietzone'=>true,'quietzoneSize'=>4,'eccLevel'=>\chillerlan\QRCode\Common\EccLevel::M,'drawLightModules'=>true,'svgAddXmlHeader'=>false]);
        return (new \chillerlan\QRCode\QRCode($options))->render(self::url($identificador));
    }
}
