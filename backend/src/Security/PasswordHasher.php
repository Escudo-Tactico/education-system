<?php

declare(strict_types=1);

namespace App\Security;

/**
 * Compatibilidad con el requisito académico de MD5 aplicado dos veces.
 *
 * El resultado se utiliza como contraseña de entrada de Supabase Auth.
 * Supabase Auth sigue almacenando su propio hash con sal; este valor no se
 * guarda en public.usuarios ni se devuelve al cliente.
 */
final class PasswordHasher
{
    public static function toAuthPassword(string $password): string
    {
        return md5(md5($password));
    }
}
