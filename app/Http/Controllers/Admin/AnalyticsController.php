<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AnalyticsEvent;
use App\Models\Contact;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    private const SOURCE_LABELS = [
        'direct' => 'Accès direct', 'recherche' => 'Moteurs de recherche', 'facebook' => 'Facebook', 'instagram' => 'Instagram',
        'whatsapp' => 'WhatsApp', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'twitter' => 'Twitter / X',
        'linkedin' => 'LinkedIn', 'partenaire' => 'Partenaires', 'site_externe' => 'Autres sites',
    ];

    public function index(Request $request)
    {
        $range = in_array($request->input('range'), ['today', '7', '30', '90'], true) ? $request->input('range') : '7';
        $from = $range === 'today' ? now()->startOfDay() : now()->subDays((int) $range)->startOfDay();

        $events = fn () => AnalyticsEvent::where('created_at', '>=', $from);
        $count = fn (string $type) => (int) $events()->where('type', $type)->count();
        $distinct = fn (string $type, string $col) => (int) $events()->where('type', $type)->distinct()->count($col);

        $visitors = $distinct('page_view', 'visitor_id');
        $sessions = $distinct('page_view', 'session_id');

        $orders = Order::where('created_at', '>=', $from)->whereNotIn('status', ['cancelled', 'canceled']);
        $ordersCount = (clone $orders)->count();
        $revenue = (float) (clone $orders)->sum('total_amount');

        $kpis = [
            'visitors'      => $visitors,
            'sessions'      => $sessions,
            'page_views'    => $count('page_view'),
            'product_views' => $count('product_view'),
            'add_to_cart'   => $count('add_to_cart'),
            'checkouts'     => $distinct('begin_checkout', 'session_id'),
            'orders'        => $ordersCount,
            'revenue'       => $revenue,
            'conversion'    => $sessions > 0 ? round($ordersCount / $sessions * 100, 1) : 0,
            'whatsapp'      => $count('whatsapp_click'),
            'phone'         => $count('phone_click'),
            'chat'          => $count('chatbot_message'),
            'chat_people'   => $distinct('chatbot_message', 'visitor_id'),
            'requests'      => Contact::where('created_at', '>=', $from)->count() + $count('quote_request'),
        ];

        // Entonnoir (sessions distinctes à chaque étape)
        $funnel = [
            ['Visites', $sessions],
            ['Produits consultés', $distinct('product_view', 'session_id')],
            ['Ajouts au panier', $distinct('add_to_cart', 'session_id')],
            ['Passages en caisse', $distinct('begin_checkout', 'session_id')],
            ['Commandes', $ordersCount],
        ];

        // Produits les plus consultés
        $views = $events()->where('type', 'product_view')->whereNotNull('product_id')
            ->selectRaw('product_id, COUNT(*) as views, COUNT(DISTINCT visitor_id) as visitors')
            ->groupBy('product_id')->orderByDesc('views')->limit(10)->get();
        $carts = $events()->where('type', 'add_to_cart')->whereNotNull('product_id')
            ->selectRaw('product_id, COUNT(*) as n')->groupBy('product_id')->pluck('n', 'product_id');
        $names = Product::whereIn('id', $views->pluck('product_id'))->pluck('name', 'id');
        $topProducts = $views->map(fn ($r) => [
            'name' => $names[$r->product_id] ?? 'Produit supprimé', 'views' => (int) $r->views,
            'visitors' => (int) $r->visitors, 'carts' => (int) ($carts[$r->product_id] ?? 0),
        ]);

        // Sources de trafic
        $sourcesRaw = $events()->where('type', 'page_view')
            ->selectRaw('source, COUNT(DISTINCT session_id) as sessions')->groupBy('source')->orderByDesc('sessions')->get();
        $sources = $sourcesRaw->map(fn ($r) => ['label' => self::SOURCE_LABELS[$r->source] ?? ucfirst($r->source), 'sessions' => (int) $r->sessions]);

        $externalSites = $events()->where('type', 'page_view')->where('source', 'site_externe')->whereNotNull('referrer_host')
            ->selectRaw('referrer_host, COUNT(DISTINCT session_id) as sessions')->groupBy('referrer_host')->orderByDesc('sessions')->limit(5)->get();

        $campaigns = $events()->where('type', 'page_view')->whereNotNull('campaign')
            ->selectRaw('campaign, COUNT(DISTINCT session_id) as sessions')->groupBy('campaign')->orderByDesc('sessions')->limit(5)->get();

        $devices = $events()->where('type', 'page_view')
            ->selectRaw('device, COUNT(DISTINCT session_id) as sessions')->groupBy('device')->pluck('sessions', 'device');

        $topPages = $events()->where('type', 'page_view')
            ->selectRaw('path, COUNT(*) as n')->groupBy('path')->orderByDesc('n')->limit(8)->get();

        // Courbe quotidienne
        $daily = $events()->where('type', 'page_view')
            ->selectRaw('DATE(created_at) as d, COUNT(DISTINCT visitor_id) as visitors, COUNT(*) as views')
            ->groupBy(DB::raw('DATE(created_at)'))->get()->keyBy('d');
        $dailyOrders = Order::where('created_at', '>=', $from)->whereNotIn('status', ['cancelled', 'canceled'])
            ->selectRaw('DATE(created_at) as d, COUNT(*) as n')->groupBy(DB::raw('DATE(created_at)'))->pluck('n', 'd');

        $labels = $visitorsSeries = $viewsSeries = $ordersSeries = [];
        for ($day = $from->copy(); $day->lte(now()); $day->addDay()) {
            $key = $day->toDateString();
            $labels[] = $day->format('d/m');
            $visitorsSeries[] = (int) ($daily[$key]->visitors ?? 0);
            $viewsSeries[] = (int) ($daily[$key]->views ?? 0);
            $ordersSeries[] = (int) ($dailyOrders[$key] ?? 0);
        }

        $tracking = [
            'since' => AnalyticsEvent::min('created_at'),
            'total' => AnalyticsEvent::count(),
        ];

        return view('admin.analytics', compact(
            'range', 'kpis', 'funnel', 'topProducts', 'sources', 'externalSites', 'campaigns',
            'devices', 'topPages', 'labels', 'visitorsSeries', 'viewsSeries', 'ordersSeries', 'tracking'
        ));
    }
}
