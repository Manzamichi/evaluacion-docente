-- Datos de prueba para evaluacion_docente

-- Sin esto, un cliente mysql cuyo juego por defecto sea latin1 guarda los
-- acentos de este archivo doblemente codificados ("Comité" -> "ComitÃ©").
SET NAMES utf8mb4;

USE evaluacion_docente;

-- Cuentas locales de prueba (mientras no se retoma el login con Directorio Activo).
-- password_hash generado con password_hash($plano, PASSWORD_DEFAULT):
--   admin1   / Admin123!
--   alumno1  / Alumno123!
--   docente1 / Docente123!
-- tipo: 0 = otro, 1 = profesor, 2 = alumno.
INSERT INTO usuarios (usuario, correo, password_hash, tipo) VALUES
    ('admin1', 'admin1@evaluaciondocente.local', '$2y$12$.IISUeAsMxnje8rRC7yQvuW6m.BAFDEiK01wkBOBeFe.ZIcRXZSPK', 0),
    ('alumno1', 'alumno1@evaluaciondocente.local', '$2y$10$weJZQLbx5jDL/wFawdzU9uohaxgYXpSq2NCS1LexS2/gx8whUweqa', 2),
    ('docente1', 'docente1@evaluaciondocente.local', '$2y$10$/sbf3KpCJk7S7mwvWKIw1OMqYE/FqztrsG.JFZvaiSycwQq3B5CCW', 1)
ON DUPLICATE KEY UPDATE usuario = usuario;

-- Grupos = roles. es_admin = 1 ve todos los módulos sin necesidad de asignarlos.
INSERT INTO grupos (nombre, descripcion, es_admin) VALUES
    ('Administrador', 'Acceso total al sistema', 1),
    ('Profesor', 'Personal docente', 0),
    ('Alumno', 'Estudiantes', 0),
    ('Comité', 'Consulta de reportes', 0)
ON DUPLICATE KEY UPDATE nombre = nombre;

-- Categorías del menú. Van antes que los módulos: modulos.categoria es FK.
INSERT INTO categorias (nombre, orden) VALUES
    ('Seguridad', 10),
    ('Instrumentos', 20),
    ('Académico', 30),
    ('Evaluación', 40)
ON DUPLICATE KEY UPDATE orden = VALUES(orden);

-- Módulos = pantallas. La `url` debe existir en src/modules.php para poder
-- abrirse; si no, aparece en el menú pero responde 404.
INSERT INTO modulos (nombre, descripcion, url, categoria, orden) VALUES
    ('Usuarios', 'Alta y baja de cuentas',        'usuario/admin',  'Seguridad', 10),
    ('Profesores', 'Personal docente y su cuenta', 'profesor/admin', 'Seguridad', 15),
    ('Alumnos',  'Alumnos y su cuenta',           'alumno/admin',   'Seguridad', 15),
    ('Grupos',   'Roles y sus permisos',          'grupo/admin',    'Seguridad', 20),
    ('Módulos',  'Pantallas registradas',         'modulo/admin',   'Seguridad', 30),
    ('Categorías', 'Categorías del menú',         'categoria/admin','Seguridad', 35),
    ('Permisos del grupo', 'Módulos de un grupo', 'grupo/permisos', 'Seguridad', 40),
    ('Usuarios del grupo', 'Miembros de un grupo','grupo/usuarios', 'Seguridad', 50),
    ('Grupos del usuario', 'Roles de una cuenta', 'usuario/grupos', 'Seguridad', 60),
    ('Instrumentos', 'Instrumentos de evaluación',  'instrumento/admin',   'Instrumentos', 10),
    ('Preguntas del instrumento', 'Ver y ordenar sus preguntas', 'instrumento/preguntas', 'Instrumentos', 15),
    ('Preguntas',    'Preguntas de cada instrumento', 'pregunta/admin',    'Instrumentos', 20),
    ('Dimensiones',  'Dimensiones que agrupan preguntas', 'dimension/admin', 'Instrumentos', 30),
    ('Tipos de pregunta', 'Formatos de respuesta', 'tipo_pregunta/admin', 'Instrumentos', 40),
    ('Planes de estudio', 'Planes y sus versiones',   'plan/admin',        'Académico', 10),
    ('Ciclos escolares', 'Semestres y el ciclo activo', 'ciclo/admin',     'Académico', 20),
    ('Asignaturas',  'Materias de cada plan',         'asignatura/admin',  'Académico', 30),
    ('Coordinadores', 'Cargos de coordinación',       'coordinador/admin', 'Académico', 40),
    ('Planes del coordinador', 'Planes que cubre un cargo', 'coordinador/planes', 'Académico', 45),
    ('Cargas académicas', 'Alumno, asignatura y profesor por ciclo', 'carga/admin', 'Académico', 50),
    ('Evaluaciones', 'Periodos de evaluación',        'evaluacion/admin',  'Evaluación', 10),
    ('Selecciones',  'Quién ya evaluó cada carga',    'seleccion/admin',   'Evaluación', 20),
    ('Comentarios',  'Comentarios anónimos',          'comentario/admin',  'Evaluación', 30),
    ('Respuestas',   'Respuestas anónimas',           'respuesta/admin',   'Evaluación', 40)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), categoria = VALUES(categoria), orden = VALUES(orden);

-- admin1 es Administrador; los otros dos, su grupo correspondiente.
INSERT IGNORE INTO usuario_grupo (usuario_id, grupo_id)
SELECT u.id, g.id
FROM usuarios u
JOIN grupos g ON (u.usuario, g.nombre) IN (
    ('admin1', 'Administrador'),
    ('docente1', 'Profesor'),
    ('alumno1', 'Alumno')
);

-- docente1 es el profesor de prueba: su cuenta ya existe arriba.
INSERT INTO profesores (clave, nombres, apellido_paterno, apellido_materno, grado, correo, usuario_id)
SELECT 'P0001', 'Docente', 'de', 'Prueba', 'Mtro.', 'docente1@evaluaciondocente.local', id
FROM usuarios
WHERE usuario = 'docente1'
ON DUPLICATE KEY UPDATE clave = clave;
