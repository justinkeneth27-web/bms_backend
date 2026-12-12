<?php

namespace App\Http\Middleware;

use App\Support\BarangayTable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetBarangayTableContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum');
        $barangay = BarangayTable::normalize($user?->barangay);

        if (!$barangay) {
            config(['barangay.current' => null]);
            return $next($request);
        }

        config(['barangay.current' => $barangay]);

        return $next($request);
    }
}
