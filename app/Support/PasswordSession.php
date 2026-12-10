<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;

final class PasswordSession
{
    public const KEY = 'auth_password_fingerprint';

    public static function fingerprint(Authenticatable $user): string
    {
        // Hanya penanda server-side; kata sandi maupun hash aslinya tidak dikirim ke browser.
        $binding = $user->getAuthIdentifier().'|'.$user->getAuthPassword();
        if ($user->getRememberToken()) {
            // Rotasi saat arsip/pulihkan mencegah sesi lama hidup kembali sesudah
            // deleted_at dikosongkan, tanpa menambah kolom atau menyentuh user lain.
            $binding .= '|'.$user->getRememberToken();
        }

        return hash_hmac('sha256', $binding, (string) config('app.key'));
    }
}
