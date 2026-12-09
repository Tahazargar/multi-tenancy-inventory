<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\CurrentTenant;
use Closure;
use Illuminate\Http\Request;

class ResolveTenant
{
    public function __construct(private CurrentTenant $current) {}

    public function handle(Request $request, Closure $next)
    {
        $subdomain = $request->header('X-Tenant')
            ?? explode('.', $request->getHost())[0];

        $tenant = Tenant::where('subdomain', $subdomain)->first();

        abort_if(! $tenant, 404, 'Tenant not found.');

        $this->current->set($tenant);

        return $next($request);
    }
}