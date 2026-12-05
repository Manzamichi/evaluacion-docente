<?php

declare(strict_types=1);

// --- Validación genérica (login local, mientras no se retoma AD) ---

function validarUsuarioGenerico(string $usuario): bool
{
    $usuario = trim($usuario);
    $longitud = strlen($usuario);

    return $longitud >= 3 && $longitud <= 50 && preg_match('/^[A-Za-z0-9_.]+$/', $usuario) === 1;
}

function validarPasswordGenerica(string $password): bool
{
    $longitud = strlen($password);

    return $longitud >= 8 && $longitud <= 64;
}

// Matrícula de un alumno: exactamente 8 dígitos.
function validarMatriculaAlumno(string $matricula): bool
{
    return preg_match('/^\d{8}$/', trim($matricula)) === 1;
}

/**
 * Url de un módulo: "recurso/accion". Es la llave con la que la tabla `modulos`
 * se cruza con el registro de src/modules.php, así que se mantiene con el mismo
 * formato acotado aunque nunca se use para armar una ruta de archivo.
 */
function validarUrlModulo(string $url): bool
{
    return preg_match('#^[a-zA-Z0-9_]+(/[a-zA-Z0-9_]+)*$#', trim($url)) === 1;
}

// Clave y versión de un plan de estudio: solo dígitos.
function validarSoloNumeros(string $valor): bool
{
    return preg_match('/^\d+$/', trim($valor)) === 1;
}

// Siglas de un plan de estudio: solo letras (con acentos y ñ).
function validarSoloLetras(string $valor): bool
{
    return preg_match('/^\p{L}+$/u', trim($valor)) === 1;
}

// --- Validación estricta de cuentas INET (retomar cuando vuelva el login con AD) ---

function validarMatricula(string $matricula): bool
{
    return (bool) preg_match('/^a\d{8}$/', strtolower(trim($matricula)));
}

function validarPasswordComplejidad(string $password): bool
{
    if (strlen($password) < 8) {
        return false;
    }

    $reglas = [
        '/[A-Z]/',         // mayúsculas
        '/[a-z]/',         // minúsculas
        '/[0-9]/',         // números
        '/[^A-Za-z0-9@]/', // símbolos; "@" queda excluido a propósito
    ];

    $cumplidas = 0;
    foreach ($reglas as $regla) {
        if (preg_match($regla, $password) === 1) {
            $cumplidas++;
        }
    }

    return $cumplidas >= 3;
}
