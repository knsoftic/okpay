<?php

namespace App\Http\Middleware;

use App\Support\Workspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Decides whose account a panel page works with (see Workspace), and logs out
 * an account that the admin has switched off.
 */
class OpenWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'This account is switched off.'], 401)
                : redirect()->route('login')->withErrors(['pin' => 'This account is switched off. Ask the admin.']);
        }

        // {workspace} only exists in admin routes: the admin is working in that account.
        $visited = $request->route('workspace');
        abort_if($visited !== null && ! $user->is_admin, 403);
        // Controllers get the account from the workspace, not as a method argument.
        $request->route()->forgetParameter('workspace');

        $workspace = $visited !== null
            ? new Workspace($visited, visiting: true)
            : new Workspace($user->is_admin ? null : $user);

        $request->attributes->set(Workspace::class, $workspace);
        View::share('workspace', $workspace);

        return $next($request);
    }
}
