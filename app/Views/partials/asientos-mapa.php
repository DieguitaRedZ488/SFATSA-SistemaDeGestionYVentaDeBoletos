<?php
// Receives a validated $disponibilidad; all presentation values are escaped.
if(!($disponibilidad['configurada']??false)):?><p class="sfatsa-alert" role="status"><?= $escapar($disponibilidad['mensaje']??'No hay configuración histórica disponible.') ?></p><?php else:
$mapa=$disponibilidad['distribucion'];$columnas=max(array_column($mapa,'columna'));
?>
<div class="seat-legend"><span class="seat-key seat-key--libre">Disponible</span><span class="seat-key seat-key--ocupado">Ocupado</span><span>Conductor / pasillo / puerta</span></div>
<p role="status" aria-live="polite"><strong><?= count($disponibilidad['disponibles']) ?></strong> disponibles · <strong><?= count($disponibilidad['ocupados']) ?></strong> ocupados para este trayecto · <?= $disponibilidad['capacidad'] ?> lugares comerciales</p>
<div class="seat-scroll" tabindex="0" role="region" aria-label="Distribución histórica del vehículo"><div class="seat-map seat-cols-<?= $columnas ?>">
<?php foreach($mapa as$celda):$asiento=$celda['tipo']==='ASIENTO';$ocupado=$asiento&&in_array($celda['numero'],$disponibilidad['ocupados'],true);$label=$asiento?'Asiento '.$celda['numero'].($ocupado?' ocupado':' disponible'):['CONDUCTOR'=>'Conductor','PASILLO'=>'Pasillo','PUERTA'=>'Puerta'][$celda['tipo']];?>
<div class="seat-cell seat-row-<?= $celda['fila'] ?> seat-col-<?= $celda['columna'] ?> <?= $asiento?($ocupado?'seat--ocupado':'seat--libre'):'seat--elemento' ?>" aria-label="<?= $escapar($label) ?>"><span><?= $escapar($asiento?(string)$celda['numero']:['CONDUCTOR'=>'Conductor','PASILLO'=>'Pasillo','PUERTA'=>'Puerta'][$celda['tipo']]) ?></span><?php if($asiento):?><span class="seat-state"><?= $ocupado?'Ocupado':'Disponible' ?></span><?php endif;?></div>
<?php endforeach;?></div></div>
<p class="form-note">Consulta informativa. Los asientos no se reservan al consultar o seleccionar el trayecto.</p>
<?php endif;?>
