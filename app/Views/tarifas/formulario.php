<?php
$titulo=$id===null?'Registrar tarifa':'Actualizar tarifa';$descripcion='Precios claros para cada tramo, con vigencias inclusivas.';$moduloGestion='tarifas';$scriptOperacion=true;
require dirname(__DIR__).'/partials/gestion-inicio.php';
?>
<div class="operation-back"><a class="btn button button--secondary" href="/?ruta=tarifas"><?= $icono('arrow-right') ?> Volver a tarifas</a></div>
<?php if($error!==''):?><div class="sfatsa-alert" role="alert" tabindex="-1"><?= $escapar($error) ?><?php if($id!==null):?> <a class="btn button button--secondary" href="/?ruta=tarifas.editar&amp;id=<?= $id ?>">Consultar de nuevo</a><?php endif;?></div><?php endif;?>
<?php if($opciones['rutas']===[]):?><p class="sfatsa-alert" role="status">No hay rutas y servicios habilitados para registrar tarifas.</p><?php endif;?>
<form class="form-card operation-form" method="post" action="/?ruta=<?= $id===null?'tarifas.registrar':'tarifas.editar&amp;id='.$id ?>" data-operacion-captura data-hoy="<?= $escapar($hoy) ?>" data-fecha-minima="<?= $escapar($fechaInicialMinima) ?>">
    <input type="hidden" name="csrf" value="<?= $escapar($token) ?>">
    <?php if($id!==null):?><input type="hidden" name="version" value="<?= $escapar($version) ?>"><?php endif;?>
    <div class="form-card__header"><h2>Datos de la tarifa</h2><p>Los campos con * son obligatorios. El servicio depende de la ruta seleccionada.</p></div>
    <div class="form-card__body"><div class="form-grid">
        <?php require dirname(__DIR__).'/partials/operacion-campos.php';?>
        <div class="field"><label for="importe">Importe (MXN) *</label><div class="money-control"><span aria-hidden="true">$</span><input class="form-control field__control" id="importe" name="importe" type="text" required inputmode="decimal" maxlength="11" pattern="(?:0|[1-9][0-9]{0,7})(?:[.][0-9]{1,2})?" value="<?= $escapar($valores['importe']) ?>" aria-describedby="importe-ayuda importe-captura<?= isset($errores['importe'])?' importe-error':'' ?>"<?= isset($errores['importe'])?' aria-invalid="true"':'' ?> data-importe><span aria-hidden="true">MXN</span></div>
            <p class="field-help" id="importe-ayuda">De $0.01 a $99,999,999.99. Use punto y hasta dos decimales: 23, 23.5 o 23.50.</p><p class="field-error" id="importe-captura" role="status" aria-live="polite" data-importe-aviso></p>
            <?php if(isset($errores['importe'])):?><p class="field-error" role="alert" id="importe-error"><?= $escapar($errores['importe']) ?></p><?php endif;?>
        </div>
        <div class="operation-date-note"><span class="module-icon"><?= $icono('clock') ?></span><p>Vigencia en horario de Ciudad de México.<br><strong>Desde las 00:00:00 hasta las 23:59:59.</strong></p></div>
        <?php foreach(['fecha_inicial'=>'Fecha inicial','fecha_final'=>'Fecha final']as$campo=>$etiqueta):$minimo=$campo==='fecha_inicial'?$fechaInicialMinima:max($fechaInicialMinima,$valores['fecha_inicial']);?>
        <div class="field"><label for="<?= $campo ?>"><?= $etiqueta ?> *</label><input class="form-control field__control" id="<?= $campo ?>" name="<?= $campo ?>" type="date" required min="<?= $escapar($minimo) ?>" max="9999-12-31" value="<?= $escapar($valores[$campo]) ?>" aria-describedby="<?= $campo ?>-ayuda<?= isset($errores[$campo])?' '.$campo.'-error':'' ?>"<?= isset($errores[$campo])?' aria-invalid="true"':'' ?>>
            <p class="field-help" id="<?= $campo ?>-ayuda"><?= $campo==='fecha_inicial'?($id===null?'Hoy o una fecha futura.':'Una fecha histórica solo puede conservarse sin retroceder la vigencia.'):'Igual o posterior a la fecha inicial; este día está incluido.' ?></p>
            <?php if(isset($errores[$campo])):?><p class="field-error" role="alert" id="<?= $campo ?>-error"><?= $escapar($errores[$campo]) ?></p><?php endif;?>
        </div><?php endforeach;?>
    </div></div>
    <div class="form-card__footer"><a class="btn button button--secondary" href="/?ruta=tarifas"><?= $icono('x') ?> Cancelar</a><button class="btn button button--primary" type="submit"><?= $icono('check-circle') ?> Guardar tarifa</button></div>
</form>
<p class="form-note"><?= $icono('shield-check') ?> Las tarifas asociadas a boletos se conservan. Un nuevo precio requiere una vigencia compatible.</p>
<?php require dirname(__DIR__).'/partials/gestion-fin.php';?>