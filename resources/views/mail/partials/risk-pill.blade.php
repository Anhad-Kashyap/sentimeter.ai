{{-- Email clients need inline colours, so the risk colour is resolved here. --}}
@php
    $risk = $analysis->risk_level;
    [$bg, $fg, $border] = match ($risk) {
        \App\Enums\RiskLevel::Critical => ['#ffe4e6', '#9f1239', '#fecdd3'],
        \App\Enums\RiskLevel::High => ['#ffedd5', '#9a3412', '#fed7aa'],
        \App\Enums\RiskLevel::Moderate => ['#fef3c7', '#92400e', '#fde68a'],
        default => ['#dcfce7', '#166534', '#bbf7d0'],
    };
@endphp
<span style="display:inline-block;padding:5px 12px;border-radius:999px;font-size:12px;font-weight:600;background-color:{{ $bg }};color:{{ $fg }};border:1px solid {{ $border }};">
    {{ $risk->label() }} risk &middot; {{ $analysis->bully_score }}/100
    @if ($analysis->bully_detected)
        &middot; bullying detected
    @endif
</span>