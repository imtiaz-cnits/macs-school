@props([
    'tabs' => [],
    'mode' => 'link',
    'active' => 'all',
    'activeModel' => 'activeSessionTab',
    'onSelect' => null,
    'label' => 'Academic Session',
    'ariaLabel' => 'Filter by academic session',
])

@php
    $normalizedTabs = array_values($tabs ?? []);
@endphp

@if(count($normalizedTabs) > 0)
<div {{ $attributes->merge(['class' => 'flex flex-col sm:flex-row sm:items-center justify-between gap-2.5']) }}>
    @if(!empty($label))
        <span class="text-[10px] font-black uppercase tracking-widest text-gray-500 dark:text-gray-400 whitespace-nowrap">{{ $label }}</span>
    @endif

    <div role="tablist" aria-label="{{ $ariaLabel }}" class="flex flex-wrap lg:inline-flex lg:flex-nowrap items-center justify-start gap-1.5 p-1.5 rounded-2xl bg-gray-100/80 dark:bg-themeDark/70 border border-gray-200/80 dark:border-white/[0.08] lg:overflow-x-auto max-w-full">
        @foreach($normalizedTabs as $tab)
            @php
                $tabKey = (string) ($tab['key'] ?? '');
                $tabLabel = (string) ($tab['label'] ?? '');
                $tabMeta = $tab['meta'] ?? null;
                $tabBadge = $tab['badge'] ?? null;
                $tabHref = $tab['href'] ?? '#';
                $isActive = (string) $active === $tabKey;
                $tabKeyJs = \Illuminate\Support\Js::from($tabKey);
            @endphp

            @if($mode === 'alpine')
                <button
                    type="button"
                    role="tab"
                    data-session-tab="{{ $tabKey }}"
                    :aria-selected="String({{ $activeModel }}) === {{ $tabKeyJs }} ? 'true' : 'false'"
                    @click="{{ $activeModel }} = {{ $tabKeyJs }}{{ $onSelect ? '; ' . str_replace('KEY', $tabKeyJs, $onSelect) : '' }}"
                    :class="String({{ $activeModel }}) === {{ $tabKeyJs }}
                        ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-sm'
                        : 'text-gray-700 dark:text-gray-300 hover:bg-white/80 dark:hover:bg-themeNavy/70'"
                    class="shrink-0 inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-black tracking-wide transition-all whitespace-nowrap cursor-pointer focus:outline-none focus:ring-2 focus:ring-themeBlue/40">
                    <span class="tabular-nums">{{ $tabLabel }}</span>
                    @if(!empty($tabBadge))
                        <span
                            :class="String({{ $activeModel }}) === {{ $tabKeyJs }}
                                ? 'bg-white/20 text-white border-white/30'
                                : 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300 border-themeBlue/20'"
                            class="px-1.5 py-0.5 rounded-md border text-[9px] font-black uppercase tracking-wider leading-none">{{ $tabBadge }}</span>
                    @endif
                    @if(!empty($tabMeta))
                        <span
                            @if(!empty($tab['metaBind'])) x-text="{{ $tab['metaBind'] }}" @endif
                            :class="String({{ $activeModel }}) === {{ $tabKeyJs }}
                                ? 'text-white/90'
                                : 'text-gray-500 dark:text-gray-400'"
                            class="text-[10px] font-bold font-mono tabular-nums">{{ $tabMeta }}</span>
                    @endif
                </button>
            @else
                <a
                    href="{{ $tabHref }}"
                    role="tab"
                    data-session-tab="{{ $tabKey }}"
                    aria-selected="{{ $isActive ? 'true' : 'false' }}"
                    class="shrink-0 inline-flex items-center gap-2 px-3.5 py-2 rounded-xl text-xs font-black tracking-wide transition-all whitespace-nowrap focus:outline-none focus:ring-2 focus:ring-themeBlue/40 {{ $isActive ? 'bg-gradient-to-r from-themeBlue to-themeGreen text-white shadow-sm' : 'text-gray-700 dark:text-gray-300 hover:bg-white/80 dark:hover:bg-themeNavy/70' }}">
                    <span class="tabular-nums">{{ $tabLabel }}</span>
                    @if(!empty($tabBadge))
                        <span class="px-1.5 py-0.5 rounded-md border text-[9px] font-black uppercase tracking-wider leading-none {{ $isActive ? 'bg-white/20 text-white border-white/30' : 'bg-sky-50 dark:bg-themeBlue/15 text-themeBlue dark:text-sky-300 border-themeBlue/20' }}">{{ $tabBadge }}</span>
                    @endif
                    @if(!empty($tabMeta))
                        <span class="text-[10px] font-bold font-mono tabular-nums {{ $isActive ? 'text-white/90' : 'text-gray-500 dark:text-gray-400' }}">{{ $tabMeta }}</span>
                    @endif
                </a>
            @endif
        @endforeach
    </div>
</div>
@endif
