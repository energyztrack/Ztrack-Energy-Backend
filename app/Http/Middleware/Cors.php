<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class Cors
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        $allowedOrigins = [
            'http://localhost:57428',
            'http://127.0.0.1:64618',
            'http://localhost:64618',
            'http://10.0.2.2',
            'http://127.0.0.1:8000',
            'http://127.0.0.1:8085',
            'http://localhost:8085',
            'http://192.168.1.34:8085',
            'http://192.168.1.38:8085',
        ];

        $origin = (string) $request->header('Origin', '');
        $isLocalDevOrigin = (bool) preg_match(
            '#^https?://(localhost|127\.0\.0\.1|10\.0\.2\.2|192\.168\.\d{1,3}\.\d{1,3})(:\d+)?$#',
            $origin
        );

        if ($origin !== '' && (in_array($origin, $allowedOrigins, true) || $isLocalDevOrigin)) {
            $response->headers->set('Access-Control-Allow-Origin', $origin);
            $response->headers->set('Access-Control-Allow-Credentials', 'true');
            $response->headers->set('Vary', 'Origin');
        } else {
            $response->headers->set('Access-Control-Allow-Origin', '*');
        }

        $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', 'Content-Type, Authorization, X-Requested-With, X-CSRF-TOKEN, Accept, Origin');
        $response->headers->set('Access-Control-Expose-Headers', 'Content-Disposition, Content-Type, Content-Length');

        if ($request->getMethod() === 'OPTIONS') {
            $response->setStatusCode(200);
            $response->setContent(null);
        }

        return $response;
    }
        

}