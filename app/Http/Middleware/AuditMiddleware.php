<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;

class AuditMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        
        if ($request->user() && $request->method() !== 'GET') {
            AuditLog::create([
                'user_id' => $request->user()->id,
                'action' => strtolower($request->method()) . '_' . str_replace('/', '_', $request->path()),
                'resource_type' => $request->path(),
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);
        }
        
        return $response;
    }
}