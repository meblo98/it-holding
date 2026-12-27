<?php

namespace App\Http\Middleware;

use App\Models\Product;
use App\Services\Analytics;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Enregistre les pages vues et les actions clés des visiteurs (après la réponse, sans la ralentir ni la casser). */
class TrackVisit
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            $this->track($request, $response);
        } catch (\Throwable $e) {
            // jamais bloquant
        }

        return $response;
    }

    private function track(Request $request, Response $response): void
    {
        $name = (string) optional($request->route())->getName();

        if ($name === '' || str_starts_with($name, 'admin.') || str_starts_with($request->path(), 'admin')
            || in_array($name, ['chat.messages', 'track.event'], true)) {
            return;
        }

        $status = $response->getStatusCode();
        $ok = $status >= 200 && $status < 400;

        if ($request->isMethod('GET') && $status === 200 && !$request->ajax() && !$request->expectsJson()
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            Analytics::record('page_view');

            if ($name === 'shop.show') {
                $productId = Product::where('slug', $request->route('slug'))->value('id');
                if ($productId) {
                    Analytics::record('product_view', ['product_id' => $productId]);
                }
            } elseif ($name === 'shop.checkout') {
                Analytics::record('begin_checkout');
            }

            return;
        }

        if (!$request->isMethod('POST') || !$ok) {
            return;
        }

        $hasErrors = $request->hasSession() && $request->session()->has('errors');

        match ($name) {
            'shop.addToCart'    => $hasErrors ?: Analytics::record('add_to_cart', ['product_id' => (int) $request->route('id')]),
            'contact.store'     => $hasErrors ?: Analytics::record('contact_submit'),
            'shop.requestQuote' => $hasErrors ?: Analytics::record('quote_request'),
            'chat.send'         => Analytics::record('chatbot_message'),
            default             => null,
        };
    }
}
