<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Unauthenticated.',
                ], 401);
            }

            return redirect()->guest(route('login'));
        }

        $allowedRoles = collect($roles)
            ->flatMap(fn (string $role) => preg_split('/[|,]/', $role))
            ->map(fn (string $role) => trim($role))
            ->filter()
            ->values();

        foreach ($allowedRoles as $role) {
            $isAllowed = match ($role) {
                User::ROLE_ADMIN => $user->isAdmin(),
                User::ROLE_PEMANTAU => $user->isPemantau(),
                User::ROLE_MASYARAKAT => $user->isMasyarakat(),
                default => $user->role === $role,
            };

            if ($isAllowed) {
                return $next($request);
            }
        }

        abort(403, 'Unauthorized action. Anda tidak memiliki hak akses ke halaman ini.');
    }
}