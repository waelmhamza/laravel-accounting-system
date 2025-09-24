<?php

namespace App\Http\Middleware;

use App\Constants\MessageConstants;
use App\Http\Controllers\ApiResponseTrait;
use App\Traits\ApiResponseTrait as TraitsApiResponseTrait;
use Closure;
use Illuminate\Http\Request;

class CheckInactiveRole
{
    use TraitsApiResponseTrait;

    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        if (auth()->check() && auth()->user()->hasRole('Inactive')) {
            return $this->apiResponse(null, 'You are not allowed to access this resource because your account is inactive.', 403);
        }
        return $next($request);
    }
}
