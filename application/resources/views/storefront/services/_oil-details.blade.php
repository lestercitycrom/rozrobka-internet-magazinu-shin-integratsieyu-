@use(Illuminate\Support\Str)

@php($markdownOptions = ['html_input' => 'strip', 'allow_unsafe_links' => false])
<div class="et-oil-details" data-testid="oil-service-details">
    <h2 class="et-h2 et-oil-details__title">{{ __('oil_service.heading') }}: <span>{{ __('oil_service.heading_accent') }}</span></h2>
    @if ($details['intro'] !== '')
        <div class="et-richtext et-oil-details__intro">{!! Str::markdown($details['intro'], $markdownOptions) !!}</div>
    @elseif ($details['blocks'] === [] && $service->excerpt)
        <p class="et-lead et-oil-details__intro">{{ $service->excerpt }}</p>
    @endif

    @foreach ($details['blocks'] as $block)
        <div @class(['et-oil-pair', 'et-oil-pair--reverse' => $loop->even]) data-oil-pair>
            <details class="et-oil-pair__copy">
                <summary class="et-oil-pair__summary">
                    <span>{{ html_entity_decode(strip_tags(Str::inlineMarkdown($block['question'], $markdownOptions)), ENT_QUOTES | ENT_HTML5, 'UTF-8') }}</span>
                    <span class="et-oil-pair__chevron" aria-hidden="true"></span>
                </summary>
                <div class="et-richtext et-oil-pair__answer">{!! Str::markdown($block['answer'], $markdownOptions) !!}</div>
            </details>
            <div class="et-oil-pair__photo">
                <img src="{{ $block['image']['url'] }}" alt="{{ $block['image']['alt'] }}" loading="lazy" decoding="async">
            </div>
        </div>
    @endforeach
</div>
