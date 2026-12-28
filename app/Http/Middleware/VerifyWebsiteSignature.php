<?php

namespace App\Http\Middleware;

use App\Infrastructure\Website\RequestSignature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets in only the website: every request carries a signature made with the shared secret.
 */
class VerifyWebsiteSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('website.secret');

        abort_if($secret === '', 503, 'The website connection is not configured.');
        abort_unless(RequestSignature::valid(
            (string) $request->header(RequestSignature::HEADER),
            $request->method(),
            (string) ($request->server('REQUEST_URI') ?: $request->getRequestUri()),
            (string) $request->getContent(),
            $secret,
            (int) config('website.tolerance'),
        ), 401, 'Invalid signature.');

        return $next($request);
    }
}
