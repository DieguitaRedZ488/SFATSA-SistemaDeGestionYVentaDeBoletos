<?php require __DIR__ . '/iconos.php'; ?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="sfatsa-base" content="<?= $escapar(class_exists(\SFATSA\Config\Aplicacion::class)?rtrim(\SFATSA\Config\Aplicacion::url('/'),'/'):'') ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $escapar($titulo) ?> · SFATSA</title>
    <link rel="stylesheet" href="/assets/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/autenticacion.css">
    <script src="/assets/js/autenticacion.js" defer></script>
    <?php if(in_array($moduloGestion??'',['comercial','reportes'],true)):?><link rel="stylesheet" href="/assets/css/operacion.css"><link rel="stylesheet" href="/assets/css/comercial.css"><script src="/assets/js/comercial.js" defer></script><?php endif;?>
    <?php if(($moduloGestion??'')==='ventas'):?><link rel="stylesheet" href="/assets/css/asientos.css"><link rel="stylesheet" href="/assets/css/operacion.css"><link rel="stylesheet" href="/assets/css/ventas.css"><script src="/assets/js/ventas.js" defer></script><?php endif;?>
    <?php if ($estilosUsuarios ?? false): ?>
        <link rel="stylesheet" href="/assets/css/usuarios.css">
        <script src="/assets/js/usuarios.js" defer></script>
        <script src="/assets/js/presentacion.js" defer></script>
        <script src="/assets/js/normalizacion-nombres.js" defer></script>
    <?php endif; ?>
    <?php if (in_array($moduloGestion ?? '', ['tarifas', 'viajes','plantillas'], true)): ?><link rel="stylesheet" href="/assets/css/operacion.css"><?php endif; ?>
    <?php if ($scriptRutas ?? false): ?><script src="/assets/js/rutas.js" defer></script><?php endif; ?>
    <?php if ($scriptOperacion ?? false): ?><script src="/assets/js/operacion-captura.js" defer></script><?php endif; ?>
    <?php if ($scriptTarifasLote ?? false): ?><script src="/assets/js/tarifas-lote.js" defer></script><?php endif; ?>
    <?php if ($capturaPlacaVehiculo ?? false): ?>
        <link rel="stylesheet" href="/assets/css/vehiculos-placa.css">
        <script src="/assets/js/vehiculos-placa.js" defer></script>
    <?php endif; ?>
<?php if(in_array($moduloGestion??'',['vehiculos','plantillas','viajes'],true)):?><link rel="stylesheet" href="/assets/css/asientos.css"><?php endif;?>
<?php if($scriptAsientos??false):?><script src="/assets/js/asientos.js" defer></script><?php endif;?>
<?php if ($estilosUsuarios ?? false): ?><link rel="stylesheet" href="/assets/css/gestion-compartida.css"><?php endif;?>
</head>
<body class="<?= $escapar($claseBody ?? '') ?>">
