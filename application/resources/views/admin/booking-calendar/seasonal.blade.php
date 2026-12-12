@php
    $rules = \App\Modules\ServiceBooking\SeasonalRules::current();
    $campaign = \App\Modules\ServiceBooking\SeasonalRules::campaign();
@endphp
<form class="space-y-4 border p-4" method="post" action="{{ route('admin.booking-calendar.seasonal') }}">
    @csrf @method('PUT')
    <h2 class="text-2xl font-black">{{ __('seasonal.settings') }}</h2>
    <p>{{ __('seasonal.policy') }}</p>
    @if($campaign)
        <a class="underline" href="{{ route('admin.homepage-promotions.edit',$campaign) }}">{{ __('seasonal.deadline') }} · {{ $rules['early_until'] ?: '—' }}</a>
    @else
        <p>{{ __('seasonal.inactive') }}</p>
    @endif
    <div class="grid gap-4 sm:grid-cols-3">
        @foreach(['evening','pair','group','early','early_hotel'] as $key)
            <label>{{ __('seasonal.'.$key) }} ({{ $key === 'evening' ? '%' : 'kr' }})
                <input class="block border p-2 w-full" type="number" name="{{ $key }}" min="0" max="{{ $key==='evening'?100:10000 }}" required value="{{ old($key,$rules[$key]) }}">
                @error($key)<span role="alert">{{ $message }}</span>@enderror
            </label>
        @endforeach
    </div>
    <label><input type="checkbox" name="early_workshop" value="1" @checked($rules['early_workshop'])> {{ __('seasonal.early_workshop') }}</label>
    <button class="bg-easytire-brand px-4 py-2 text-white">{{ __('seasonal.save') }}</button>
</form>
