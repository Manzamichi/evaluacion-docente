# evaluacion_docente

Sistema de evaluacion docente - Servicio Social

## Requisitos

- Docker y Docker Compose
- Composer (opcional, solo si se agregan dependencias)

## Instalación con Docker (recomendado)

1. Clona el repositorio
   ```bash
   git clone <url-del-repo>
   cd evaluacion-docente
   ```

2. Levanta los contenedores (app + MySQL + phpMyAdmin)
   ```bash
   docker compose up --build -d
   ```
   La primera vez crea la base de datos y ejecuta `database/schema.sql` y `database/seed.sql` automáticamente. No hace falta crear `.env` ni correr `mysql` a mano: las credenciales ya están definidas en `docker-compose.yml`.

3. Abre `http://localhost:8082` (la app) y `http://localhost:8081` (phpMyAdmin, usuario `root` / contraseña `root_password`)

> Si tu máquina ya tiene un MySQL nativo corriendo en el puerto 3306 (fuera de Docker), ignóralo para este proyecto: las credenciales `app_user`/`app_password` y `root`/`root_password` son solo del contenedor `db`, y ese MySQL nativo te va a responder "Access denied" porque no las conoce. Para entrar directo al MySQL del contenedor sin pasar por el puerto del host:
> ```bash
> docker exec -it evaluacion_docente_db mysql -uapp_user -papp_password evaluacion_docente
> ```

Para bajar los contenedores: `docker compose down` (agrega `-v` solo si quieres borrar también los datos de la base).

> **Si ya tenías la base creada de antes**, el esquema cambió: `usuarios.rol` se
> reemplazó por grupos y módulos. Corre la migración una vez; conserva el acceso
> de cada usuario pasándolo al grupo que corresponde a su rol anterior.
> ```bash
> docker exec -i evaluacion_docente_db mysql -uapp_user -papp_password \
>     evaluacion_docente < database/migrations/2026-08-25_grupos_modulos.sql
> docker exec -i evaluacion_docente_db mysql -uapp_user -papp_password \
>     evaluacion_docente < database/seed.sql
> ```

> **Alumnos (2026-10-21):** `usuarios` pierde `nombre`, gana `estado` (1 activo,
> 0 inactivo: un inactivo no puede iniciar sesión) y se agrega la tabla
> `alumnos`. En una base ya creada:
> ```bash
> docker exec -i evaluacion_docente_db mysql -uapp_user -papp_password \
>     evaluacion_docente < database/migrations/2026-10-21_alumnos.sql
> docker exec -i evaluacion_docente_db mysql -uapp_user -papp_password \
>     evaluacion_docente < database/seed.sql
> ```

## Instalación manual (sin Docker)

Requiere PHP >= 8.5.0 y un MariaDB/MySQL propio instalado y corriendo.

1. Copia el archivo de variables de entorno y edítalo con las credenciales de **tu** MySQL local
   ```bash
   cp .env.example .env
   ```
2. Importa el esquema
   ```bash
   mysql -u root -p evaluacion_docente < database/schema.sql
   mysql -u root -p evaluacion_docente < database/seed.sql
   ```
3. Levanta el servidor de desarrollo
   ```bash
   php -S localhost:8080 -t public
   ```
4. Abre `http://localhost:8080`

## Estructura del proyecto

```
evaluacion-docente/
├── public/
│   ├── index.php          # Front controller: única puerta de entrada
│   ├── login.php
│   └── assets/
├── src/
│   ├── modules.php        # Registro de módulos: qué código ejecuta cada url
│   ├── tables.php         # Configuración de las tablas del CRUD
│   ├── crud.php           # Operaciones de base de datos y helpers
│   ├── modules/           # Un archivo por módulo que no sea un CRUD simple
│   ├── components/        # Piezas de interfaz reutilizables
│   ├── helpers/           # Sesión, permisos, validación
│   └── config/            # Conexión PDO
├── database/              # Esquema, seed y migraciones
├── tests/                 # Pruebas
└── docs/                  # Documentación
```

## Cómo funciona el control de acceso

```
usuarios  --N:N-->  grupos  --N:N-->  modulos
```

- **Módulo**: una pantalla. Su columna `url` (`grupo/admin`) es la llave.
- **Grupo**: un rol. Un usuario puede tener varios (profesor *y* admin).
  Un grupo con `es_admin = 1` ve todos los módulos sin asignárselos uno por uno.

Tres fuentes, cada una con su responsabilidad:

