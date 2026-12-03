<?php
declare(strict_types=1);
// Decode the QR actually rendered by Chrome at its 58 mm ticket size.
ini_set('display_errors','0');ini_set('log_errors','0');ini_set('zend.exception_ignore_args','1');
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
try{
    require_once dirname(__DIR__).'/dependencies/qr/vendor/autoload.php';
    $dir=$argv[1]??'';$real=realpath($dir);if($real===false||!is_file($real.'/qr-captura58.png')||!is_file($real.'/qr-url.txt')){throw new RuntimeException();}
    $decoded=(string)(new chillerlan\QRCode\QRCode())->readFromFile($real.'/qr-captura58.png');
    if(!hash_equals(file_get_contents($real.'/qr-url.txt'),$decoded)){throw new RuntimeException();}
    echo "QR capturado a 32 mm: URL configurada decodificada correctamente.\n";
}catch(Throwable){fwrite(STDERR,"Falló la lectura del QR capturado.\n");exit(1);}
