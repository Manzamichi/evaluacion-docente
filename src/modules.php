<?php

declare(strict_types=1);

/**
 * Registro de módulos: qué código ejecuta cada `url` de la tabla `modulos`.
 *
 * Este array es la whitelist. La base de datos dice qué módulos existen, cómo
 * se llaman en el menú y quién los ve; el código que se ejecuta sale de aquí y
 * solo de aquí. Una `url` que no esté en este array responde 404 aunque exista
 * en la base: nunca se arma la ruta de un include con datos de la base.
 *
 * Cada entrada usa una de estas dos formas:
 *
 *   'crud'    => 'usuarios'      El CRUD genérico sobre esa tabla de tables.php
 *   'archivo' => 'asignar.php'   Un archivo de src/modules/
 *
 * Las demás claves llegan al archivo como variable ($titulo, $pivote, ...).
 *
 * Con 'acciones' se cuelgan del módulo, en el menú lateral, las acciones que no
 * dependen de ningún registro. Cada una apunta a uno de dos lados:
 *
 *   ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']]
 *   ['etiqueta' => 'Reporte',      'modulo' => 'reporte/general']
 *
 * Con 'params' el enlace va al mismo módulo con esos parámetros; con 'modulo' va
 * a otro, y solo se pinta si el usuario tiene permiso sobre él. No confundirla
 * con la clave 'acciones' de tables.php, que son enlaces por *registro* y se
 * pintan en el panel de detalle.
 *
 * Para agregar un módulo:
 *   1. Agrégalo aquí
 *   2. Insértalo en la tabla `modulos` con esa misma url
 *   3. Asígnalo a los grupos que deban verlo (módulo "Grupos" > Permisos)
 */
