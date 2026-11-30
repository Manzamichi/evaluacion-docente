-- Migración: pantalla de planes de un coordinador
--
-- Registra 'coordinador/planes', que asigna planes de estudio a un cargo de
-- coordinación sobre el pivote coordinador_plan (ya creado por
-- 2026-11-18_tablas_academicas.sql). No cambia tablas.
--
-- Una instalación nueva no la necesita: database/seed.sql ya trae esta fila.
--
--   docker exec -i evaluacion_docente_db mysql -uapp_user -papp_password \
--       evaluacion_docente < database/migrations/2026-11-30_modulo_coordinador_planes.sql

SET NAMES utf8mb4;

USE evaluacion_docente;

INSERT INTO modulos (nombre, descripcion, url, categoria, orden) VALUES
    ('Planes del coordinador', 'Planes que cubre un cargo', 'coordinador/planes', 'Académico', 45)
ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), categoria = VALUES(categoria), orden = VALUES(orden);
