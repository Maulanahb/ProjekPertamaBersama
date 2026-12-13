<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictDemoAccount
{
    /**
     * Blokir akun demo (is_demo=true) dari aksi sensitif manajemen akun, keamanan, dan hapus data asli.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isDemo()) {
            abort(403, 'Aksi ini dibatasi pada akun mode demo demi melindungi data dan akun asli.');
        }

        return $next($request);
    }
}
