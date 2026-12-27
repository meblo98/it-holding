@php
    $active = (int) request('category_id');
    $isActive = $active === $node->id;
    $hasActiveChild = function ($n) use (&$hasActiveChild, $active) {
        foreach ($n->tree as $c) {
            if ($c->id === $active || $hasActiveChild($c)) { return true; }
        }
        return false;
    };
    $open = $isActive || $hasActiveChild($node);
    $pad = 16 + ($level * 14);
@endphp
<li x-data="{ open: {{ $open ? 'true' : 'false' }} }">
    <div class="flex items-stretch {{ $isActive ? 'bg-gold-100' : '' }}">
        <a href="{{ route('shop.index', $keep + ['category_id' => $node->id]) }}"
           style="padding-left: {{ $pad }}px"
           class="flex-1 pr-3 py-2.5 text-[15px] flex items-center justify-between gap-2 {{ $isActive ? 'font-semibold text-navy-900 border-l-4 border-gold-500' : ($node->shop_count ? 'text-navy-800 hover:bg-navy-50' : 'text-navy-400 hover:bg-navy-50') }}">
            <span>{{ $node->name }}</span>
            <span class="text-xs {{ $isActive ? 'text-navy-700' : 'text-navy-400' }}">{{ $node->shop_count }}</span>
        </a>
        @if ($node->tree->count())
            <button type="button" @click="open = !open" class="px-3 text-navy-600 hover:bg-navy-50" aria-label="Afficher les sous-catégories de {{ $node->name }}">
                <svg class="w-4 h-4 transition-transform duration-200" :class="{'rotate-180': open}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
            </button>
        @endif
    </div>
    @if ($node->tree->count())
        <ul x-show="open" x-cloak class="bg-navy-50/60">
            @foreach ($node->tree as $child)
                @include('pages.shop._category-node', ['node' => $child, 'level' => $level + 1, 'keep' => $keep])
            @endforeach
        </ul>
    @endif
</li>
