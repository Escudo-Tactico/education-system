<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\Env;
use App\Core\Http;
use App\Core\Session;
use App\Middlewares\BitacoraMiddleware;

/**
 * Controlador de autenticación: inicio de sesión, registro controlado y recuperación.
 */
final class AuthController extends BaseController
{
    public function login(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $correo = trim((string) ($body['correo'] ?? ''));
        $password = (string) ($body['password'] ?? '');

        if ($correo === '' || $password === '') {
            return Http::json(['mensaje' => 'Ingresa tu correo o usuario y tu contraseña.'], 400);
        }

        $identificadorSeguro = str_replace('"', '\"', $correo);
        $consulta = $this->supabase->select(
            'Usuarios',
            'id_usuario,id_rol,nombre_usuario,correo,contraseña,estado,Roles(Id_Rol,Nombre_rol)',
            ['or' => "(correo.eq.\"{$identificadorSeguro}\",nombre_usuario.eq.\"{$identificadorSeguro}\")"],
            ['maybeSingle' => true]
        );

        if ($consulta['error'] !== null) {
            return $this->logAndRespondError('AuthController::login', $consulta['error'], 'No se pudo iniciar sesión en este momento.', 500);
        }

        $usuario = $consulta['data'];
        if (!is_array($usuario)) {
            return Http::json(['mensaje' => 'Correo o contraseña incorrectos. Inténtalo nuevamente.'], 401);
        }

        $estado = $usuario['estado'] ?? null;
        if ($estado !== null && $estado !== '' && strtolower((string) $estado) !== 'activo' && (string) $estado !== '1') {
            return Http::json(['mensaje' => 'Tu cuenta se encuentra inactiva. Contacta con Dirección o Superadministrador.'], 403);
        }

        $hashGuardado = (string) ($usuario['contraseña'] ?? '');
        if ($hashGuardado === '' || !str_starts_with($hashGuardado, '$2') || !password_verify($password, $hashGuardado)) {
            return Http::json(['mensaje' => 'Correo o contraseña incorrectos. Inténtalo nuevamente.'], 401);
        }

        $nombreRol = (string) ($usuario['Roles']['Nombre_rol'] ?? 'Representante');
        $payload = [
            'id_usuario' => $usuario['id_usuario'],
            'id_rol' => $usuario['id_rol'],
            'nombre_usuario' => $usuario['nombre_usuario'],
            'correo' => $usuario['correo'],
            'Nombre_rol' => $nombreRol,
        ];

        $token = Session::iniciar($payload);

        BitacoraMiddleware::registrarBitacora(
            $this->supabase,
            $usuario['id_usuario'],
            'INICIO_SESION',
            "Inicio de sesión ({$nombreRol})"
        );

        return Http::json([
            'mensaje' => 'Inicio de sesión exitoso.',
            'token' => $token,
            'usuario' => $payload,
        ], 200);
    }

