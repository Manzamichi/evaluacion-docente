<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/helpers/validation.php';
require_once __DIR__ . '/helpers/html.php';

/**
 * Devuelve la configuración de todas las tablas declaradas en tables.php.
 */
function tablas(): array
{
    static $tablas = null;

    return $tablas ??= require __DIR__ . '/tables.php';
}

/**
 * Configuración de una tabla. Es también la whitelist: una tabla que no esté
 * declarada en tables.php no se puede consultar desde la URL.
 */
function tablaConfig(string $tabla): array
{
    $tablas = tablas();

    if (!isset($tablas[$tabla])) {
        throw new InvalidArgumentException("Tabla no permitida: {$tabla}");
    }

    return $tablas[$tabla];
}

/**
 * Escapa un identificador SQL (tabla o columna).
 *
 * PDO no permite parametrizar identificadores, así que se interpolan. Todos
 * los identificadores salen de tables.php, nunca directo del request, y aquí
 * se valida el formato como segunda barrera.
 */
function ident(string $nombre): string
{
    if (preg_match('/^[a-zA-Z0-9_]+$/', $nombre) !== 1) {
        throw new InvalidArgumentException("Identificador inválido: {$nombre}");
    }

    return "`{$nombre}`";
}

/**
 * Filtra lo que llega en $_GET['f'] a las columnas que la tabla realmente
 * lista. Una columna que no esté en 'listar' se descarta en silencio, igual
 * que un valor vacío (un input en blanco no debe filtrar nada).
 */
function filtrosDesde(array $cfg, array $entrada): array
{
    $filtros = [];

    foreach ($cfg['listar'] as $col) {
        $valor = trim((string) ($entrada[$col] ?? ''));

        if ($valor !== '') {
            $filtros[$col] = $valor;
        }
    }

    return $filtros;
}

/**
 * Columnas de auditoría que tiene toda tabla no pivote. Las llena crear(),
 * actualizar() y MySQL; nunca se muestran ni se exportan.
 */
const COLUMNAS_AUDITORIA = ['creado_en', 'creado_por', 'editado_en', 'editado_por'];

/**
 * Columnas que el detalle nunca muestra: las de auditoría, las que se guardan
 * con hash y las que la tabla marque en 'ocultar'.
 *
 * @return string[]
 */
function columnasOcultas(array $cfg): array
{
    $ocultas = [...COLUMNAS_AUDITORIA, ...($cfg['ocultar'] ?? [])];

    foreach ($cfg['campos'] ?? [] as $col => $campo) {
        if (!empty($campo['hash'])) {
            $ocultas[] = $col;
        }
    }

    return array_values(array_unique($ocultas));
}

/**
 * Columnas que la tabla tiene en la base, menos las ocultas.
 *
 * Es lo que pide el SELECT del listado: el panel de detalle muestra más
 * columnas de las que caben en la tabla, pero las sensibles no se filtran en la
 * plantilla, se quedan fuera de la consulta. Un hash que nunca sale de la base
 * no se puede escapar por una vista mal escrita.
 *
 * @return string[]
 */
function columnasDetalle(PDO $pdo, string $tabla, array $cfg): array
{
    static $cache = [];

    if (isset($cache[$tabla])) {
        return $cache[$tabla];
    }

    $columnas = $pdo->query('SHOW COLUMNS FROM ' . ident($tabla))->fetchAll(PDO::FETCH_COLUMN);

    return $cache[$tabla] = array_values(array_diff($columnas, columnasOcultas($cfg)));
}

/**
 * Arma el WHERE de una búsqueda. Devuelve ['sql' => ..., 'valores' => [...]].
 *
 * Los nombres de columna pasan por ident(); los valores van siempre como
 * marcadores. Los comodines de LIKE se escapan para que buscar "100%" o "a_b"
 * encuentre el texto literal y no cualquier cosa.
 */
function clausulaWhere(array $filtros, array $expresiones = []): array
{
    if ($filtros === []) {
        return ['sql' => '', 'valores' => []];
    }

    $condiciones = [];
    $valores     = [];

    foreach ($filtros as $col => $valor) {
        $condiciones[] = ($expresiones[$col] ?? ident($col)) . " LIKE ? ESCAPE '\\\\'";
        $valores[]     = '%' . addcslashes($valor, '%_\\') . '%';
    }

    return [
        'sql'     => ' WHERE ' . implode(' AND ', $condiciones),
        'valores' => $valores,
    ];
}

/**
 * Literal SQL entre comillas para valores que salen de tables.php (nunca del
 * request): las etiquetas de un select, que no se pueden mandar como marcador
 * porque forman parte de una expresión que se repite en SELECT y WHERE.
 */
function literalSql(string $valor): string
{
    return "'" . str_replace(['\\', "'"], ['\\\\', "''"], $valor) . "'";
}

/**
 * Expresiones SQL que cambian lo que el listado muestra y busca, por columna:
 *
 *   - FK ('opciones_de' con 'guarda' => 'id'): el texto del registro apuntado,
 *     el nombre del plan en vez de su id.
 *   - Select fijo con 'texto_en_lista' => true: el texto de 'etiquetas' ('Sí')
 *     en vez del valor guardado ('1').
 *   - 'calculadas' de la tabla: columnas que no existen en ella y salen de otra
 *     por una FK (el nombre del profesor de una carga). Con 'via' => ['tabla'
 *     => ..., 'fk' => ...] la FK pasa antes por otra tabla (selecciones >
 *     cargas_academicas > profesores).
 *
 * Es solo presentación: la columna guarda el valor real, y el formulario, la
 * exportación y la importación siguen trabajando con él.
 *
 * Las tablas y columnas salen de tables.php (tablaConfig() e ident()), nunca
 * del request.
 *
 * @return array<string, string> columna => expresión SQL
 */
