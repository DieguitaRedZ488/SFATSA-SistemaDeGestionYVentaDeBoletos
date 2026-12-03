<?php
// Presentación compartida. Los valores internos y los DATETIME no se modifican.
$servicioLegible = static fn (mixed $servicio): string => ['DIRECTO' => 'Directo', 'PARADAS_CONTINUAS' => 'Paradas continuas'][(string) $servicio] ?? (string) $servicio;
$estadosViaje = ['PREPARADO'=>'Preparado','EN_CURSO' => 'En curso', 'FINALIZADO' => 'Finalizado', 'CANCELADO' => 'Cancelado'];
$fechaOperacion = static function (mixed $fecha): string {
    if (!is_string($fecha) || $fecha === '') { return 'Pendiente'; }
    if(preg_match('/\A\d{4}-\d{2}-\d{2}\z/',$fecha)){ $dia=\DateTimeImmutable::createFromFormat('!Y-m-d',$fecha); return $dia!==false&&$dia->format('Y-m-d')===$fecha?$dia->format('d/m/Y'):$fecha; }
    $valor = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $fecha, new \DateTimeZone('America/Mexico_City'));
    return $valor !== false && $valor->format('Y-m-d H:i:s') === $fecha ? $valor->format('d/m/Y · H:i:s') : $fecha;
};
$importeMxn = static function (mixed $importe): string {
    $valor = (string) $importe;
    if (preg_match('/\A([0-9]+)(?:\.([0-9]{1,2}))?\z/', $valor, $partes) !== 1) { return $valor . ' MXN'; }
    return '$ ' . preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $partes[1]) . '.' . str_pad($partes[2] ?? '', 2, '0') . ' MXN';
};
$duracionViaje = static function (array $fila): string {
    if (($fila['estado'] ?? '') !== 'FINALIZADO' || !is_string($fila['salida_real'] ?? null) || !is_string($fila['llegada_real'] ?? null)) { return 'En curso'; }
    try {
        $zona = new \DateTimeZone('America/Mexico_City');
        $segundos = (new \DateTimeImmutable($fila['llegada_real'], $zona))->getTimestamp() - (new \DateTimeImmutable($fila['salida_real'], $zona))->getTimestamp();
        if ($segundos < 0) { return 'Sin duración válida'; }
        return intdiv($segundos, 3600) . ' h ' . intdiv($segundos % 3600, 60) . ' min ' . ($segundos % 60) . ' s';
    } catch (\Throwable) { return 'Sin duración válida'; }
};
