<?php
$titulo='Plantillas de asientos';$descripcion='Distribuciones reutilizables. Cada modificación crea una versión nueva.';$moduloGestion='plantillas';require dirname(__DIR__).'/partials/gestion-inicio.php';
?>
<?php if($exito!==''):?><p class="sfatsa-alert sfatsa-alert--exito" role="status"><?= $escapar($exito) ?></p><?php endif;?>
<div class="toolbar"><a class="btn button button--primary" href="/?ruta=plantillas.registrar"><?= $icono('plus') ?> Crear plantilla</a></div>
<section class="table-card"><div class="table-responsive"><table class="table usuarios-table"><caption>Versiones conservadas de las distribuciones</caption><thead><tr><th>Plantilla</th><th>Compatibilidad</th><th>Capacidad comercial</th><th>Tipo</th><th>Acciones</th></tr></thead><tbody>
<?php foreach($plantillas as$p):?><tr><td><?= $escapar($p['nombre']) ?><br><?= $escapar($p['codigo']) ?> · v<?= (int)$p['version'] ?></td><td><?= $escapar($p['marca'].' '.$p['modelo']) ?></td><td><?= (int)$p['capacidad'] ?> pasajeros</td><td><?= (int)$p['demostrativa']===1?'Demostrativa · no utilizable para verificar unidades':'Configuración personalizada' ?></td><td><a class="btn button button--secondary" href="/?ruta=plantillas.registrar&amp;id=<?= (int)$p['id_plantilla'] ?>">Ver / crear versión</a></td></tr><?php endforeach;?>
<?php if(!$plantillas):?><tr><td colspan="5">No hay plantillas. Cree una configuración basada en la inspección física de la unidad.</td></tr><?php endif;?></tbody></table></div></section>
<p class="form-note">Marca y modelo no determinan una capacidad oficial. Toyota Hiace, Nissan Urvan, Mercedes-Benz Sprinter y Volkswagen Crafter pueden tener distintas configuraciones.</p>
<?php require dirname(__DIR__).'/partials/gestion-fin.php';?>
