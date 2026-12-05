<?php

declare(strict_types=1);

/**
 * Alta o edición de un registro. Delega cada campo al componente 'campo'.
 *
 * Props:
 *   m           string  Url del módulo
 *   cfg         array   Configuración de la tabla
 *   registro    array   Valores actuales (vacío en un alta)
 *   errores     array   columna => mensaje de lo que no pasó la validación
 *   id          int     0 en un alta
 *   filtros     array   Búsqueda activa, para conservarla al volver
 *   urlListado  string  A dónde va "Cancelar"
 */

$nuevo  = $id === 0;
$accion = $nuevo
    ? urlModulo($m, ['accion' => 'nuevo', 'f' => $filtros])
    : urlModulo($m, ['accion' => 'editar', 'id' => $id, 'f' => $filtros]);
?>

<h1><?= $nuevo ? 'Nuevo' : 'Editar' ?> — <?= e($cfg['etiqueta']) ?></h1>

<?php // novalidate: la validación es la del servidor, que avisa de todos los campos a la vez. ?>
<form method="post" action="<?= e($accion) ?>" novalidate>
    <input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">

    <?php foreach ($cfg['campos'] as $col => $campo): ?>
        <?php // En un alta, el orden lo pone crear() al final de su grupo.
        if ($nuevo && isset($campo['al_final_de'])) {
            continue;
        } ?>
        <?php componente('campo', [
            'col'   => $col,
            'campo' => $campo,
            // Un hash nunca se devuelve al formulario: el campo va en blanco y
            // vacío significa "no cambiar". Un 'pares' que vuelve de un POST
            // con error es array: se le pasa tal cual para no perder las filas.
            'valor' => match (true) {
                !empty($campo['hash'])          => '',
                is_array($registro[$col] ?? '') => $registro[$col],
                default                         => (string) ($registro[$col] ?? ''),
            },
            'nuevo' => $nuevo,
            'error' => $errores[$col] ?? '',
        ]); ?>
    <?php endforeach; ?>

    <div class="acciones-form">
        <button type="submit" class="boton">Guardar</button>
        <a href="<?= e($urlListado) ?>">Cancelar</a>
    </div>
</form>
