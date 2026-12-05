<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        // Vide : la notification de PVit arrive par routes/api.php (POST /api/pvit/callback),
        // groupe « api » qui ne vérifie pas le jeton CSRF
    ];
}
