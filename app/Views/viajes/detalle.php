<?php
$titulo='Detalle y disponibilidad de viaje';$descripcion='Consulte el recorrido, la distribución histórica y la ocupación por trayecto.';$moduloGestion='viajes';$scriptAsientos=true;require dirname(__DIR__).'/partials/gestion-inicio.php';
?>
<a class="btn button button--secondary" href="/?ruta=viajes">Volver a viajes</a>
<?php require dirname(__DIR__).'/partials/viaje-datos.php';?>
<?php if($usuario->rol!=='CAJERO'):?><div class="operation-detail-actions"><?php if($viaje['estado']==='PREPARADO'):?><a class="btn button button--primary" href="/?ruta=viajes.salida&amp;id=<?= (int)$viaje['id_viaje'] ?>">Confirmar salida</a><?php if($usuario->rol==='ADMINISTRADOR'):?><a class="btn button button--secondary" href="/?ruta=viajes.cancelar&amp;id=<?= (int)$viaje['id_viaje'] ?>">Cancelar viaje</a><?php endif;?><?php elseif($viaje['estado']==='EN_CURSO'):?><a class="btn button button--primary" href="/?ruta=viajes.llegada&amp;id=<?= (int)$viaje['id_viaje'] ?>">Registrar llegada</a><?php endif;?></div><?php endif;?>
<section class="form-card"><div class="form-card__header"><h2>Disponibilidad por trayecto</h2></div><div class="form-card__body">
<?php if($disponibilidad['configurada']):?>
<form method="get" action="/" data-trayecto-consulta><input type="hidden" name="ruta" value="viajes.detalle"><input type="hidden" name="id" value="<?= (int)$viaje['id_viaje'] ?>"><div class="form-grid">
<?php foreach(['origen'=>'Origen','destino'=>'Destino']as$c=>$label):?><div class="field"><label for="<?= $c ?>"><?= $label ?></label><select class="form-select field__control" name="<?= $c ?>" id="<?= $c ?>" data-trayecto-select><?php foreach($disponibilidad['puntos']as$p):$orden=(int)$p['orden'];if(($disponibilidad['recorrido']['servicio_codigo']??'')==='DIRECTO'&&$orden!==($c==='origen'?1:count($disponibilidad['puntos'])))continue;?><option value="<?= $orden ?>"<?= $disponibilidad[$c]===$orden?' selected':'' ?>><?= $escapar($p['nombre']) ?></option><?php endforeach;?></select></div><?php endforeach;?></div><button class="btn button button--secondary" type="submit">Consultar trayecto</button></form>
<?php endif;?>
<?php require dirname(__DIR__).'/partials/asientos-mapa.php';?>
<?php if($disponibilidad['configurada']):?><h3>Ocupación por segmento</h3><ul><?php foreach($disponibilidad['segmentos']as$t=>$cantidad):?><li><?= $escapar($disponibilidad['puntos'][$t-1]['nombre'].' → '.$disponibilidad['puntos'][$t]['nombre']) ?>: <?= $cantidad ?> / <?= $disponibilidad['capacidad'] ?> asientos</li><?php endforeach;?></ul><p class="form-note">Ocupación calculada con los boletos registrados. Los indicadores de ventas e ingresos se incorporarán en el Sprint V.</p><?php endif;?></div></section>
<?php require dirname(__DIR__).'/partials/gestion-fin.php';?>
