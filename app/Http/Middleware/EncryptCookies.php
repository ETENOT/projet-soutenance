<?php

namespace App\Http\Middleware;

use Illuminate\Cookie\Middleware\EncryptCookies as Middleware;

class EncryptCookies extends Middleware
{
    /**
     * The names of the cookies that should not be encrypted.
     *
     * @var array<int, string>
     */
    protected $except = [
        // Fuseau horaire du navigateur, posé en JavaScript (donc jamais chiffré) — voir App\Support\Fuseau
        'fuseau',
    ];
}
