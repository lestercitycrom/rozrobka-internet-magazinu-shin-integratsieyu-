<label data-count-label class="et-label">{{ __('seasonal.count') }}
    <select class="et-select easytire-input" name="car_count" data-car-count>
        @foreach(range(1,5) as $n)<option @selected($seasonalVehicleCount===$n)>{{ $n }}</option>@endforeach
    </select>
</label>
@foreach(range(0,4) as $i)
    @php
        $v = $seasonalVehicles[$i] ?? [];
        $type = $v['vehicle_type'] ?? 'passenger';
        $plan = $v['storage_plan'] ?? '';
        $plan = $plan === 'renew' ? 'new' : $plan;
        if (!old('vehicles') && $i===0) $plan = $serviceSlug==='dekkhotell' ? 'new' : '';
    @endphp
    <fieldset class="et-form-section et-seasonal-vehicle" data-seasonal-vehicle data-request-vehicle @if($i >= $seasonalVehicleCount) hidden disabled @endif>
        <legend class="et-label">{{ __('service_requests.form.car_number',['number'=>$i+1]) }}</legend>
        <div class="et-form-grid">
            <label class="et-label">{{ __('service_requests.form.registration_number') }} *
                <input class="et-input easytire-input" name="vehicles[{{ $i }}][registration_number]" data-plate required maxlength="32" value="{{ $v['registration_number'] ?? '' }}" autocapitalize="characters">
            </label>
            <label class="et-label">{{ __('seasonal.hotel') }} *
                <select required class="et-select easytire-input" name="vehicles[{{ $i }}][storage_plan]" data-plan>
                    <option value="">—</option>
                    @foreach(['new','none','last'] as $key)<option value="{{ $key }}" @selected($plan===$key)>{{ __('seasonal.'.$key) }}</option>@endforeach
                </select>
            </label>
            <label class="et-check"><input type="checkbox" name="vehicles[{{ $i }}][stored]" value="1" data-stored @checked(($v['storage_plan']??'')==='renew')> {{ __('seasonal.stored') }}</label>
            <label class="et-check"><input type="checkbox" data-large @checked($type!=='passenger')> {{ __('seasonal.large') }}</label>
            <input type="hidden" data-passenger name="vehicles[{{ $i }}][vehicle_type]" value="passenger">
            <label class="et-label">{{ __('seasonal.wheels') }}
                <select required class="et-select easytire-input" name="vehicles[{{ $i }}][vehicle_type]" data-wheels disabled>
                    <option value="">—</option>
                    <option value="large_vehicle" @selected($type==='large_vehicle')>4</option>
                    <option value="six_wheels" @selected($type==='six_wheels')>6</option>
                </select>
            </label>
            <label class="et-label">{{ __('seasonal.known') }} *
                <select required class="et-select easytire-input" name="vehicles[{{ $i }}][known]" data-known>
                    <option value="">—</option>
                    @foreach(['yes','no'] as $key)<option value="{{ $key }}" @selected(($v['known']??'')===$key)>{{ __('seasonal.'.$key) }}</option>@endforeach
                </select>
            </label>
            <label class="et-label">{{ __('service_requests.form.rim_band') }}
                <select required class="et-select easytire-input" name="vehicles[{{ $i }}][rim_band]" data-rim>
                    <option value="">—</option>
                    @foreach(['r15','r16-r18','r19'] as $band)<option value="{{ $band }}" @selected(($v['rim_band']??'')===$band)>{{ __('service_requests.form.rim_'.$band) }}</option>@endforeach
                </select>
            </label>
        </div>
        @foreach($errors->get("vehicles.$i.*") as $messages)
            @foreach($messages as $message)<p class="et-form-error">{{ $message }}</p>@endforeach
        @endforeach
    </fieldset>
@endforeach
<p class="et-help">{{ __('service_requests.form.storage_charge_note') }}</p>
