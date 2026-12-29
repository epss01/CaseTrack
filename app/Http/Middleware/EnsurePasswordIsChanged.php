<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordIsChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User
            && $user->must_change_password
            && ! $request->routeIs('password.change.edit', 'password.change.update', 'logout')) {
            return redirect()
                ->route('password.change.edit')
                ->with('warning', __('You must set a new password before continuing.'));
        }

        return $next($request);
    }
}
