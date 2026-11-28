<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Lets the request through only when a courier is signed in on this session.
 */
class EnsureCourierIsSignedIn
{
    public function handle(Request $request, Closure $next)
    {
        if (!session()->has('deliveryman')) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => 'Sign in first!'], 401);
            }

            return redirect()->route('deliverylogin');
        }

        return $next($request);
    }
}
