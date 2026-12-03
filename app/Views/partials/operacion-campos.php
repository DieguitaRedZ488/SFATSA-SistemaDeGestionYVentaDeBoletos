<?php
require __DIR__ . '/operacion-formatos.php';
// IDs de ruta_parada: no se intercambian con IDs del catálogo parada.
$select = static function (string $campo,string $etiqueta,array $filas,string $clave,\Closure $nombre) use ($escapar,$valores,$errores): void {
    $valor=(string)($valores[$campo]??'');
    echo '<div class="field"><label for="'.$campo.'">'.$escapar($etiqueta).' *</label><select class="form-select field__control" required id="'.$campo.'" name="'.$campo.'" aria-describedby="recorrido-ayuda'.(isset($errores[$campo])?' '.$campo.'-error':'').'"'.(isset($errores[$campo])?' aria-invalid="true"':'').'>';
    echo '<option value="">Seleccione una opción</option>';
    if($valor!==''&&!in_array($valor,array_map('strval',array_column($filas,$clave)),true)){echo '<option value="'.$escapar($valor).'" selected disabled>Opción no disponible; seleccione otra</option>';}
    foreach($filas as$f){
        $texto=$nombre($f);
        echo '<option value="'.(int)$f[$clave].'"'.($valor===(string)$f[$clave]?' selected':'').(isset($f['id_ruta'])?' data-ruta="'.(int)$f['id_ruta'].'"':'').(isset($f['id_tipo_servicio'])?' data-tipo="'.(int)$f['id_tipo_servicio'].'"':'').(isset($f['servicio'])?' data-servicio="'.$escapar($f['servicio_codigo']??$f['servicio']).'"':'').(isset($f['orden'])?' data-orden="'.(int)$f['orden'].'"':'').(isset($f['id_parada'])?' data-nombre="'.$escapar($f['nombre']).'"':'').' title="'.$escapar($texto).'">'.$escapar($texto).'</option>';
    }
    echo '</select>';
    if(in_array($campo,['id_ruta','id_origen_ruta_parada','id_destino_ruta_parada'],true)){
        $filaElegida=null;foreach($filas as$f){if((string)$f[$clave]===$valor){$filaElegida=$f;break;}}
        echo '<p class="field-help operation-selected" data-seleccion-completa="'.$campo.'">'.($filaElegida===null?'':$escapar($nombre($filaElegida))).'</p>';
    }
    if(isset($errores[$campo])){echo '<p class="field-error" role="alert" id="'.$campo.'-error">'.$escapar($errores[$campo]).'</p>';}echo '</div>';
};
$rutaElegida=null;foreach($opciones['rutas']as$r){if((string)$r['id_ruta']===(string)($valores['id_ruta']??'')){$rutaElegida=$r;break;}}
$select('id_ruta','Ruta',$opciones['rutas'],'id_ruta',static fn($r)=>$r['codigo'].' · '.$r['nombre']);
?>
<div class="field service-information">
    <label for="servicio_informativo">Tipo de servicio</label>
    <input class="form-control field__control" id="servicio_informativo" value="<?= $escapar($rutaElegida===null?'Seleccione una ruta':$servicioLegible($rutaElegida['servicio'])) ?>" readonly aria-describedby="servicio-ayuda" data-servicio-informativo>
    <input type="hidden" name="id_tipo_servicio" value="<?= $rutaElegida===null?'':(int)$rutaElegida['id_tipo_servicio'] ?>">
    <p class="field-help" id="servicio-ayuda">Asignado por la ruta. Se verifica nuevamente al guardar.</p>
    <?php if(isset($errores['id_tipo_servicio'])):?><p class="field-error" role="alert"><?= $escapar($errores['id_tipo_servicio']) ?></p><?php endif; ?>
</div>
<?php
if($moduloGestion==='tarifas'){
    $rutasNombres=array_column($opciones['rutas'],'nombre','id_ruta');
    $puntos=array_values(array_filter($opciones['puntos'],static fn($p)=>(int)$p['activo']===1&&isset($rutasNombres[$p['id_ruta']])));
    $etiquetaPunto=static fn($p)=>$p['orden'].'. '.$p['nombre'].' · '.$rutasNombres[$p['id_ruta']];
    $select('id_origen_ruta_parada','Origen',$puntos,'id_ruta_parada',$etiquetaPunto);
    $select('id_destino_ruta_parada','Destino',$puntos,'id_ruta_parada',$etiquetaPunto);
}else{
    $select('id_vehiculo','Vehículo disponible',$opciones['vehiculos'],'id_vehiculo',static fn($r)=>$r['numero_economico'].' · '.$r['placa'].' · '.$r['capacidad'].' lugares');
    $select('id_conductor','Conductor disponible',$opciones['conductores'],'id_conductor',static fn($r)=>$r['nombres'].' '.$r['apellidos']);
}
?>
<p class="field-help operation-span" id="recorrido-ayuda">Solo se admiten rutas y recursos habilitados. <?= $moduloGestion==='tarifas'?'El destino debe estar después del origen; los servicios directos usan sus dos extremos.':'' ?></p>
<?php if($moduloGestion==='tarifas'):?><p class="operation-summary operation-span" role="status" aria-live="polite" data-recorrido-resumen>Seleccione una ruta y su trayecto.</p><?php endif; ?>
<noscript><p class="field-help operation-span">Seleccione los puntos de una misma ruta en orden. El servidor obtiene el servicio de la ruta y valida el recorrido al guardar.</p></noscript>
