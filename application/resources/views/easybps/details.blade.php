@php($bps = json_decode($request->easybps_details,true))
<section class="easytire-card rounded-2xl p-6">
    <h2 class="text-lg font-black">EasyBPS · {{ $bps['service'] }} · {{ $bps['package'] }} {{ $bps['category'] }}</h2>
    <p>{{ $bps['base'] === null ? __('easybps.quote') : ($bps['from'] ? __('easybps.from').' ' : '').$bps['base'].' kr' }}</p>
    @if($bps['pickup'])<p>{{ __('easybps_content.pickup') }}</p>@endif
    @if($bps['coating'])<p>{{ $bps['coating'] }} · {{ $bps['warranty'] }} · {{ $bps['extra'] === null ? __('easybps.quote') : '+'.$bps['extra'].' kr' }}</p>@endif
    <strong>{{ __('easybps.total') }}: {{ $bps['total'] === null ? __('easybps.quote') : ($bps['from'] ? __('easybps.from').' ' : '').$bps['total'].' kr' }}</strong>
    @foreach($bps['photos'] as $index=>$path)
        <a class="block underline" href="{{ route('admin.easybps.photo',[$request,$index]) }}">{{ __('easybps.photo') }} {{ $index+1 }}</a>
    @endforeach
</section>
