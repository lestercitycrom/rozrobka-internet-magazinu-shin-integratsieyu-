@use(Illuminate\Support\Str)

@php($markdownOptions = ['html_input' => 'strip', 'allow_unsafe_links' => false])
<div class="et-oil-details" data-testid="oil-service-details">
    <header><p class="et-eyebrow">{{ __('oil_service.heading_accent') }}</p>
        <h2 class="et-h2 et-oil-details__title">{{ __('oil_service.heading') }}</h2></header>
    @if ($details['intro'] !== '')
        <div class="et-richtext et-oil-details__intro">{!! Str::markdown($details['intro'], $markdownOptions) !!}</div>
    @elseif ($details['blocks'] === [] && $service->excerpt)
        <p class="et-lead et-oil-details__intro">{{ $service->excerpt }}</p>
    @endif

    @foreach ($details['blocks'] as $block)
        <div @class(['et-oil-pair', 'et-oil-pair--reverse' => $loop->even]) data-oil-pair>
            @php($parts = preg_split('/^###\h+(.+?)\h*$/m', $block['answer'], -1, PREG_SPLIT_DELIM_CAPTURE))
            @if (count($parts) > 1)
                <div class="et-oil-pair__copy">
                    <h3 class="et-oil-pair__group-title">{{ $block['question'] }}</h3>
                    @if(trim($parts[0]) !== '')<div class="et-richtext et-oil-pair__answer">{!! Str::markdown($parts[0], $markdownOptions) !!}</div>@endif
                    @for ($i=1; $i+1<count($parts); $i+=2)
                        <details class="et-oil-faq">
                            <summary class="et-oil-pair__summary"><span>{{ $parts[$i] }}</span><span class="et-oil-pair__chevron" aria-hidden="true"></span></summary>
                            <div class="et-richtext et-oil-pair__answer">{!! Str::markdown($parts[$i+1], $markdownOptions) !!}</div>
                        </details>
                    @endfor
                </div>
            @else
            <details class="et-oil-pair__copy">
                <summary class="et-oil-pair__summary">
                    <span>{{ html_entity_decode(strip_tags(Str::inlineMarkdown($block['question'], $markdownOptions)), ENT_QUOTES | ENT_HTML5, 'UTF-8') }}</span>
                    <span class="et-oil-pair__chevron" aria-hidden="true"></span>
                </summary>
                <div class="et-richtext et-oil-pair__answer">{!! Str::markdown($block['answer'], $markdownOptions) !!}</div>
            </details>
            @endif
            <div class="et-oil-pair__photo">
                <img src="{{ $block['image']['url'] }}" alt="{{ $block['image']['alt'] }}" loading="lazy" decoding="async">
            </div>
        </div>
    @endforeach
</div>
