<?php

namespace App\Http\Middleware;

use App\Services\CountryDetector;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AssignCountry
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->user();

        // an admin using "Login as user" would give the member the admin's country
        if ($user && ! ($request->hasSession() && $request->session()->has('impersonator_id'))) {
            CountryDetector::assign($user, $request);
        }

        return $response;
    }
}