function expresionesFk(string $tabla, array $cfg): array
{
    $expresiones = [];

    foreach ($cfg['campos'] ?? [] as $col => $campo) {
        $origen = $campo['opciones_de'] ?? null;

        if ($origen !== null && ($origen['guarda'] ?? null) === 'id') {
            tablaConfig($origen['tabla']);

            $expresiones[$col] = '(SELECT ' . textoMuestra($origen['muestra'], 'd')
                . ' FROM ' . ident($origen['tabla']) . ' d'
                . ' WHERE d.id = ' . ident($tabla) . '.' . ident($col) . ')';
        } elseif (!empty($campo['texto_en_lista']) && isset($campo['etiquetas'])) {
            $propia = ident($tabla) . '.' . ident($col);
            $casos  = '';

            foreach ($campo['etiquetas'] as $valor => $texto) {
                $casos .= ' WHEN ' . literalSql((string) $valor) . ' THEN ' . literalSql((string) $texto);
            }

            $expresiones[$col] = 'CASE ' . $propia . $casos . ' ELSE CAST(' . $propia . ' AS CHAR) END';
        }
    }

    foreach ($cfg['calculadas'] ?? [] as $col => $calculada) {
        tablaConfig($calculada['tabla']);

        // Con 'via' hay un salto intermedio: la FK vive en la tabla de 'via',
        // no en esta.
        $origenFk = ident($tabla) . '.' . ident($calculada['fk']);

        if (isset($calculada['via'])) {
            tablaConfig($calculada['via']['tabla']);

            $origenFk = '(SELECT v.' . ident($calculada['fk'])
                . ' FROM ' . ident($calculada['via']['tabla']) . ' v'
                . ' WHERE v.id = ' . ident($tabla) . '.' . ident($calculada['via']['fk']) . ')';
        }

        $expresiones[$col] = '(SELECT d.' . ident($calculada['columna'])
            . ' FROM ' . ident($calculada['tabla']) . ' d'
            . ' WHERE d.id = ' . $origenFk . ')';
    }

    return $expresiones;
}

/**
 * Filas por página cuando la tabla no define 'por_pagina' en tables.php.
 */
const FILAS_POR_PAGINA = 10;

/**
 * Listado de una tabla, filtrado y paginado.
 *
 * Devuelve un array con:
 *   filas      Las filas de la página pedida (ya ordenadas por id DESC)
 *   pagina     Número de página efectivo (recortado al rango válido: 1..paginas)
 *   paginas    Total de páginas (mínimo 1, aunque no haya resultados)
 *   total      Registros que coinciden con la búsqueda
 *   porPagina  Filas por página aplicado
 *
 * El COUNT lleva el mismo WHERE que el SELECT: contar la tabla entera daría
 * páginas de más al buscar, y la última saldría vacía.
 */
function listar(PDO $pdo, string $tabla, array $filtros = [], int $pagina = 1): array
{
    $cfg = tablaConfig($tabla);

    // Se piden las columnas del detalle, no solo las de 'listar': el panel las
    // necesita todas y así no hace falta una segunda consulta por fila.
    // Las columnas FK salen como texto (ver expresionesFk()); el resto, tal cual.
    $fk   = expresionesFk($tabla, $cfg);
    $cols = implode(', ', array_map(
        static fn (string $c): string => isset($fk[$c]) ? $fk[$c] . ' AS ' . ident($c) : ident($c),
        columnasDetalle($pdo, $tabla, $cfg)
    ));

    // Las calculadas no son columnas de la tabla: solo existen en el SELECT.
    foreach (array_keys($cfg['calculadas'] ?? []) as $col) {
        $cols .= ', ' . $fk[$col] . ' AS ' . ident($col);
    }

    $where = clausulaWhere(filtrosDesde($cfg, $filtros), $fk);

    $porPagina = max(1, (int) ($cfg['por_pagina'] ?? FILAS_POR_PAGINA));

    $stmt = $pdo->prepare('SELECT COUNT(*) FROM ' . ident($tabla) . $where['sql']);
    $stmt->execute($where['valores']);

    $total   = (int) $stmt->fetchColumn();
    $paginas = max(1, (int) ceil($total / $porPagina));
    $pagina  = max(1, min($pagina, $paginas));
    $offset  = ($pagina - 1) * $porPagina;

    $stmt = $pdo->prepare(
        'SELECT ' . $cols . ' FROM ' . ident($tabla) . $where['sql']
        . ' ORDER BY id DESC LIMIT ? OFFSET ?'
    );

    // LIMIT/OFFSET no aceptan marcadores en modo emulado, así que se bindean
    // explícitamente como enteros (los valores ya son ints calculados aquí).
    // Al mezclarlos con los de la búsqueda hay que numerar a mano: los del
    // WHERE van primero y en el mismo orden en que se armaron.
    $posicion = 1;

    foreach ($where['valores'] as $valor) {
        $stmt->bindValue($posicion++, $valor);
    }

    $stmt->bindValue($posicion++, $porPagina, PDO::PARAM_INT);
    $stmt->bindValue($posicion, $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'filas'     => $stmt->fetchAll(),
        'pagina'    => $pagina,
        'paginas'   => $paginas,
        'total'     => $total,
        'porPagina' => $porPagina,
    ];
}

/**
 * Todas las filas que coinciden con la búsqueda, sin paginar, para exportarlas.
 *
 * Devuelve el statement en vez de un array: el CSV se escribe fila por fila, así
 * que una tabla grande no tiene por qué caber entera en memoria.
 *
 * Pide las mismas columnas que el listado, o sea columnasDetalle(): las que
 * llevan 'hash' o están en 'ocultar' se quedan fuera del SELECT y por lo tanto
 * tampoco pueden salir en el archivo.
 */
function exportarFilas(PDO $pdo, string $tabla, array $filtros = []): PDOStatement
{
    $cfg = tablaConfig($tabla);

    $cols  = implode(', ', array_map('ident', columnasDetalle($pdo, $tabla, $cfg)));
    // Mismas expresiones que listar(): se exporta lo que la búsqueda mostró.
    $where = clausulaWhere(filtrosDesde($cfg, $filtros), expresionesFk($tabla, $cfg));

    $stmt = $pdo->prepare(
        'SELECT ' . $cols . ' FROM ' . ident($tabla) . $where['sql'] . ' ORDER BY id DESC'
    );
    $stmt->execute($where['valores']);

    return $stmt;
}

