<?php
$titulo='Detalle de viaje';$descripcion='Información operativa y responsables del recorrido.';$moduloGestion='viajes';require dirname(__DIR__).'/partials/gestion-inicio.php';
?>
<div class="operation-back"><a class="btn button button--secondary" href="/?ruta=viajes&amp;vista=<?= $viaje['estado']==='EN_CURSO'?'curso':'historial' ?>"><?= $icono('arrow-right') ?> Volver a viajes</a></div>
<?php require dirname(__DIR__).'/partials/viaje-datos.php';?>
<?php if($viaje['estado']==='EN_CURSO'):?><div class="operation-detail-actions"><a class="btn button button--primary" href="/?ruta=viajes.llegada&amp;id=<?= (int)$viaje['id_viaje'] ?>"><?= $icono('check-circle') ?> Registrar llegada</a></div><?php else:?><p class="form-note">Este registro se conserva como historial y no puede reactivarse ni reutilizarse.</p><?php endif;?>
<?php require dirname(__DIR__).'/partials/gestion-fin.php';?>