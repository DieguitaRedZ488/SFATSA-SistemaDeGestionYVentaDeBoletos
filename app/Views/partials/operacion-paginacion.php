<?php
$paginacion = $paginacion ?? ['pagina' => 1, 'paginas' => 1, 'total' => 0];
$paginaActual = (int) $paginacion['pagina'];
$paginasTotales = (int) $paginacion['paginas'];
if($paginasTotales<=1){return;}
$filtrosPublicos = array_diff_key($filtros, array_flip(['ahora', 'por_pagina']));
$enlacePagina = static fn (int $pagina): string => '/?' . http_build_query(['ruta' => $moduloGestion] + array_replace($filtrosPublicos, ['pagina' => $pagina]));
?>
<div class="operation-pagination">
    <span><?= (int) $paginacion['total'] ?> registros · Página <?= $paginaActual ?> de <?= max(1, $paginasTotales) ?></span>
    <?php if ($paginasTotales > 1): ?><nav aria-label="Paginación de <?= $escapar($moduloGestion) ?>">
        <?php if ($paginaActual > 1): ?><a class="btn button button--secondary" href="<?= $escapar($enlacePagina($paginaActual - 1)) ?>">Anterior</a><?php endif; ?>
        <?php if ($paginaActual < $paginasTotales): ?><a class="btn button button--secondary" href="<?= $escapar($enlacePagina($paginaActual + 1)) ?>">Siguiente</a><?php endif; ?>
    </nav><?php endif; ?>
</div>
