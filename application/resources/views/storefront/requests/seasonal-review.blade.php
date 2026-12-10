@php($rules = \App\Modules\ServiceBooking\SeasonalRules::current())
<div class="et-seasonal-review" data-review data-rules='@json($rules)' data-labels='@json(__("seasonal"))'>
    <p data-itinerary></p>
    <div class="et-seasonal-edit">
    <button type="button" class="et-action-link" data-edit="0">{{ __('seasonal.edit_place') }}</button>
    <button type="button" class="et-action-link" data-edit="1">{{ __('seasonal.edit_car') }}</button>
    <button type="button" class="et-action-link" data-edit="2">{{ __('seasonal.edit_time') }}</button>
    </div>
    @foreach(range(0,4) as $i)
        <fieldset class="et-form-section et-seasonal-vehicle" data-extras>
            <legend class="et-label">{{ __('service_requests.form.car_number',['number'=>$i+1]) }} · <span data-description></span></legend>
            <p data-lines></p>
            <button class="et-btn et-btn--outline" type="button" data-add-hotel><x-icon name="wheel" :size="36" /> {{ __('seasonal.add') }} · {{ __('seasonal.storage') }} <span></span></button>
            @foreach(['wipers','hubs'] as $key)
                @if(isset($seasonalPrices['seasonal-'.$key]))
                    <label class="et-check">
                        <input type="checkbox" data-extra name="vehicles[{{ $i }}][addons][]" value="{{ $key }}" @checked(in_array($key,(array)old("vehicles.$i.addons",[]),true))>
                        <x-icon :name="'seasonal-'.$key" :size="36" /> {{ __('seasonal.add') }} · {{ __('seasonal.'.$key) }} · {{ number_format($seasonalPrices['seasonal-'.$key]/100,2,',',' ') }} kr
                    </label>
                    @if($key==='hubs')<p class="et-help">{{ __('seasonal.hint') }}</p>@endif
                @endif
            @endforeach
        </fieldset>
    @endforeach
    <strong aria-live="polite" data-total></strong>
    <p class="et-form-error"><small>{{ __('seasonal.terms') }}</small></p>
</div>
