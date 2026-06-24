<?php

namespace App\Http\Middleware;

use App\Support\ProductContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveProductContext
{
    /**
     * @param Closure(Request): Response $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $host = strtolower($request->getHost());
        $mapping = config('flexee.product_hosts', [])[$host] ?? null;

        if (is_array($mapping)) {
            $context = ProductContext::fromMapping($host, $mapping);

            $this->attachContext($request, $context);

            return $next($request);
        }

        if ($this->isManagedFlexeeHost($host)) {
            abort(404);
        }

        $this->attachContext($request, ProductContext::none($host));

        return $next($request);
    }

    private function attachContext(Request $request, ProductContext $context): void
    {
        $request->attributes->set(ProductContext::class, $context);
        $request->attributes->set('product_context', $context);
        app()->instance(ProductContext::class, $context);
    }

    private function isManagedFlexeeHost(string $host): bool
    {
        foreach (config('flexee.managed_domains', []) as $domain) {
            if ($host === $domain || str_ends_with($host, ".{$domain}")) {
                return true;
            }
        }

        return false;
    }
}