| Dónde | Qué decide |
|---|---|
| `src/modules.php` | **Qué código se ejecuta.** Es la whitelist. |
| Tabla `modulos` | Qué módulos existen, cómo se llaman y en qué categoría del menú van. |
| Tabla `grupos` + `grupo_modulo` | Quién los ve. |

Una `url` que solo esté en la base de datos no se puede abrir ni aparece en el
menú: **nunca se arma la ruta de un `require` con datos de la base**. Los
permisos se consultan en cada petición, así que quitarle un módulo a un grupo
surte efecto de inmediato, no al siguiente login.

Los permisos se editan desde el módulo **Grupos > Permisos**, y los miembros
desde **Grupos > Usuarios**.

## Agregar una tabla al CRUD

1. Crea la tabla en `database/schema.sql` (necesita una columna `id` autoincremental).
2. Agrega una entrada al array de `src/tables.php`:

   ```php
   'materias' => [
       'etiqueta' => 'Materias',
       'listar'   => ['id', 'clave', 'nombre'],
       'campos'   => [
           'clave'  => ['etiqueta' => 'Clave',  'tipo' => 'text', 'requerido' => true],
           'nombre' => ['etiqueta' => 'Nombre', 'tipo' => 'text', 'requerido' => true],
       ],
   ],
   ```

3. Regístrala como módulo en `src/modules.php`:

   ```php
   'materia/admin' => ['crud' => 'materias'],
   ```

4. Insértala en la tabla `modulos` con esa misma url, y asígnala a los grupos
   que deban verla. La `categoria` tiene que existir en la tabla `categorias`
   (se administran desde **Módulos > Categorías**; también deciden el orden de
   los encabezados del menú):

   ```sql
   INSERT INTO modulos (nombre, url, categoria, orden)
   VALUES ('Materias', 'materia/admin', 'Catálogos', 10);
   ```

Aparece en el menú con su listado, buscador, alta, edición y borrado. No hay que
escribir una línea de HTML.

Tipos de campo disponibles: `text`, `email`, `number`, `date`, `textarea`,
`select` (con `opciones` fijas, o `opciones_de => ['tabla' => 'categorias',
'muestra' => 'nombre']` para sacarlas de otra tabla declarada en `tables.php`;
agrega `'guarda' => 'id'` si la columna es una FK a `id`: muestra el nombre y
guarda el id; `muestra` también acepta una lista de columnas y se ve como
`clave - nombres apellidos`) y `password` (con `hash => true`). Un `number` acepta `min` y
`max` (se ponen en el `<input>` y se vuelven a validar al guardar), y cualquier
campo acepta `defecto`, el valor con el que arranca en un alta.

Un campo con `requerido => true` lleva un `*` rojo en la etiqueta. El formulario
va con `novalidate`: valida el servidor y `saneaEntrada()` junta los errores de
todos los campos en una `ErrorValidacion` (columna => mensaje), que el formulario
pinta bajo cada campo. Con `'patron' => 'funcion'` el valor además debe pasar esa
función de `helpers/validation.php` (p. ej. `validarSoloNumeros`, `validarSoloLetras`).

Un `select` con `opciones` fijas puede mostrar otro texto con `etiquetas`
(`['1' => 'Abierta']`). El tipo `pares` es una lista de opciones valor/respuesta
con botones + y −; se guarda como `1:Sí,2:No`, así que el valor es entero y la
respuesta no lleva comas. Con `'solo_si' => ['tipo', '3']` un campo solo aplica
cuando otra columna tiene ese valor: se oculta en el formulario y se guarda NULL.

Con `'texto_en_lista' => true` en un `select` fijo con `etiquetas`, el listado y
el detalle muestran el texto (`Sí`) en vez del valor guardado (`1`), con el
encabezado de la etiqueta del campo; la búsqueda también usa el texto. Con
`'no_antes_de' => 'fecha_inicio'` en un campo de fecha, `saneaEntrada()` rechaza
que sea anterior a esa otra columna (el mismo día sí). La clave de tabla
`calculadas` agrega al listado columnas que salen de otra tabla por una FK
(`['tabla' => 'profesores', 'fk' => 'profesor_id', 'columna' => 'nombres',
'etiqueta' => ...]`); si la FK está en una tabla intermedia se agrega
`'via' => ['tabla' => 'cargas_academicas', 'fk' => 'carga_academica_id']`. Se
declaran también en `listar`, se pueden buscar y no se editan, exportan ni
importan.

Un campo de orden con `'al_final_de' => 'instrumento_id'` no se pide en el alta:
`crear()` pone el siguiente número de ese grupo y el registro nuevo queda al
final. Un alta también puede llegar con valores ya elegidos en la url,
`?accion=nuevo&v[instrumento_id]=2`; solo se toman columnas del formulario y
solo como valor inicial.

