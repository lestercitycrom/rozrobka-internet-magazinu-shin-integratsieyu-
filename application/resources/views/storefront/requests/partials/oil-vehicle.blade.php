<fieldset class="et-oil-vehicle" data-oil-catalog
    data-api="{{ route('storefront.oil-catalog', ['make' => 'MAKE'], false) }}"
    data-old-model="{{ $value('oil_model') }}" data-old-vehicle="{{ $value('oil_vehicle') }}"
    data-prompt="{{ __('other.oil_prompt') }}" data-load-error="{{ __('other.oil_failed') }}"
    data-loading="{{ __('other.oil_loading') }}" data-unknown="{{ __('other.oil_unknown') }}"
    data-volume="{{ __('other.oil_volume') }}" data-motor="{{ __('other.motor') }}"
    data-rate-label="{{ __('other.per_litre') }}">
    <legend>{{ __('other.oil_vehicle') }}</legend>
    <p>{{ __('other.oil_hint') }}</p>
    <input type="hidden" name="oil_make" value="manual" data-oil-fallback>
    <p data-oil-fallback-notice>{{ __('other.oil_fallback') }}</p>
    @if($oilMakes->isNotEmpty())
        <div data-oil-selects hidden>
            <label>{{ __('other.oil_make') }}
                <select name="oil_make" data-oil-make disabled required>
                    <option value="">{{ __('other.oil_prompt') }}</option>
                    <option value="manual" @selected(old('oil_make') === 'manual')>{{ __('other.oil_manual') }}</option>
                    @foreach($oilMakes as $make)
                        <option value="{{ $make->id }}" @selected($value('oil_make') === (string) $make->id)>{{ $make->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>{{ __('other.oil_model') }}<select required disabled name="oil_model"><option value="">{{ __('other.oil_prompt') }}</option></select></label>
            <label>{{ __('other.oil_modification') }}<select required disabled name="oil_vehicle"><option value="">{{ __('other.oil_prompt') }}</option></select></label>
            <input type="hidden" name="oil_version" disabled>
            <p role="status" data-oil-status></p>
        </div>
    @endif
</fieldset>
