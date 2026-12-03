<?php // Texto escapado, sin acciones ni reglas de negocio en este componente. ?>
<div class="empty-state" role="status">
    <span class="empty-state__icon" aria-hidden="true"><?= $icono('search') ?></span>
    <h3><?= $escapar($vacioTitulo ?? 'Sin resultados') ?></h3>
    <p><?= $escapar($vacioMensaje ?? 'No hay registros para los filtros seleccionados. Pruebe con otro periodo o ajuste los filtros.') ?></p>
</div>