El tipo `html` es un editor con formato ([Quill](https://quilljs.com) 2, BSD,
copiado en `public/assets/js/vendor/` y `css/vendor/`; sin CDN ni build). Se
carga solo en el formulario de una tabla que lo use. Guarda HTML en una columna
`TEXT`, siempre pasado por `limpiaHtml()` (`src/helpers/html.php`): una lista
blanca de etiquetas (párrafos, negritas, listas, encabezados, enlaces http/https/
mailto) donde todo lo demás se quita. En el listado sale como texto plano y en
el panel de detalle con su formato.

El listado se pagina solo: 10 filas por página, o las que diga `por_pagina` en
la tabla. La búsqueda y la paginación se combinan — el conteo de páginas se hace
sobre los resultados filtrados, y buscar de nuevo vuelve a la página 1.

Cada fila trae un botón de lupa que abre un panel lateral con **todas** las
columnas que la tabla tiene en la base, no solo las de `listar`. Se abre con
`:target` de CSS: sin JavaScript y sin una petición extra, porque el listado ya
las consultó.

> **Una columna sensible se declara, o se muestra.** Las que llevan
> `hash => true` quedan fuera solas; para el resto (tokens, CURP, RFC) está
> `'ocultar' => ['columna']` a nivel de tabla. La exclusión ocurre en el
> `SELECT`, no en la plantilla: lo que no sale de la base no se puede filtrar
> por una vista mal escrita.
>
> Las columnas de auditoría (`creado_en`, `creado_por`, `editado_en`,
> `editado_por`, constante `COLUMNAS_AUDITORIA` en `crud.php`) se ocultan
> siempre, en todas las tablas: no van en `listar` ni salen en el detalle ni en
> lo exportado. Las tablas pivote (`grupo_modulo`, `coordinador_plan`) no se
> declaran en `tables.php`: se editan con una pantalla de asignación.

Con `acciones` se agregan enlaces **por registro** hacia otro módulo, que reciben
`?id=`:

```php
'acciones' => [
    ['etiqueta' => 'Permisos', 'modulo' => 'grupo/permisos'],
],
```

El enlace solo se pinta si el usuario tiene permiso sobre ese módulo, y aparece
al pie del panel de detalle, no en la fila. La columna *Acciones* de la tabla se
queda siempre con lo mismo — ver, editar y eliminar — así no crece cada vez que
un módulo estrena una pantalla auxiliar.

## Acciones de un módulo

Las que no dependen de ningún registro (exportar, importar, un reporte) cuelgan
del módulo en el menú lateral, dentro de un desplegable que se abre solo cuando
ese módulo es el que está abierto. Se declaran en `src/modules.php`:

```php
'grupo/admin' => [
    'crud'     => 'grupos',
    'acciones' => [
        ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
        ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
        ['etiqueta' => 'Importar',     'params' => ['accion' => 'importar']],
    ],
],
```

Con `params` el enlace apunta al mismo módulo con esos parámetros; con
`'modulo' => 'otra/url'` apunta a otro, y entonces solo se pinta si el usuario
tiene permiso sobre él. Cuidado con el nombre repetido: la clave `acciones` de
`tables.php` es por registro, esta es por módulo.

Una pantalla que necesita un `?id=` se puede declarar aquí igual, sin pasarle
ninguno: el enlace del menú entra sin registro elegido y la pantalla pregunta
cuál antes de seguir. Así las de asignación tienen dos entradas para el mismo
destino, según con qué se llegue:

| Desde | Qué pasa |
|---|---|
| Panel de detalle de una fila | El enlace ya lleva el `?id=`: abre directo |
| Menú lateral | Sin `?id=`: primero el componente `selector`, luego la pantalla |

## Exportar e importar

`exportar` e `importar` las atiende el CRUD genérico, pero **solo donde el módulo
las declaró**: escribir `&accion=importar` a mano en un módulo que no la lista
responde 404. No necesitan una fila propia en la tabla `modulos` ni un permiso
aparte — cuelgan de la url del módulo, que ya está permisada, y ninguna de las
dos deja hacer nada que el listado no dejara ya.

```php
'acciones' => [
    ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
    ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
    ['etiqueta' => 'Importar',     'params' => ['accion' => 'importar']],
],
```

**Exportar** baja lo que se está viendo: respeta la búsqueda activa y saca las
mismas columnas que el panel de detalle, así que una columna con `hash` o en
`ocultar` tampoco sale en el archivo. `formato=txt` lo separa con `|` (el
formato que se importa); cualquier otro valor, CSV con comas para Excel. Los dos
llevan BOM para que Excel no rompa los acentos.

**Importar** acepta un `.txt` separado por `|` (los archivos del sistema escolar,
como `ProfesoresConAlumnosInscritos.txt`) o un `.csv` separado por comas; el
separador se elige por la extensión. La primera línea es el encabezado; las
columnas que no estén en `campos` se ignoran. Un archivo que no es UTF-8 se lee
como Windows-1252. Cada fila pasa por la misma validación que el formulario, y la
carga es **todo o nada**: si una fila falla se deshace la importación completa y
se reporta el número de línea. Tope de 2 MB y 5000 filas.

Con la clave `importar` de `tables.php`:

- `encabezados`: alias del archivo a columna (`'ClaveProfesor' => 'clave'`). El
  archivo puede traer el alias o el nombre de la columna, y exportar sale con el
  alias, así que lo exportado se vuelve a importar tal cual.
- `llave`: columna única. Una fila cuya llave ya existe **actualiza** ese
  registro (lo que el archivo no trae se queda como estaba); las demás se dan de
  alta. Así el mismo archivo se sube cada periodo sin chocar.

Una tabla con `usuario_propio` (profesores) crea la cuenta de cada alta sola: el
usuario es lo que va antes de la `@` del correo y la contraseña es la variable de
entorno `PASSWORD_GENERICA` (en `.env`, nunca en el repo; sin ella la importación
se rechaza). Al actualizar, el usuario sigue al correo y la contraseña y el estado
no se tocan. Mientras el login sea local, esa contraseña abre todas esas cuentas:
el login por Directorio Activo debe estar activo antes de producción.

`usuarios` no declara `importar`: pediría las contraseñas en claro dentro del
archivo.

## Agregar un módulo que no sea un CRUD

Cuando la pantalla no es "listar y editar una tabla" (un reporte, el instrumento
de evaluación), el módulo apunta a un archivo de `src/modules/`:

```php
// src/modules.php
'reporte/general' => ['archivo' => 'reporte_general.php', 'volver' => 'reporte/general'],
```

El archivo **solo imprime su contenido**: no abre ni cierra la página. El front
controller lo envuelve en el layout, así que puede redirigir tras un POST y
puede fijar `$titulo`.

```php
<?php
// src/modules/reporte_general.php

declare(strict_types=1);

/** @var string $m */

$pdo = getDbConnection();

// 1. Procesar el POST, si lo hay. Siempre validar el token primero.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verificaCsrf();
    // ... guardar, luego redirigir para que F5 no reenvíe el formulario
    header('Location: ' . urlModulo($m));
    exit;
}

// 2. Consultar lo que la pantalla necesita. Siempre con prepare/execute.
$stmt = $pdo->prepare('SELECT g.nombre, COUNT(*) AS total FROM usuario_grupo ug
                       JOIN grupos g ON g.id = ug.grupo_id GROUP BY g.nombre');
$stmt->execute();
$filas = $stmt->fetchAll();

// 3. Imprimir, apoyándose en los componentes que ya existan.
$titulo = 'Reporte general';
?>

<h1>Reporte general</h1>

<ul>
    <?php foreach ($filas as $fila): ?>
        <li><?= e($fila['nombre']) ?>: <?= (int) $fila['total'] ?></li>
    <?php endforeach; ?>
</ul>
```

Falta insertarlo en la tabla `modulos` y asignarlo a un grupo para que aparezca.

### Ejemplo real: ordenar las preguntas de un instrumento

`instrumento/preguntas` (`src/modules/instrumento_preguntas.php`) lista las
preguntas de un instrumento y las reordena arrastrando (`ordenar.js`) o con
botones ↑ ↓, que funcionan con teclado, en celular y sin JavaScript. En los dos
casos se manda la lista completa de ids en su nuevo orden y
`reordenar($pdo, 'preguntas', 'instrumento_id', $id, $ids)` renumera `orden` de
1 a n en una transacción: nadie corrige a mano los números de las demás. Si la
lista no trae exactamente las preguntas del instrumento (alguien agregó o borró
una mientras tanto) se rechaza y no cambia nada. Sirve igual para cualquier
tabla con columna `orden`.

### Ejemplo real: alumnos

`alumno/admin` (`src/modules/alumnos.php`) se ve como un CRUD más porque usa
los mismos componentes (`tabla`, `detalle`, `paginacion`, `formulario`), pero
un alumno vive en dos tablas: `alumnos` (matrícula de 8 dígitos) y su fila en
`usuarios`. El alta crea las dos en una transacción: usuario `a<matrícula>`,
correo institucional (`construirCorreoInstitucional()`), el estado elegido y el
grupo "Alumno". Editar cambia la matrícula y con ella el usuario y el correo;
eliminar borra el usuario y el alumno cae por `ON DELETE CASCADE`.

Exportar e importar también viven en `alumnos.php` (no pasan por
`tabla_crud.php`): exportar baja `matricula, usuario, correo, estado` (estado 1/0,
sin hash ni auditoría) respetando la búsqueda; importar acepta `matricula` y
`estado` (opcional), actualiza si la matrícula ya existe y crea las altas con la
contraseña `PASSWORD_GENERICA`, igual que el formulario (usuario, grupo "Alumno",
`creado_por`/`editado_por`).

## Componentes

`src/components/` guarda las piezas de interfaz. Un componente **recibe props y
solo imprime**; no consulta la base de datos ni lee `$_GET`. Eso lo hace el
módulo que lo llama.

```php
componente('tabla', [
    'm'       => $m,
    'cfg'     => $cfg,
    'filas'   => $filas,
    'filtros' => $filtros,
]);
```

Los props llegan como variables sueltas dentro del componente, como los
`@Input` de Angular. El componente **no ve ninguna otra variable**: el `require`
va dentro de una función, así que el scope de afuera queda fuera. Si a un
componente le falta un dato, se le pasa como prop; nunca se apoya en una
variable que "ya andaba por ahí".

| Componente | Qué pinta |
|---|---|
| `layout_inicio` / `layout_fin` | La página: `<head>`, barra superior, menú lateral |
| `menu` | Los módulos que el usuario puede abrir, por categoría |
| `tabla` | Listado con buscador por columna y acciones por fila |
| `paginacion` | Pie del listado: cuántos registros se ven y los enlaces de página |
| `detalle` | Panel lateral con el registro completo, abierto con `:target` |
| `formulario` | Alta y edición; delega cada campo a `campo` |
| `campo` | Un input, según el `tipo` de `tables.php` |
| `asignador` | Una relación N:N como lista de casillas |
| `importador` | Subida de un .txt o .csv y los errores que devolvió |
| `selector` | Lista para elegir sobre qué registro se trabaja |

### Reglas que no se rompen

- **Todo lo que salga a HTML pasa por `e()`.** Aunque el dato venga de la base
  de datos. La única excepción es un campo `html`, que sale por `limpiaHtml()`
  al momento de imprimirse, nunca crudo ni confiando en que se limpió al guardar.
- **Todo POST llama a `verificaCsrf()`** antes de tocar nada, y el formulario
  incluye `<input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>">`.
- **Nunca concatenar variables dentro del SQL.** Valores con `?` y
  `prepare()/execute()`. Nombres de tabla o columna que vengan del request, solo
  a través de la whitelist de `tables.php`.
- **Nunca armar la ruta de un `require` con datos del request o de la base.**
  El archivo de un módulo sale de `modules.php`, que es código.
- **Toda pantalla nueva pasa por `requerirModulo()`**, y eso lo hace solo el
  front controller: no hay más puertas de entrada que `public/index.php`.
- **Después de un POST exitoso, redirigir** (patrón POST-Redirect-GET) para que
  recargar no duplique el registro.
- La lógica va arriba, el HTML abajo. Un componente solo imprime: si necesita
  consultar la base de datos, esa consulta está en el archivo equivocado.

### CSS y JS

`style.css` y `app.js` son globales y se cargan en todas las páginas. Lo que
solo use una pantalla va en su propio archivo, declarado con `$css` / `$js` al
llamar a `layout_inicio` / `layout_fin`. Sin build, sin bundler: son `<link>` y
`<script>` normales.

Si el JS de una página crece y necesita compartir código, usa módulos nativos
(`<script type="module">` con `import`), que funcionan en el navegador sin
herramientas.

Por debajo de 768px el menú lateral deja de ocupar una columna y se convierte en
un panel que se desliza encima del contenido, con una hamburguesa en la barra.
Se abre con `:target`, igual que el panel de detalle y por la misma razón: no
hace falta JavaScript. Los dos comparten el fragmento de la URL, así que abrir
el menú cierra un detalle abierto y al revés — en un teléfono solo cabe una capa
a la vez.

## Pruebas

```bash
php tests/test_crud.php
```

## Licencia

MIT

## Autor

Carlos Manzanero, Jose Murcia
