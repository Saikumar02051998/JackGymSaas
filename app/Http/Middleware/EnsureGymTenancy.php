<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureGymTenancy
{
    /**
     * Stop the request when a route-bound record belongs to another gym.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $gymId = current_gym()?->id;
        $route = $request->route();

        if ($gymId && $route) {
            foreach ($route->parameters() as $parameter) {
                if (! $parameter instanceof Model) {
                    continue;
                }

                $ownerId = $parameter->getAttribute('gym_id');

                if ($ownerId !== null && (int) $ownerId !== (int) $gymId) {
                    abort(404);
                }
            }
        }

        return $next($request);
    }
}
