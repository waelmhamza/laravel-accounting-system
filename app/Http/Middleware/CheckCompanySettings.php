<?php

namespace App\Http\Middleware;

use App\Models\CompanySetting;
use App\Traits\ApiResponseTrait as TraitsApiResponseTrait;
use Closure;
use Illuminate\Http\Request;

class CheckCompanySettings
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
        if (!CompanySetting::first()) {
            return $this->apiResponse(null, 'Company Settings Can Not Be Embty.', 403);
        }
        return $next($request);
    }
}
