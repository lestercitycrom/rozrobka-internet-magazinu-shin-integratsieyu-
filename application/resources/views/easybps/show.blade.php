@php
    $from = \App\Modules\Content\EasyBps::FROM;
    $lines = fn($key) => preg_split('/\R/u', $t[$key], -1, PREG_SPLIT_NO_EMPTY);
    $ui = __('easybps');
    $config = compact('groups','cars','coatings','from','t','ui') + Illuminate\Support\Arr::only($catalog,['prices','pickup']);
@endphp
<x-layouts.storefront :title="'EasyBPS · '.$t['headline']" :description="$t['intro']" active-section="easybps">
    @vite('resources/js/easybps.js')
    <div class="bps" data-bps="{{ json_encode($config) }}">
        <header class="bp-hero bp-wrap">
            <div class="bp-car {{ $images['hero'] ? 'custom' : '' }}"><img src="{{ $images['hero'] ?: asset('brand/bps-hero.png') }}" alt="" fetchpriority="high"></div>
            <div class="bp-copy">
                <p class="bp-kicker">{{ $t['project'] }}</p>
                <div class="bp-logo {{ $images['logo'] ? 'custom' : '' }}"><img src="{{ $images['logo'] ?: asset('brand/bps-hero.png') }}" alt="EasyBPS"></div>
                <p class="bp-tag">{{ $t['tagline'] }}</p>
                <h1>{{ $t['headline'] }} <span>{{ $t['accent'] }}</span></h1>
                <p>{{ $t['intro'] }}</p>
                <button class="bp-gold" data-book>{{ $ui['book'] }} →</button>
                <div class="bp-highlights">@foreach($lines('highlights') as $line)<span>@include('easybps.icon',['icon'=>['car','gem','clock'][$loop->index%3]]) {{ $line }}</span>@endforeach</div>
            </div>
        </header>
        <section class="bp-wrap">
            <h2 class="bp-rule">{{ $t['services'] }}</h2>
            <div class="bp-grid bp-directions">
                @foreach($groups as $service=>$packages)
                    <button id="{{ $service }}" data-open="{{ $service }}" aria-expanded="false" aria-controls="bp-{{ $service }}">
                        @include('easybps.image',['key'=>$service,'position'=>['interior'=>2,'polishing'=>0,'repair'=>1][$service]])
                        <span class="bp-direction">@include('easybps.icon',['icon'=>$service])<strong>{{ $t[$service] }}</strong>{{ $t[$service.'_intro'] }}</span>
                        <span class="bp-chevron" aria-hidden="true">⌄</span>
                    </button>
                @endforeach
            </div>
            @foreach($groups as $service=>$packages)
                <section hidden id="bp-{{ $service }}" data-panel="{{ $service }}" tabindex="-1">
                    <h2>{{ $t[$service] }}</h2>
                    @if($service!=='repair')
                        <div class="bp-tools">
                            <strong>{{ $ui['category'] }}</strong>
                            <div class="bp-tabs">
                                @foreach($cars as $car)<button data-car="{{ $car }}" aria-pressed="{{ $loop->first?'true':'false' }}">{{ $t[$car] }}</button>@endforeach
                            </div>
                            @if($service==='interior')<button class="bp-outline" data-compare>{{ $ui['compare'] }}</button>@endif
                        </div>
                    @endif
                    <div class="bp-grid">
                        @foreach($packages as $key)
                            <article>
                                @include('easybps.image',['position'=>$loop->index])
                                <div class="bp-body">
                                    <h3>{{ $t[$key] }}</h3>
                                    <strong data-price="{{ $key }}"></strong><small>{{ $ui['vat'] }}</small>
                                    <p>{{ $t[$key.'_intro'] }}</p>
                                    <ul>
                                        @if($service==='interior' && !$loop->first)<li>{{ $ui['all'] }} {{ $t[$packages[$loop->index-1]] }}</li>@endif
                                        @foreach($lines($key.'_items') as $item)<li>{{ $item }}</li>@endforeach
                                        @if($service==='polishing')<li>{{ $t['wash'] }}</li>@endif
                                    </ul>
                                    @if($catalog['pickup'][$key])<strong class="bp-bronze">{{ $t['pickup'] }}</strong>@endif
                                    <button class="bp-outline" data-book="{{ $key }}">{{ $ui['book'] }} →</button>
                                </div>
                            </article>
                        @endforeach
                    </div>
                    <aside>
                        @if($service==='polishing')
                            <strong>{{ $ui['coating'] }}</strong>
                            @foreach($coatings as $key)<p>{{ $t[$key] }} · <b data-price="{{ $key }}"></b><br>{{ $t[$key.'_intro'] }} <b class="bp-bronze">{{ $t[$key.'_warranty'] }}</b></p>@endforeach
                        @else
                            {{ $t[$service==='repair'?'estimate':'materials'] }}
                        @endif
                    </aside>
                </section>
            @endforeach
        </section>
        <section class="bp-how"><div class="bp-wrap bp-strip">
            <h2>{{ $t['how'] }}</h2>
            @foreach($lines('steps') as $line)
                <div><b>0{{ $loop->iteration }}</b><strong>{{ Str::before($line,' — ') }}</strong>{{ str_contains($line,' — ') ? Str::after($line,' — ') : '' }}</div>
            @endforeach
        </div></section>
        <section class="bp-wrap">
            <h2 class="bp-rule">{{ $t['why'] }}</h2>
            <div class="bp-strip">@foreach($lines('benefits') as $line)<span>@include('easybps.icon',['icon'=>['shield','gem','clock','pin'][$loop->index%4]]) {{ $line }}</span>@endforeach</div>
        </section>
        <div class="bp-footer {{ $images['footer'] ? 'custom' : '' }}">
            <img loading="lazy" alt="" src="{{ $images['footer'] ?: asset('brand/bps-hero.png') }}">
            <button class="bp-gold" data-book>{{ $t['final'] }} →</button>
            <p class="bp-kicker">{{ $t['company'] }}</p>
        </div>
        <dialog data-table aria-labelledby="bp-compare">
            <button class="bp-close" data-close aria-label="{{ $ui['close'] }}">×</button>
            <h2 id="bp-compare">{{ $ui['compare'] }}</h2>
            <table>
                <thead><tr><th>{{ $ui['included'] }}</th>@foreach($groups['interior'] as $key)<th>{{ $t[$key] }} @if($key==='premium')<small>{{ $ui['recommended'] }}</small>@endif</th>@endforeach</tr></thead>
                <tbody>
                    @foreach($groups['interior'] as $level=>$key)
                        <tr><th colspan="4">{{ $t[$key.'_group'] }}</th></tr>
                        @foreach($lines($key.'_items') as $item)
                            <tr><th scope="row">{{ $item }}</th>@foreach($groups['interior'] as $i=>$pkg)<td>{{ $i >= $level?'✓':'—' }}</td>@endforeach</tr>
                        @endforeach
                    @endforeach
                    <tr><th scope="row">{{ $t['pickup'] }}</th>@foreach($groups['interior'] as $pkg)<td>{{ $catalog['pickup'][$pkg]?'✓':'—' }}</td>@endforeach</tr>
                </tbody>
            </table>
            <p>{{ $t['materials'] }}</p>
        </dialog>
        @include('easybps.booking')
    </div>
</x-layouts.storefront>
