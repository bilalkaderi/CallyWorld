<?php

namespace App\Http\Middleware;

use App\Models\Client;
use Closure;
use Illuminate\Http\Request;

/**
 * Lets the request through only when a buyer is signed in on this session.
 */
class EnsureClientIsSignedIn
{
    public function handle(Request $request, Closure $next)
    {
        $email = session('clientemail');

        if (!$email || !Client::where('email', $email)->exists()) {
            // The storefront scripts read this message from a normal JSON response.
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => 'Sign in first!']);
            }

            return redirect()->route('home')->with('message', 'Sign in first!');
        }

        return $next($request);
    }
}