return [
    'usuario/admin' => [
        'crud' => 'usuarios',
        // Oculto del menú lateral (menuActual() salta los módulos 'oculto'). El
        // módulo sigue existiendo y es accesible por url (?m=usuario/admin) para
        // quien tenga el permiso. Para volver a mostrarlo, borrar la línea de abajo.
        'oculto' => true,
        // Sin 'Importar': la contraseña es obligatoria en cada alta nueva,
        // así que una carga masiva pediría una columna de contraseñas en claro
        // dentro del archivo. Eso se resuelve aparte, no con esta acción.
        'acciones' => [
            ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
            ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
            // Sin ?id=: la pantalla pregunta de qué usuario antes de abrir el
            // dual box. El atajo con el usuario ya elegido está en el panel de
            // detalle, que es de dónde se llega con una fila en la mano.
            ['etiqueta' => 'Grupos de un usuario', 'modulo' => 'usuario/grupos'],
        ],
    ],

    // Importar acepta el .txt del sistema escolar: el usuario sale del correo y
    // la contraseña es la genérica (ver 'usuario_propio' en tables.php).
    'profesor/admin' => [
        'crud'     => 'profesores',
        'acciones' => [
            ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
            ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
            ['etiqueta' => 'Importar', 'params' => ['accion' => 'importar']],
        ],
    ],
        /* Un alumno vive en dos tablas (alumnos + su usuario), así que no es un
     CRUD simple: el archivo crea, edita y borra ambos en una transaccion*/
    'alumno/admin' => [
        'archivo' => 'alumnos.php',
        'volver'  => 'alumno/admin',
        // Importar crea o actualiza por matrícula; la contraseña es la genérica.
        'acciones' => [
            ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
            ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
            ['etiqueta' => 'Importar', 'params' => ['accion' => 'importar']],
        ],
    ],

    'grupo/admin' => [
        'crud'     => 'grupos',
        'acciones' => [
            ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
            ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
            ['etiqueta' => 'Importar', 'params' => ['accion' => 'importar']],
            ['etiqueta' => 'Permisos de un grupo', 'modulo' => 'grupo/permisos'],
            ['etiqueta' => 'Usuarios de un grupo', 'modulo' => 'grupo/usuarios'],
        ],
    ],

    'modulo/admin' => [
        'crud'     => 'modulos',
        'acciones' => [
            ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
            ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
            ['etiqueta' => 'Importar', 'params' => ['accion' => 'importar']],
            // Listar, crear y editar categorías: todo está en ese CRUD.
            ['etiqueta' => 'Categorías', 'modulo' => 'categoria/admin'],
        ],
    ],

    // Las categorías del menú. No va suelto en el menú: cuelga de Módulos, que
    // es donde se usa. Necesita su fila en `modulos` igual, para permisarlo.
    'categoria/admin' => [
        'crud'   => 'categorias',
        'oculto' => true,
        'volver' => 'modulo/admin',
    ],

    // Instrumentos de evaluación
    'instrumento/admin' => [
        'crud'     => 'instrumentos',
        'acciones' => [
            ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
            ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
            ['etiqueta' => 'Importar', 'params' => ['accion' => 'importar']],
            ['etiqueta' => 'Preguntas de un instrumento', 'modulo' => 'instrumento/preguntas'],
        ],
    ],

    // Lista las preguntas de un instrumento y las reordena. Se llega desde el
    // panel de detalle de un instrumento, o desde el menú (pregunta cuál).
    'instrumento/preguntas' => [
        'archivo' => 'instrumento_preguntas.php',
        'titulo'  => 'Preguntas del instrumento',
        'oculto'  => true,
        'volver'  => 'instrumento/admin',
    ],

    'pregunta/admin' => [
        'crud'     => 'preguntas',
        'acciones' => [
            ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
            ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
            ['etiqueta' => 'Importar', 'params' => ['accion' => 'importar']],
        ],
    ],

    'dimension/admin' => [
        'crud'     => 'dimensiones',
        'acciones' => [
            ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
            ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
            ['etiqueta' => 'Importar', 'params' => ['accion' => 'importar']],
        ],
    ],

    'tipo_pregunta/admin' => [
        'crud'     => 'tipo_preguntas',
        'acciones' => [
            ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
            ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
            ['etiqueta' => 'Importar', 'params' => ['accion' => 'importar']],
        ],
    ],

    // Las dos pantallas de asignación N:N usan el mismo archivo con distinta
    // configuración: cambia el pivote y de qué tabla sale cada lista.
    'grupo/permisos' => [
        'archivo' => 'asignar.php',
        'titulo'  => 'Permisos del grupo',
        // No va en la lista de módulos del menú: se llega desde el panel de
        // detalle de un grupo, o desde las acciones de 'grupo/admin', que
        // entran sin ?id= y preguntan el grupo primero.
        'oculto'  => true,
        'sujeto'  => ['tabla' => 'grupos', 'muestra' => 'nombre'],
        'pivote'  => ['tabla' => 'grupo_modulo', 'propia' => 'grupo_id', 'ajena' => 'modulo_id'],
        'destino' => [
            'tabla'    => 'modulos',
            'muestra'  => 'nombre',
            'agrupa'   => 'categoria',
            'etiqueta' => 'Módulos',
        ],
        'volver' => 'grupo/admin',
    ],

    // El mismo pivote visto desde el otro lado: qué grupos tiene un usuario.
    'usuario/grupos' => [
        'archivo' => 'asignar.php',
        'titulo'  => 'Grupos del usuario',
        'oculto'  => true,
        'sujeto'  => ['tabla' => 'usuarios', 'muestra' => 'usuario'],
        'pivote'  => ['tabla' => 'usuario_grupo', 'propia' => 'usuario_id', 'ajena' => 'grupo_id'],
        'destino' => [
            'tabla'    => 'grupos',
            'muestra'  => 'nombre',
            'etiqueta' => 'Grupos',
        ],
        'volver' => 'usuario/admin',
    ],

    'grupo/usuarios' => [
        'archivo' => 'asignar.php',
        'titulo'  => 'Usuarios del grupo',
        'oculto'  => true,
        'sujeto'  => ['tabla' => 'grupos', 'muestra' => 'nombre'],
        'pivote'  => ['tabla' => 'usuario_grupo', 'propia' => 'grupo_id', 'ajena' => 'usuario_id'],
        'destino' => [
            'tabla'    => 'usuarios',
            'muestra'  => 'usuario',
            'etiqueta' => 'Usuarios',
        ],
        'volver' => 'grupo/admin',
    ],

    // Estructura académica
    'plan/admin' => [
        'crud'     => 'planes_estudio',
        'acciones' => [
            ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
            ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
            ['etiqueta' => 'Importar', 'params' => ['accion' => 'importar']],
        ],
    ],

    'ciclo/admin' => [
        'crud'     => 'ciclos_escolares',
        'acciones' => [
            ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
            ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
            ['etiqueta' => 'Importar', 'params' => ['accion' => 'importar']],
        ],
    ],

    'asignatura/admin' => [
        'crud'     => 'asignaturas',
        'acciones' => [
            ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
            ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
            ['etiqueta' => 'Importar', 'params' => ['accion' => 'importar']],
        ],
    ],

    'coordinador/admin' => [
        'crud'     => 'coordinadores',
        'acciones' => [
            ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
            ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
            ['etiqueta' => 'Importar', 'params' => ['accion' => 'importar']],
            ['etiqueta' => 'Planes de un coordinador', 'modulo' => 'coordinador/planes'],
        ],
    ],

    // Qué planes de estudio cubre un cargo de coordinación. Una licenciatura
    // tiene varias versiones vigentes y todas van con el mismo coordinador;
    // 'pista' muestra la versión junto al nombre para distinguirlas.
    'coordinador/planes' => [
        'archivo' => 'asignar.php',
        'titulo'  => 'Planes del coordinador',
        'oculto'  => true,
        'sujeto'  => ['tabla' => 'coordinadores', 'muestra' => 'nombre'],
        'pivote'  => ['tabla' => 'coordinador_plan', 'propia' => 'coordinador_id', 'ajena' => 'plan_id'],
        'destino' => [
            'tabla'    => 'planes_estudio',
            'muestra'  => 'nombre',
            'pista'    => 'version',
            'etiqueta' => 'Planes',
        ],
        'volver' => 'coordinador/admin',
    ],

    'carga/admin' => [
        'crud'     => 'cargas_academicas',
        'acciones' => [
            ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
            ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
            ['etiqueta' => 'Importar', 'params' => ['accion' => 'importar']],
        ],
    ],

    // Evaluación
    'evaluacion/admin' => [
        'crud'     => 'evaluaciones',
        'acciones' => [
            ['etiqueta' => 'Exportar CSV', 'params' => ['accion' => 'exportar', 'formato' => 'csv']],
            ['etiqueta' => 'Exportar TXT', 'params' => ['accion' => 'exportar', 'formato' => 'txt']],
            ['etiqueta' => 'Importar', 'params' => ['accion' => 'importar']],
        ],
    ],

    // Resultados que llena el sistema al contestar. Solo CRUD básico: sin
    // 'acciones' no hay exportar ni importar (tabla_crud.php responde 404).
    'seleccion/admin' => [
        'crud' => 'selecciones',
    ],

    'comentario/admin' => [
        'crud' => 'comentarios',
    ],

    'respuesta/admin' => [
        'crud' => 'respuestas',
    ],
];
