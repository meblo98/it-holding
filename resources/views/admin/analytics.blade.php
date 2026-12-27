@extends('layouts.admin')
@section('title', 'Statistiques du site')
@section('content')
@php
    $fmt = fn ($n) => number_format($n, 0, ',', ' ');
    $ranges = ['today' => "Aujourd'hui", '7' => '7 jours', '30' => '30 jours', '90' => '90 jours'];
    $sessionsTotal = max(1, collect($devices)->sum());
    $sourceTotal = max(1, $sources->sum('sessions'));
    $funnelMax = max(1, $funnel[0][1]);
@endphp

<div class="mb-6 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Statistiques du site</h1>
        <p class="text-sm text-gray-500">Visiteurs, clics, produits consultés, paniers, commandes et sources de trafic. Aucune donnée personnelle n'est collectée.</p>
    </div>
    <div class="inline-flex rounded-lg border border-gray-200 bg-white p-1 text-sm">
        @foreach($ranges as $key => $label)
            <a href="{{ route('admin.analytics.index', ['range' => $key]) }}" class="px-3 py-1.5 rounded-md font-semibold {{ $range === (string) $key ? 'bg-navy-900 text-white' : 'text-gray-600 hover:bg-gray-50' }}">{{ $label }}</a>
        @endforeach
    </div>
</div>

@if($tracking['total'] === 0)
    <div class="mb-6 rounded-lg border border-amber-200 bg-amber-50 text-amber-900 p-4 text-sm">
        Le suivi vient d'être activé : les premières visites apparaîtront ici dans quelques minutes.
    </div>
@elseif($tracking['since'])
    <p class="mb-4 text-xs text-gray-400">Suivi actif depuis le {{ \Illuminate\Support\Carbon::parse($tracking['since'])->format('d/m/Y') }}.</p>
@endif

