<?php

namespace App\Http\Controllers;

use App\Models\Client;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Routing\Controller as BaseController;

class Controller extends BaseController
{
    use AuthorizesRequests, DispatchesJobs, ValidatesRequests;

    /**
     * The buyer signed in on this session, or null.
     *
     * Buyers don't use Laravel's auth guard: the session only holds their email.
     * Actions must use this instead of a client id sent by the browser.
     */
    protected function currentClient(): ?Client
    {
        $email = session('clientemail');

        return $email ? Client::where('email', $email)->first() : null;
    }
}