/**
 * Tope de filas de una importación. Un archivo más grande se rechaza entero en
 * vez de dejar la petición corriendo hasta que se acabe el tiempo o la memoria.
 */
const MAX_FILAS_CSV = 5000;

/**
 * Lee un archivo delimitado (CSV con coma, .txt con pipe) y devuelve sus filas
 * indexadas por columna.
 *
 * La primera línea es el encabezado y decide qué columna es cada una. Cada
 * nombre puede ser la columna tal cual o un alias de $encabezados
 * ('ClaveProfesor' => 'clave'). Las que no estén en $columnas se ignoran (es la
 * whitelist, igual que 'campos' para el formulario), y las líneas en blanco se
 * saltan: un archivo de Excel casi siempre trae una al final.
 *
 * Un archivo que no es UTF-8 válido se lee como Windows-1252, que es como lo
 * guardan Excel y los sistemas escolares en Windows: sin esto, cada acento
 * llegaría a la base como un byte suelto.
 *
 * Solo texto: ni base de datos ni validación. Lo que salga de aquí todavía tiene
 * que pasar por saneaEntrada().
 *
 * @param  string[]              $columnas    Columnas aceptadas
 * @param  array<string, string> $encabezados Alias del archivo => columna
 * @return array<int, array{linea: int, datos: array<string, string>}>
 * @throws InvalidArgumentException si el archivo no se puede leer, no trae
 *                                  encabezado o excede MAX_FILAS_CSV
 */
function leerCsv(string $ruta, array $columnas, string $separador = ',', array $encabezados = []): array
{
    $contenido = @file_get_contents($ruta);

    if ($contenido === false) {
        throw new InvalidArgumentException('No se pudo leer el archivo.');
    }

    if (!mb_check_encoding($contenido, 'UTF-8')) {
        $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
    }

    $manejador = fopen('php://temp', 'r+');
    fwrite($manejador, $contenido);
    rewind($manejador);

    try {
        // El escape se pasa vacío a propósito: es el valor que PHP tomará por
        // defecto y además el correcto. La barra invertida como escape es una
        // invención de PHP que no está en el formato CSV, y con ella una ruta
        // de Windows o un LIKE con "\\" dentro de una celda se leen mal.
        $encabezado = fgetcsv($manejador, null, $separador, '"', '');

        if ($encabezado === false || $encabezado === [null]) {
            throw new InvalidArgumentException('El archivo está vacío.');
        }

        // Excel guarda el CSV con BOM: sin quitarlo la primera columna se
        // llamaría "\xEF\xBB\xBFnombre" y no coincidiría con ninguna.
        $encabezado[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $encabezado[0]);

        $mapa = [];

        foreach ($encabezado as $posicion => $nombre) {
            $nombre = trim((string) $nombre);
            $nombre = $encabezados[$nombre] ?? $nombre;

            if (in_array($nombre, $columnas, true)) {
                $mapa[$posicion] = $nombre;
            }
        }

        if ($mapa === []) {
            throw new InvalidArgumentException(
                'El encabezado no trae ninguna columna conocida. Se esperaba: ' . implode(', ', $columnas) . '.'
            );
        }

        $filas = [];
        $linea = 1;

        while (($fila = fgetcsv($manejador, null, $separador, '"', '')) !== false) {
            $linea++;

            // fgetcsv devuelve [null] en una línea vacía.
            if ($fila === [null] || implode('', array_map('strval', $fila)) === '') {
                continue;
            }

            if (count($filas) >= MAX_FILAS_CSV) {
                throw new InvalidArgumentException(
                    'El archivo trae más de ' . MAX_FILAS_CSV . ' filas. Divídelo en varias partes.'
                );
            }

            $datos = [];

            foreach ($mapa as $posicion => $nombre) {
                $datos[$nombre] = (string) ($fila[$posicion] ?? '');
            }

            $filas[] = ['linea' => $linea, 'datos' => $datos];
        }

        return $filas;
    } finally {
        fclose($manejador);
    }
}

/**
 * Tamaño máximo de un CSV subido. Por encima se rechaza sin abrirlo.
 */
const MAX_BYTES_CSV = 2 * 1024 * 1024;

/**
 * Da de alta en bloque los registros de un archivo subido: .txt separado por
 * pipes (el formato de los sistemas escolares) o .csv separado por comas.
 *
 * Con 'importar' => ['llave' => 'clave'] en tables.php, una fila cuya llave ya
 * existe actualiza ese registro en vez de chocar: el mismo archivo se puede
 * volver a subir cada periodo. Lo que el archivo no trae se queda como estaba.
 *
 * Todo o nada: las altas van dentro de una transacción y basta que una fila no
 * pase la validación para deshacer la carga entera. Una importación a medias es
 * peor que una fallida — nadie sabría en qué fila se quedó.
 *
 * Cada fila pasa por saneaEntrada(), la misma validación del formulario, y por
 * crear(), que escribe `editado_por` sola. No hay atajo por ser carga masiva.
 *
 * @param  array    $archivo Entrada de $_FILES
 * @return string[] Errores encontrados; vacío si se importó todo
 */
