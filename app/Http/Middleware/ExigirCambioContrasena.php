<?php

namespace App\Http\Middleware;

use App\Filament\Admin\Auth\CambiarContrasena;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Si el administrador asignó o restableció la contraseña del usuario
 * (users.debe_cambiar_password), toda pantalla del panel lleva a "Cambiar
 * contraseña" hasta que la cambie. Cerrar sesión sigue permitido.
 */
class ExigirCambioContrasena
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Filament::auth()->user();

        if ($user?->debe_cambiar_password
            && ! $request->routeIs(CambiarContrasena::getRouteName())
            && ! $request->routeIs(Filament::getCurrentPanel()?->generateRouteName('auth.logout') ?? 'filament.admin.auth.logout')) {
            return redirect()->to(CambiarContrasena::getUrl());
        }

        return $next($request);
    }
}