    public function registrarRepresentantePublico(array $req): array
    {
        if (!Env::bool('ALLOW_PUBLIC_REGISTRATION', false)) {
            return Http::json([
                'mensaje' => 'El registro público está deshabilitado. Las cuentas deben ser creadas por Dirección o Secretaría.',
            ], 403);
        }

        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $body = $req['body'] ?? [];
        $nombreUsuario = trim((string) ($body['nombre_usuario'] ?? ''));
        $correo = trim((string) ($body['correo'] ?? ''));
        $password = (string) ($body['password'] ?? '');
        $cedula = trim((string) ($body['cedula'] ?? ''));
        $nombres = trim((string) ($body['Nombres'] ?? ''));
        $apellidos = trim((string) ($body['Apellidos'] ?? ''));
        $telefono = trim((string) ($body['telefono'] ?? ''));
        $direccion = trim((string) ($body['direccion'] ?? ''));

        if ($nombreUsuario === '' || $correo === '' || $password === '' || $cedula === '' || $nombres === '' || $apellidos === '') {
            return Http::json(['mensaje' => 'Completa todos los campos obligatorios para el registro.'], 400);
        }

        $rolRes = $this->supabase->select(
            'Roles',
            'Id_Rol,Nombre_rol',
            ['Nombre_rol' => 'ilike.*representante*'],
            ['maybeSingle' => true]
        );

        $rolRep = $rolRes['data'] ?? null;
        if (!is_array($rolRep)) {
            return Http::json(['mensaje' => 'El rol de Representante no está configurado en la tabla Roles.'], 400);
        }

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
        $usuarioRes = $this->supabase->insert('Usuarios', [
            'id_rol' => $rolRep['Id_Rol'],
            'nombre_usuario' => $nombreUsuario,
            'correo' => $correo,
            'contraseña' => $hash,
            'estado' => 'activo',
            'fecha_creacion' => gmdate('c'),
        ], true);

        if ($usuarioRes['error'] !== null || !is_array($usuarioRes['data'])) {
            return $this->logAndRespondError(
                'AuthController::registrarRepresentantePublico',
                (string) ($usuarioRes['error'] ?? 'Error creando usuario'),
                'No se pudo completar el registro. Verifica si el correo o usuario ya existen.',
                400
            );
        }

        $usuarioCreado = $usuarioRes['data'];
        unset($usuarioCreado['contraseña']);

        $repRes = $this->supabase->insert('Representantes', [
            'id_usuario' => $usuarioCreado['id_usuario'],
            'cedula' => $cedula,
            'Nombres' => $nombres,
            'Apellidos' => $apellidos,
            'telefono' => $telefono,
            'correo' => $correo,
            'direccion' => $direccion,
        ]);

        if ($repRes['error'] !== null) {
            return $this->logAndRespondError(
                'AuthController::registrarRepresentantePublico',
                $repRes['error'],
                'No se pudo completar el registro del representante.',
                400
            );
        }

        return Http::json([
            'mensaje' => 'Cuenta de representante registrada correctamente. Ya puedes iniciar sesión.',
            'usuario' => $usuarioCreado,
        ], 201);
    }

    public function recuperarPassword(array $req): array
    {
        if ($err = $this->asegurarDb()) {
            return $err;
        }

        $correo = trim((string) ($req['body']['correo'] ?? ''));
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            return Http::json(['mensaje' => 'Por favor, ingresa un correo electrónico válido.'], 400);
        }

        $res = $this->supabase->select('Usuarios', 'id_usuario,correo', ['correo' => "eq.{$correo}"], ['maybeSingle' => true]);
        if ($res['error'] !== null) {
            return $this->logAndRespondError('AuthController::recuperarPassword', $res['error'], 'No se pudo procesar la solicitud de recuperación.', 500);
        }

        $usuario = $res['data'];
        if (!is_array($usuario)) {
            return Http::json(['mensaje' => 'No existe ninguna cuenta afiliada a ese correo electrónico.'], 404);
        }

        BitacoraMiddleware::registrarBitacora(
            $this->supabase,
            $usuario['id_usuario'],
            'RECUPERAR_PASSWORD',
            "Solicitud de recuperación de contraseña para {$correo}"
        );

        return Http::json([
            'mensaje' => 'Solicitud de recuperación registrada en el sistema. El envío automático de correos aún está pendiente de configuración; contacta con Dirección o Superadministrador si requieres restablecimiento inmediato.',
        ], 202);
    }

    public function logout(array $req): array
    {
        $headers = $req['headers'] ?? [];
        $authHeader = '';
        foreach ($headers as $key => $val) {
            if (strtolower((string) $key) === 'authorization') {
                $authHeader = trim((string) $val);
                break;
            }
        }
        $token = str_starts_with($authHeader, 'Bearer ') ? trim(substr($authHeader, 7)) : null;
        Session::cerrar($token);

        return Http::json(['mensaje' => 'Sesión cerrada correctamente.'], 200);
    }
}