{{-- Chiffres clés --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    @foreach([
        ['Visiteurs uniques', $kpis['visitors'], 'text-navy-900'],
        ['Visites (sessions)', $kpis['sessions'], 'text-navy-900'],
        ['Pages vues', $kpis['page_views'], 'text-navy-900'],
        ['Produits consultés', $kpis['product_views'], 'text-navy-900'],
        ['Ajouts au panier', $kpis['add_to_cart'], 'text-amber-700'],
        ['Passages en caisse', $kpis['checkouts'], 'text-amber-700'],
        ['Commandes', $kpis['orders'], 'text-green-700'],
        ['Chiffre d\'affaires', $fmt($kpis['revenue']) . ' FCFA', 'text-green-700'],
    ] as [$label, $value, $color])
        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-4">
            <p class="text-xs font-bold text-gray-400 uppercase mb-1">{{ $label }}</p>
            <p class="text-2xl font-black {{ $color }}">{{ is_numeric($value) ? $fmt($value) : $value }}</p>
        </div>
    @endforeach
</div>

<div class="grid grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
    @foreach([
        ['Taux de conversion', $kpis['conversion'] . ' %'],
        ['Clics WhatsApp', $fmt($kpis['whatsapp'])],
        ['Clics téléphone', $fmt($kpis['phone'])],
        ['Messages chatbot / chat', $fmt($kpis['chat']) . ' (' . $fmt($kpis['chat_people']) . ' pers.)'],
        ['Demandes clients', $fmt($kpis['requests'])],
    ] as [$label, $value])
        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-4">
            <p class="text-xs font-bold text-gray-400 uppercase mb-1">{{ $label }}</p>
            <p class="text-lg font-black text-navy-900">{{ $value }}</p>
        </div>
    @endforeach
</div>

{{-- Courbe --}}
<div class="bg-white rounded-lg shadow-sm border border-gray-100 p-5 mb-6">
    <h2 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-3">Évolution</h2>
    <div class="h-64"><canvas id="trafficChart"></canvas></div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    {{-- Entonnoir --}}
    <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-5">
        <h2 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-4">Parcours d'achat</h2>
        <div class="space-y-3">
            @foreach($funnel as $i => [$label, $n])
                <div>
                    <div class="flex justify-between text-sm"><span class="font-medium text-gray-700">{{ $label }}</span>
                        <span class="font-bold text-gray-900">{{ $fmt($n) }}@if($i > 0 && $funnel[$i-1][1] > 0) <span class="text-xs font-normal text-gray-400">({{ round($n / $funnel[$i-1][1] * 100) }} %)</span>@endif</span></div>
                    <div class="h-2.5 bg-gray-100 rounded-full mt-1"><div class="h-2.5 rounded-full bg-navy-700" style="width: {{ min(100, round($n / $funnelMax * 100)) }}%"></div></div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Sources --}}
    <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-5">
        <h2 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-4">Sources de trafic</h2>
        <div class="space-y-3">
            @forelse($sources as $s)
                <div>
                    <div class="flex justify-between text-sm"><span class="font-medium text-gray-700">{{ $s['label'] }}</span>
                        <span class="font-bold text-gray-900">{{ $fmt($s['sessions']) }} <span class="text-xs font-normal text-gray-400">({{ round($s['sessions'] / $sourceTotal * 100) }} %)</span></span></div>
                    <div class="h-2.5 bg-gray-100 rounded-full mt-1"><div class="h-2.5 rounded-full bg-gold-500" style="width: {{ round($s['sessions'] / $sourceTotal * 100) }}%"></div></div>
                </div>
            @empty
                <p class="text-sm text-gray-400">Pas encore de données.</p>
            @endforelse
        </div>
        @if($externalSites->count())
            <p class="mt-4 text-xs text-gray-500">Autres sites : {{ $externalSites->map(fn($r) => $r->referrer_host . ' (' . $r->sessions . ')')->implode(', ') }}</p>
        @endif
        @if($campaigns->count())
            <p class="mt-1 text-xs text-gray-500">Campagnes : {{ $campaigns->map(fn($r) => $r->campaign . ' (' . $r->sessions . ')')->implode(', ') }}</p>
        @endif
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="lg:col-span-2 bg-white rounded-lg shadow-sm border border-gray-100 overflow-x-auto">
        <h2 class="text-xs font-bold text-gray-400 uppercase tracking-wider px-5 pt-5">Produits les plus consultés</h2>
        <table class="w-full text-left text-sm mt-3">
            <thead class="bg-gray-50 text-xs uppercase text-gray-400"><tr><th class="px-5 py-2">Produit</th><th class="px-3 py-2">Vues</th><th class="px-3 py-2">Visiteurs</th><th class="px-3 py-2">Ajouts panier</th></tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($topProducts as $p)
                    <tr><td class="px-5 py-2 font-medium">{{ $p['name'] }}</td><td class="px-3 py-2">{{ $p['views'] }}</td><td class="px-3 py-2">{{ $p['visitors'] }}</td><td class="px-3 py-2">{{ $p['carts'] }}</td></tr>
                @empty
                    <tr><td colspan="4" class="px-5 py-6 text-center text-gray-400">Pas encore de données.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="space-y-6">
        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-5">
            <h2 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-3">Appareils</h2>
            @foreach(['mobile' => 'Mobile', 'desktop' => 'Ordinateur', 'tablet' => 'Tablette'] as $k => $label)
                <div class="flex justify-between text-sm py-1"><span>{{ $label }}</span><span class="font-bold">{{ round(($devices[$k] ?? 0) / $sessionsTotal * 100) }} %</span></div>
            @endforeach
        </div>
        <div class="bg-white rounded-lg shadow-sm border border-gray-100 p-5">
            <h2 class="text-xs font-bold text-gray-400 uppercase tracking-wider mb-3">Pages les plus vues</h2>
            @forelse($topPages as $p)
                <div class="flex justify-between text-sm py-1 gap-3"><span class="truncate text-gray-700">{{ $p->path }}</span><span class="font-bold">{{ $p->n }}</span></div>
            @empty
                <p class="text-sm text-gray-400">Pas encore de données.</p>
            @endforelse
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1"></script>
<script>
new Chart(document.getElementById('trafficChart'), {
    type: 'line',
    data: {
        labels: @json($labels),
        datasets: [
            { label: 'Visiteurs', data: @json($visitorsSeries), borderColor: '#1e3a5f', backgroundColor: 'rgba(30,58,95,.08)', fill: true, tension: .3 },
            { label: 'Pages vues', data: @json($viewsSeries), borderColor: '#d4a017', tension: .3 },
            { label: 'Commandes', data: @json($ordersSeries), borderColor: '#16a34a', tension: .3 }
        ]
    },
    options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
});
</script>
@endsection
