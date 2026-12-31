@props([
    'title',
    'statusLabel' => null,
    'statusColor' => 'badge-draft',
    'backUrl' => null,
    'backLabel' => 'Kembali',
    'meta' => [],
])

@php
    $actionsHtml = isset($actions) ? trim((string) $actions) : '';
    $primaryHtml = isset($primary) ? trim((string) $primary) : '';
    $hasToolbar = $actionsHtml !== '' || $primaryHtml !== '';
@endphp

<div {{ $attributes->merge(['class' => 'card overflow-hidden']) }}>
    {{-- Top Section: Status + Back Navigation, Full-Width Title, Clean Metadata --}}
    <div class="px-5 py-5 sm:px-6 bg-white">
        @if($statusLabel || $backUrl)
            <div class="flex flex-wrap items-center justify-between gap-2.5 mb-3">
                <div class="flex flex-wrap items-center gap-2">
                    @if($statusLabel)
                        <span class="badge {{ $statusColor }}">{{ $statusLabel }}</span>
                    @endif
                </div>

                @if($backUrl)
                    <a href="{{ $backUrl }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-charcoal-muted hover:text-charcoal bg-surface-50 hover:bg-surface-100 border border-surface-200 px-3 py-1.5 rounded-lg transition-colors">
                        <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                        <span>{{ $backLabel }}</span>
                    </a>
                @endif
            </div>
        @endif

        <h2 class="text-xl sm:text-[1.35rem] font-bold text-charcoal tracking-tight leading-snug break-words">
            {{ $title }}
        </h2>

        @if(!empty($meta))
            <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-1.5 text-xs sm:text-sm text-charcoal-muted">
                @foreach($meta as $item)
                    <span class="inline-flex items-center gap-1.5">
                        @if(!empty($item['label']))
                            <span>{{ $item['label'] }}:</span>
                        @endif
                        <strong class="font-semibold text-charcoal {{ $item['class'] ?? '' }}">{{ $item['value'] }}</strong>
                    </span>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Bottom Integrated Action Toolbar --}}
    @if($hasToolbar)
        <div class="px-5 py-3.5 sm:px-6 bg-surface-50/80 border-t border-surface-200/80 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            @if($actionsHtml !== '')
                <div class="flex flex-wrap items-center gap-2">
                    {!! $actionsHtml !!}
                </div>
            @else
                <div class="hidden sm:block"></div>
            @endif

            @if($primaryHtml !== '')
                <div class="flex flex-wrap items-center gap-2.5 sm:ml-auto">
                    {!! $primaryHtml !!}
                </div>
            @endif
        </div>
    @endif
</div>