function importarCsv(PDO $pdo, string $tabla, array $cfg, array $archivo): array
{
    $error = (int) ($archivo['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        return ['El archivo es demasiado grande.'];
    }

    if ($error !== UPLOAD_ERR_OK) {
        return ['No se recibió ningún archivo. Vuelve a intentarlo.'];
    }

    $ruta = (string) ($archivo['tmp_name'] ?? '');

    // Sin esto, un tmp_name manipulado podría apuntar a cualquier archivo del
    // servidor y volcarlo a la base de datos.
    if (!is_uploaded_file($ruta)) {
        return ['El archivo no se subió correctamente.'];
    }

    if ((int) ($archivo['size'] ?? 0) > MAX_BYTES_CSV) {
        return ['El archivo pasa de ' . (int) (MAX_BYTES_CSV / 1024 / 1024) . ' MB. Divídelo en varias partes.'];
    }

    $importar  = $cfg['importar'] ?? [];
    $llave     = $importar['llave'] ?? null;
    $separador = strtolower(pathinfo((string) ($archivo['name'] ?? ''), PATHINFO_EXTENSION)) === 'txt' ? '|' : ',';

    try {
        $filas = leerCsv($ruta, array_keys($cfg['campos']), $separador, $importar['encabezados'] ?? []);
    } catch (InvalidArgumentException $e) {
        return [$e->getMessage()];
    }

    if ($filas === []) {
        return ['El archivo no trae ninguna fila con datos.'];
    }

    $pdo->beginTransaction();

    try {
        foreach ($filas as $fila) {
            $id      = $llave !== null ? idPorLlave($pdo, $tabla, $llave, $fila['datos'][$llave] ?? '') : 0;
            $entrada = isset($cfg['usuario_propio'])
                ? completaUsuario($cfg, $fila['datos'], $id === 0)
                : $fila['datos'];

            if ($id === 0) {
                crear($pdo, $tabla, saneaEntrada($cfg, $entrada, true));
            } else {
                actualizar($pdo, $tabla, $id, saneaEntrada($cfg, $entrada + obtener($pdo, $tabla, $id), false));
            }
        }

        $pdo->commit();

        return [];
    } catch (InvalidArgumentException $e) {
        $pdo->rollBack();

        return ["Línea {$fila['linea']}: {$e->getMessage()}"];
    } catch (PDOException) {
        $pdo->rollBack();

        return ["Línea {$fila['linea']}: la base de datos rechazó el registro. Revisa que no haya valores duplicados."];
    }
}

/** id del registro cuya columna $llave vale $valor; 0 si no hay. */
function idPorLlave(PDO $pdo, string $tabla, string $llave, string $valor): int
{
    $stmt = $pdo->prepare('SELECT id FROM ' . ident($tabla) . ' WHERE ' . ident($llave) . ' = ? LIMIT 1');
    $stmt->execute([trim($valor)]);

    return (int) $stmt->fetchColumn();
}

/**
 * Completa los campos de usuario que un archivo de importación no trae. El
 * usuario es lo que va antes de la @ del correo, sea cual sea el dominio. En un
 * alta, además, la contraseña genérica y el estado por defecto; al actualizar
 * no se tocan.
 *
 * La contraseña genérica no se usa para entrar de verdad (el login es contra
 * Directorio Activo), pero la columna es obligatoria. Sale del entorno, nunca
 * del repo.
 */
function completaUsuario(array $cfg, array $entrada, bool $esNuevo): array
{
    $correo = trim((string) ($entrada[$cfg['usuario_propio']['correo']] ?? ''));

    if (trim((string) ($entrada['usuario'] ?? '')) === '' && str_contains($correo, '@')) {
        $entrada['usuario'] = strstr($correo, '@', true);
    }

    if (!$esNuevo) {
        return $entrada;
    }

    if (($entrada['password_hash'] ?? '') === '') {
        $generica = (string) getenv('PASSWORD_GENERICA');

        if ($generica === '') {
            throw new InvalidArgumentException('Falta configurar PASSWORD_GENERICA en el servidor.');
        }

        $entrada['password_hash'] = $generica;
    }

    foreach ($cfg['campos'] as $col => $campo) {
        if (!empty($campo['de_usuario']) && isset($campo['defecto']) && ($entrada[$col] ?? '') === '') {
            $entrada[$col] = (string) $campo['defecto'];
        }
    }

    return $entrada;
}

/**
 * Números de página a mostrar: una ventana deslizante centrada en la actual.
 *
 * @return int[]
 */
function ventanaPaginas(int $pagina, int $paginas, int $ventana = 3): array
{
    $desde = max(1, min($pagina - intdiv($ventana, 2), $paginas - $ventana + 1));

    return range($desde, min($paginas, $desde + $ventana - 1));
}

function obtener(PDO $pdo, string $tabla, int $id): ?array
{
    $cfg    = tablaConfig($tabla);
    $propio = $cfg['usuario_propio'] ?? null;

    $stmt = $pdo->prepare('SELECT * FROM ' . ident($tabla) . ' WHERE id = ?');
    $stmt->execute([$id]);
    $fila = $stmt->fetch() ?: null;

    // Los campos 'de_usuario' viven en `usuarios`: el formulario de edición
    // los necesita junto al registro. Nunca el hash.
    if ($fila === null || $propio === null) {
        return $fila;
    }

    $cols = array_keys(array_filter(
        $cfg['campos'],
        static fn (array $campo): bool => !empty($campo['de_usuario']) && empty($campo['hash'])
    ));

    $stmt = $pdo->prepare(
        'SELECT ' . implode(', ', array_map('ident', $cols)) . ' FROM usuarios WHERE id = ?'
    );
    $stmt->execute([$fila[$propio['columna']]]);

    return $fila + ($stmt->fetch() ?: []);
}

/**
 * Nombre de usuario de la sesión, para la columna `editado_por`.
 *
 * Devuelve null cuando no hay sesión (seeder, script de consola): la columna
 * queda en NULL, que es justo lo que significa "no lo hizo nadie desde el
 * sistema". No se toma del request nunca; solo de la sesión.
 */
function usuarioActual(): ?string
{
    return isset($_SESSION['usuario']['usuario'])
        ? (string) $_SESSION['usuario']['usuario']
        : null;
}

/**
 * Columnas con índice UNIQUE, agrupadas por índice. Cada entrada es la lista de
 * columnas que ese índice cubre (una sola en casi todos los casos).
 *
 * Sale de la base, no de tables.php: la restricción vive en el esquema y así no
 * hay dos definiciones que puedan separarse. La PRIMARY KEY entra en el
 * resultado, pero como `id` nunca está entre los datos del formulario,
 * verificaUnicidad() la ignora sola.
 *
 * @return array<string, string[]>
 */
function indicesUnicos(PDO $pdo, string $tabla): array
{
    static $cache = [];

    if (isset($cache[$tabla])) {
        return $cache[$tabla];
    }

    $filas = $pdo->query(
        'SHOW INDEX FROM ' . ident($tabla) . ' WHERE Non_unique = 0'
    )->fetchAll(PDO::FETCH_ASSOC);

    $indices = [];

    foreach ($filas as $fila) {
        $indices[$fila['Key_name']][(int) $fila['Seq_in_index']] = $fila['Column_name'];
    }

    return $cache[$tabla] = array_map('array_values', $indices);
}

/**
 * Comprueba, antes de tocar la base, que ningún valor con restricción UNIQUE
 * choque con un registro ya existente. Al editar se excluye el propio $id.
 *
 * No es solo por dar un mensaje claro: un INSERT que la llave única rechaza
 * consume igual el AUTO_INCREMENT, así que sin esta comprobación cada intento
 * fallido deja un hueco en los ids.
 *
 * @throws InvalidArgumentException si algún valor ya está en uso
 */
function verificaUnicidad(PDO $pdo, string $tabla, array $cfg, array $datos, int $id = 0): void
{
    foreach (indicesUnicos($pdo, $tabla) as $columnas) {
        // Un índice solo se puede comprobar si el formulario trae todas sus
        // columnas; si falta alguna (o es la PK sobre `id`), decide la base.
        if (array_diff($columnas, array_keys($datos)) !== []) {
            continue;
        }

        $condiciones = [];
        $valores     = [];

        foreach ($columnas as $col) {
            $condiciones[] = ident($col) . ' = ?';
            $valores[]     = $datos[$col];
        }

        $sql = 'SELECT 1 FROM ' . ident($tabla)
            . ' WHERE ' . implode(' AND ', $condiciones);

        if ($id !== 0) {
            $sql      .= ' AND id <> ?';
            $valores[] = $id;
        }

        $stmt = $pdo->prepare($sql . ' LIMIT 1');
        $stmt->execute($valores);

        if ($stmt->fetchColumn() !== false) {
            $etiquetas = array_map(
                static fn (string $col): string => $cfg['campos'][$col]['etiqueta'] ?? $col,
                $columnas
            );

            throw new InvalidArgumentException(
                count($etiquetas) === 1
                    ? "Ya existe un registro con ese valor en «{$etiquetas[0]}»."
                    : 'Ya existe un registro con esa combinación de ' . implode(', ', $etiquetas) . '.'
            );
        }
    }
}

function crear(PDO $pdo, string $tabla, array $datos): void
{
    $cfg     = tablaConfig($tabla);
    $propio  = $cfg['usuario_propio'] ?? null;
    $usuario = $propio !== null ? filaDeUsuario($cfg, $datos) : null;

    verificaUnicidad($pdo, $tabla, $cfg, $datos);

    if ($usuario !== null) {
        verificaUnicidad($pdo, 'usuarios', $cfg, $usuario);
    }

    // Se pone aquí y no en saneaEntrada() para que ningún alta pueda saltárselo:
    // la carga masiva de CSV también pasa por esta función.
    $datos['creado_por'] = $datos['editado_por'] = usuarioActual();

    // 'al_final_de': un alta sin orden va al final de su grupo (la pregunta
    // nueva, al final de su instrumento). Un CSV que sí trae orden lo respeta.
    // ponytail: dos altas simultáneas pueden empatar; ORDER BY orden, id las
    // desempata y reordenar() las separa al primer arrastre.
    foreach ($cfg['campos'] as $col => $campo) {
        if (isset($campo['al_final_de']) && ($datos[$col] ?? null) === null) {
            $stmt = $pdo->prepare(
                'SELECT COALESCE(MAX(' . ident($col) . '), 0) + 1 FROM ' . ident($tabla)
                . ' WHERE ' . ident($campo['al_final_de']) . ' = ?'
            );
            $stmt->execute([$datos[$campo['al_final_de']] ?? null]);
            $datos[$col] = (int) $stmt->fetchColumn();
        }
    }

    if ($usuario === null) {
        insertarFila($pdo, $tabla, $datos);
        return;
    }

    // Registro y usuario se crean juntos o no se crea ninguno.
    enTransaccion($pdo, static function () use ($pdo, $tabla, $datos, $usuario, $propio): void {
        insertarFila($pdo, 'usuarios', $usuario + [
            'creado_por'  => $datos['creado_por'],
            'editado_por' => $datos['editado_por'],
        ]);
        $usuarioId = (int) $pdo->lastInsertId();

        if (isset($propio['grupo'])) {
            $pdo->prepare('INSERT INTO usuario_grupo (usuario_id, grupo_id) SELECT ?, id FROM grupos WHERE nombre = ?')
                ->execute([$usuarioId, $propio['grupo']]);
        }

        insertarFila($pdo, $tabla, $datos + [$propio['columna'] => $usuarioId]);
    });
}

function actualizar(PDO $pdo, string $tabla, int $id, array $datos): void
{
    $cfg     = tablaConfig($tabla);
    $propio  = $cfg['usuario_propio'] ?? null;
    $usuario = $propio !== null ? filaDeUsuario($cfg, $datos) : null;

    verificaUnicidad($pdo, $tabla, $cfg, $datos, $id);

    $datos['editado_por'] = usuarioActual();

    if ($usuario === null) {
        actualizarFila($pdo, $tabla, $id, $datos);
        return;
    }

    $usuarioId = usuarioDe($pdo, $tabla, $propio['columna'], $id);

    verificaUnicidad($pdo, 'usuarios', $cfg, $usuario, $usuarioId);

    enTransaccion($pdo, static function () use ($pdo, $tabla, $id, $datos, $usuario, $usuarioId): void {
        actualizarFila($pdo, $tabla, $id, $datos);
        actualizarFila($pdo, 'usuarios', $usuarioId, $usuario + ['editado_por' => $datos['editado_por']]);
    });
}

function eliminar(PDO $pdo, string $tabla, int $id): void
{
    $propio = tablaConfig($tabla)['usuario_propio'] ?? null;

    // Un grupo administrador es la única puerta al módulo de seguridad: si se
    // borra el último, nadie queda con permiso para repartir permisos y el
    // sistema solo se recupera metiendo mano a la base.
    if ($tabla === 'grupos') {
        $stmt = $pdo->prepare('SELECT es_admin FROM grupos WHERE id = ?');
        $stmt->execute([$id]);

        if ((int) $stmt->fetchColumn() === 1) {
            throw new InvalidArgumentException('No se puede eliminar un grupo administrador.');
        }
    }

    if ($propio === null) {
        $pdo->prepare('DELETE FROM ' . ident($tabla) . ' WHERE id = ?')->execute([$id]);
        return;
    }

    // El registro es dueño de su usuario: se van juntos o no se va ninguno.
    // El usuario va después porque la FK del registro lo bloquea (RESTRICT).
    enTransaccion($pdo, static function () use ($pdo, $tabla, $id, $propio): void {
        $usuarioId = usuarioDe($pdo, $tabla, $propio['columna'], $id);

        $pdo->prepare('DELETE FROM ' . ident($tabla) . ' WHERE id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM usuarios WHERE id = ?')->execute([$usuarioId]);
    });
}

// --- Registros dueños de un usuario ('usuario_propio' en tables.php) ---

/**
 * Saca de $datos los campos 'de_usuario' y arma con ellos la fila de
 * `usuarios`, más el correo copiado del propio registro. Así el
 * registro y su usuario no se separan: se guardan siempre juntos.
 */
function filaDeUsuario(array $cfg, array &$datos): array
{
    $propio = $cfg['usuario_propio'];
    $fila   = [];

    foreach ($cfg['campos'] as $col => $campo) {
        if (!empty($campo['de_usuario']) && array_key_exists($col, $datos)) {
            $fila[$col] = $datos[$col];
            unset($datos[$col]);
        }
    }

    $fila['correo'] = $datos[$propio['correo']] ?? null;

    if (isset($propio['tipo'])) {
        $fila['tipo'] = $propio['tipo'];
    }

    return $fila;
}

/** usuarios.id del registro; falla si el registro no existe. */
function usuarioDe(PDO $pdo, string $tabla, string $columna, int $id): int
{
    $stmt = $pdo->prepare('SELECT ' . ident($columna) . ' FROM ' . ident($tabla) . ' WHERE id = ?');
    $stmt->execute([$id]);
    $usuarioId = $stmt->fetchColumn();

    if ($usuarioId === false) {
        throw new InvalidArgumentException('Registro no encontrado.');
    }

    return (int) $usuarioId;
}

function insertarFila(PDO $pdo, string $tabla, array $datos): void
{
    $cols       = array_map('ident', array_keys($datos));
    $marcadores = array_fill(0, count($datos), '?');

    $sql = 'INSERT INTO ' . ident($tabla)
        . ' (' . implode(', ', $cols) . ')'
        . ' VALUES (' . implode(', ', $marcadores) . ')';

    $pdo->prepare($sql)->execute(array_values($datos));
}

function actualizarFila(PDO $pdo, string $tabla, int $id, array $datos): void
{
    $asignaciones = implode(', ', array_map(
        static fn (string $col): string => ident($col) . ' = ?',
        array_keys($datos)
    ));

    $sql = 'UPDATE ' . ident($tabla) . ' SET ' . $asignaciones . ' WHERE id = ?';

    $pdo->prepare($sql)->execute([...array_values($datos), $id]);
}

function enTransaccion(PDO $pdo, callable $fn): void
{
    // Dentro de una importación ya hay una transacción abierta: la de afuera
    // decide el commit, y un fallo aquí la deshace entera.
    if ($pdo->inTransaction()) {
        $fn();
        return;
    }

    $pdo->beginTransaction();

    try {
        $fn();
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

// --- Relaciones N:N (usuario_grupo, grupo_modulo) ---
//
// El CRUD de arriba trabaja sobre una tabla; estas tres funciones cubren las
// tablas puente, que no tienen id propio ni formulario: se editan como una
// lista de casillas ("estos módulos pertenecen a este grupo").

/**
 * Identificadores de un pivote, escapados. Salen de modules.php, nunca del
 * request; ident() es la segunda barrera, igual que en el resto del archivo.
 *
 * @return string[] [tabla, columna propia, columna ajena]
 */
function pivoteIdent(array $pivote): array
{
    return [
        ident($pivote['tabla']),
        ident($pivote['propia']),
        ident($pivote['ajena']),
    ];
}

/**
 * Ids del lado ajeno que ya están asignados a $id.
 *
 * @return int[]
 */
function pivoteAsignados(PDO $pdo, array $pivote, int $id): array
{
    [$tabla, $propia, $ajena] = pivoteIdent($pivote);

    $stmt = $pdo->prepare("SELECT {$ajena} FROM {$tabla} WHERE {$propia} = ?");
    $stmt->execute([$id]);

    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Normaliza los ids que llegan del formulario: enteros, sin repetidos y sin
 * vacíos. Un id que no exista lo rechaza después la llave foránea.
 *
 * @return int[]
 */
function pivoteIds(array $ajenos): array
{
    return array_values(array_unique(array_filter(array_map('intval', $ajenos))));
}

/**
 * Deja la asignación de $id exactamente en $ajenos: borra e inserta dentro de
 * una transacción, para que un id inválido (rechazado por la llave foránea) no
 * deje al registro sin nada asignado.
 */
function pivoteGuardar(PDO $pdo, array $pivote, int $id, array $ajenos): void
{
    [$tabla, $propia, $ajena] = pivoteIdent($pivote);

    $ajenos = pivoteIds($ajenos);

    $pdo->beginTransaction();

    try {
        $pdo->prepare("DELETE FROM {$tabla} WHERE {$propia} = ?")->execute([$id]);

        if ($ajenos !== []) {
            $insert = $pdo->prepare("INSERT INTO {$tabla} ({$propia}, {$ajena}) VALUES (?, ?)");

            foreach ($ajenos as $ajenoId) {
                $insert->execute([$id, $ajenoId]);
            }
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();

        throw $e;
    }
}

/**
 * Renumera la columna `orden` (1, 2, 3...) de las filas de un grupo (las
 * preguntas de un instrumento) siguiendo la lista de ids que llega del
 * formulario, en el orden en que quedaron al arrastrar. Nadie numera a mano:
 * mover la 5 al lugar 2 recorre solas a las que siguen.
 *
 * La lista tiene que traer exactamente las filas del grupo. Si alguien agregó
 * o borró una mientras la pantalla estaba abierta, se rechaza en vez de dejar
 * huecos o números repetidos.
 *
 * @param int[] $ids
 */
function reordenar(PDO $pdo, string $tabla, string $grupo, int $grupoId, array $ids): void
{
    tablaConfig($tabla);
    $t = ident($tabla);
    $g = ident($grupo);

    $stmt = $pdo->prepare("SELECT id FROM {$t} WHERE {$g} = ?");
    $stmt->execute([$grupoId]);
    $actuales = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    $enviados = $ids;
    sort($actuales);
    sort($enviados);

    if ($actuales !== $enviados) {
        throw new InvalidArgumentException('La lista cambió mientras la ordenabas. Se recargó: vuelve a intentarlo.');
    }

    $update = $pdo->prepare("UPDATE {$t} SET orden = ?, editado_por = ? WHERE id = ? AND {$g} = ?");

    $pdo->beginTransaction();

    try {
        foreach (array_values($ids) as $i => $id) {
            $update->execute([$i + 1, usuarioActual(), $id, $grupoId]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();

        throw $e;
    }
}

/**
 * Sube ($paso = -1) o baja ($paso = 1) un id un lugar dentro de la lista. Es lo
 * que hacen los botones ↑ ↓, que funcionan con teclado, en el celular y sin
 * JavaScript, donde arrastrar no llega. En los extremos no hace nada.
 *
 * @param int[] $ids
 * @return int[]
 */
function moverEnLista(array $ids, int $id, int $paso): array
{
    $i = array_search($id, $ids, true);

    if ($i === false || !isset($ids[$i + $paso])) {
        return $ids;
    }

    [$ids[$i], $ids[$i + $paso]] = [$ids[$i + $paso], $ids[$i]];

    return $ids;
}

/**
 * Expresión SQL con el texto de un registro. 'muestra' es una columna o una
 * lista: la primera va sola y el resto se une con espacios después de " - "
 * (['clave', 'nombres', 'apellido_paterno'] => "A01 - Ana Pérez").
 */
function textoMuestra(string|array $muestra, string $alias): string
{
    $cols = array_map(static fn (string $c): string => $alias . '.' . ident($c), (array) $muestra);

    if (count($cols) === 1) {
        return $cols[0];
    }

    return 'CONCAT(' . array_shift($cols) . ", ' - ', CONCAT_WS(' ', " . implode(', ', $cols) . '))';
}

/**
 * Filas del lado ajeno de un pivote, para llenar la lista de selección.
 * Con 'agrupa' se ordena y se separa por esa columna (las categorías del menú).
 * Con 'pista' esa columna solo acompaña al texto y desempata el orden (la
 * versión de un plan, cuando varios se llaman igual).
 */
function opcionesDe(PDO $pdo, array $destino): array
{
    // 'muestra' en lista: el texto sale de textoMuestra(), con la clave 'texto'.
    if (is_array($destino['muestra'])) {
        $texto = textoMuestra($destino['muestra'], 't');

        return $pdo->query(
            'SELECT t.id, ' . $texto . ' AS texto FROM ' . ident($destino['tabla']) . ' t ORDER BY ' . $texto
        )->fetchAll();
    }

    $cols  = ['id', $destino['muestra']];
    $orden = [ident($destino['muestra'])];

    if (isset($destino['agrupa'])) {
        $cols[]  = $destino['agrupa'];
        $orden[] = ident($destino['agrupa']);
        $orden   = array_reverse($orden);
    } elseif (isset($destino['pista'])) {
        $cols[]  = $destino['pista'];
        $orden[] = ident($destino['pista']);
    }

    $sql = 'SELECT ' . implode(', ', array_map('ident', $cols))
        . ' FROM ' . ident($destino['tabla'])
        . ' ORDER BY ' . implode(', ', $orden);

    return $pdo->query($sql)->fetchAll();
}

/**
 * Convierte cada 'opciones_de' de tables.php en 'opciones' con los valores que
 * hay hoy en la otra tabla. Se hace una vez por petición, antes de pintar el
 * formulario o validar el POST, así el resto del CRUD no distingue un select
 * fijo de uno que sale de la base.
 *
 * La tabla de origen pasa por tablaConfig(): tiene que estar en la whitelist.
 */
function resuelveOpciones(PDO $pdo, array $cfg): array
{
    foreach ($cfg['campos'] as $col => $campo) {
        if (!isset($campo['opciones_de'])) {
            continue;
        }

        $origen = $campo['opciones_de'];
        tablaConfig($origen['tabla']);

        $filas  = opcionesDe($pdo, $origen);
        $texto  = is_array($origen['muestra']) ? 'texto' : $origen['muestra'];
        $guarda = $origen['guarda'] ?? $texto;

        // Strings: saneaEntrada() compara estricto contra lo que llega del POST.
        $cfg['campos'][$col]['opciones']  = array_map('strval', array_column($filas, $guarda));
        $cfg['campos'][$col]['etiquetas'] = array_column($filas, $texto, $guarda);
    }

    return $cfg;
}

/**
 * Aplica la función de validación declarada en 'patron' (definida en
 * helpers/validation.php). Sin 'patron' no hace nada.
 */
function validaPatron(array $campo, string $valor): void
{
    if (!isset($campo['patron'])) {
        return;
    }

    if (!is_callable($campo['patron'])) {
        throw new LogicException("Validador inexistente: {$campo['patron']}");
    }

    if (($campo['patron'])($valor) !== true) {
        throw new InvalidArgumentException("Formato inválido en {$campo['etiqueta']}.");
    }
}

/**
 * Errores de varios campos a la vez. Es una InvalidArgumentException: quien solo
 * lee getMessage() (importación) ve el primero; el formulario usa $errores
 * (columna => mensaje) para pintar cada uno bajo su campo.
 */
class ErrorValidacion extends InvalidArgumentException
{
    /** @param array<string, string> $errores */
    public function __construct(public readonly array $errores)
    {
        parent::__construct((string) reset($errores));
    }
}

/**
 * Filtra el request a las columnas declaradas en tables.php y valida cada una.
 * Cualquier campo que llegue por POST y no esté declarado se descarta.
 *
 * @throws ErrorValidacion si algún campo no pasa la validación (uno por columna)
 */
function saneaEntrada(array $cfg, array $entrada, bool $esNuevo): array
{
    $datos   = [];
    $errores = [];

    foreach ($cfg['campos'] as $col => $campo) {
        try {
            // Un campo con 'solo_si' que no aplica se guarda vacío, venga lo que venga.
            if (isset($campo['solo_si'])) {
                [$otra, $esperado] = $campo['solo_si'];

                if (trim((string) ($entrada[$otra] ?? '')) !== $esperado) {
                    $datos[$col] = null;
                    continue;
                }
            }

            $valor = match ($campo['tipo']) {
                'pares' => textoDePares(filasDePares($entrada[$col] ?? ''), $campo['etiqueta']),
                'html'  => limpiaHtml((string) ($entrada[$col] ?? '')),
                default => trim((string) ($entrada[$col] ?? '')),
            };

            if (!empty($campo['hash'])) {
                if ($valor === '') {
                    if ($esNuevo) {
                        throw new InvalidArgumentException("{$campo['etiqueta']} es obligatorio.");
                    }
                    continue; // al editar, dejarlo vacío significa "no cambiar"
                }

                validaPatron($campo, $valor);

                $datos[$col] = password_hash($valor, PASSWORD_DEFAULT);
                continue;
            }

            // Un 'al_final_de' vacío en un alta no falta: crear() lo calcula.
            if ($valor === '' && !empty($campo['requerido']) && !($esNuevo && isset($campo['al_final_de']))) {
                throw new InvalidArgumentException("{$campo['etiqueta']} es obligatorio.");
            }

            if (isset($campo['opciones']) && $valor !== '' && !in_array($valor, $campo['opciones'], true)) {
                throw new InvalidArgumentException("Valor inválido en {$campo['etiqueta']}.");
            }

            // 'min'/'max' también van en el <input>, pero el navegador no es barrera.
            if ($valor !== '' && (isset($campo['min']) || isset($campo['max']))) {
                $rango = [
                    'min_range' => $campo['min'] ?? PHP_INT_MIN,
                    'max_range' => $campo['max'] ?? PHP_INT_MAX,
                ];

                if (filter_var($valor, FILTER_VALIDATE_INT, ['options' => $rango]) === false) {
                    throw new InvalidArgumentException("Valor fuera de rango en {$campo['etiqueta']}.");
                }
            }

            if ($valor !== '') {
                validaPatron($campo, $valor);
            }

            $datos[$col] = $valor === '' ? null : $valor;
        } catch (InvalidArgumentException $e) {
            $errores[$col] = $e->getMessage();
        }
    }

    if ($errores !== []) {
        throw new ErrorValidacion($errores);
    }

    verificaOrdenFechas($cfg, $datos);

    return $datos;
}

/**
 * 'no_antes_de' => 'otra_columna': la fecha del campo no puede ser anterior a la
 * de esa otra (el mismo día sí). Va aparte porque compara dos campos, y la
 * validación por campo de saneaEntrada() solo ve uno. Si falta alguna de las
 * dos, o no tiene forma de fecha, no se compara: lo demás ya lo valida cada campo.
 *
 * @throws InvalidArgumentException si la fecha va antes que la otra
 */
function verificaOrdenFechas(array $cfg, array $datos): void
{
    foreach ($cfg['campos'] as $col => $campo) {
        $otra = $campo['no_antes_de'] ?? null;

        if ($otra === null) {
            continue;
        }

        $fecha  = (string) ($datos[$col] ?? '');
        $limite = (string) ($datos[$otra] ?? '');

        $esFecha = static fn (string $v): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1;

        // Formato AAAA-MM-DD: comparar como texto es comparar como fecha.
        if ($esFecha($fecha) && $esFecha($limite) && $fecha < $limite) {
            throw new InvalidArgumentException(
                "«{$campo['etiqueta']}» no puede ser anterior a «{$cfg['campos'][$otra]['etiqueta']}»."
            );
        }
    }
}

/**
 * Filas [valor, texto] de un campo 'pares'. Acepta las dos formas en que llega:
 * el texto guardado ("1:Sí,2:No", también lo que trae un CSV) o el POST del
 * formulario (['valor' => [...], 'texto' => [...]]).
 */
function filasDePares(array|string $entrada): array
{
    if (is_array($entrada)) {
        return array_map(
            static fn ($v, $t) => [trim((string) $v), trim((string) $t)],
            (array) ($entrada['valor'] ?? []),
            (array) ($entrada['texto'] ?? [])
        );
    }

    if (trim($entrada) === '') {
        return [];
    }

    return array_map(static function (string $par): array {
        $partes = explode(':', $par, 2);

        return [trim($partes[0]), trim($partes[1] ?? '')];
    }, explode(',', $entrada));
}

/**
 * Valida las filas de un campo 'pares' y las une en el texto que se guarda.
 * Las filas vacías se ignoran: es lo que deja el botón "+" sin llenar.
 */
function textoDePares(array $filas, string $etiqueta): string
{
    $pares = [];

    foreach ($filas as [$valor, $texto]) {
        if ($valor === '' && $texto === '') {
            continue;
        }

        if ($valor === '' || $texto === '') {
            throw new InvalidArgumentException("{$etiqueta}: cada opción necesita valor y respuesta.");
        }

        if (filter_var($valor, FILTER_VALIDATE_INT) === false) {
            throw new InvalidArgumentException("{$etiqueta}: el valor \"{$valor}\" debe ser un entero.");
        }

        // La coma separa las opciones al guardarlas: dentro de una partiría la fila.
        if (str_contains($texto, ',')) {
            throw new InvalidArgumentException("{$etiqueta}: la respuesta \"{$texto}\" no puede llevar comas.");
        }

        if (isset($pares[$valor])) {
            throw new InvalidArgumentException("{$etiqueta}: el valor {$valor} está repetido.");
        }

        $pares[$valor] = "{$valor}:{$texto}";
    }

    return implode(',', $pares);
}

/**
 * Escapa texto para insertarlo en HTML.
 */
function e(mixed $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function csrfToken(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function verificaCsrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Token CSRF inválido.');
    }
}
