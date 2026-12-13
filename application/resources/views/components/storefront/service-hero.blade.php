@props([
    'title', 'kicker', 'lead' => null, 'imageUrl' => null, 'imageAlt' => '',
    'crop' => 'default', 'mediaKind' => 'fallback', 'mediaSource' => 'brand',
    'imageLoading' => 'eager', 'lightPanel' => false,
])

<section {{ $attributes->class(['et-service-hero', 'et-service-hero--paper' => $lightPanel]) }}>
    <div class="et-service-hero__content">
        <div class="et-breadcrumbs">{{ $breadcrumbs }}</div>
        <p @class(['et-eyebrow', 'et-eyebrow--light' => ! $lightPanel])>{{ $kicker }}</p>
        @php($wordLength = max(array_map('mb_strlen', preg_split('/[\s-]+/u', $title))))
        <h1 class="et-h1" @if ($wordLength >= 10) data-long-title="{{ $wordLength >= 14 ? 'long' : 'medium' }}" @endif>{{ $title }}</h1>
        @if (filled($lead))<p @class(['et-lead', 'et-lead--light' => ! $lightPanel])>{{ $lead }}</p>@endif
        @isset($actions)<div class="et-page-actions et-page-actions--hero">{{ $actions }}</div>@endisset
    </div>
    <div class="et-service-hero__media et-service-hero__media--{{ $crop }}" data-media-kind="{{ $mediaKind }}" data-media-source="{{ $mediaSource }}">
        @if ($imageUrl)
            <img data-testid="page-hero" src="{{ $imageUrl }}" alt="{{ $imageAlt }}" loading="{{ $imageLoading }}">
        @else
            <div class="et-service-hero__fallback" data-testid="page-hero-fallback">
                <img src="/brand/easytire-mark.svg" width="120" height="120" alt="">
                <span>{{ $title }}</span>
            </div>
        @endif
    </div>
</section>
