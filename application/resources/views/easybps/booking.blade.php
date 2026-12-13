<dialog data-booking aria-labelledby="bp-title">
    <button class="bp-close" type="button" data-close aria-label="{{ $ui['close'] }}">×</button>
    <h2 id="bp-title">{{ $ui['booking'] }}</h2>
    <p data-success role="status" tabindex="-1" hidden></p>
    <form method="post" action="{{ url()->current() }}" enctype="multipart/form-data" class="et-form-stack">
        @csrf
        <input type="hidden" name="version" value="{{ $version }}">
        <input type="hidden" name="token" value="{{ Str::uuid() }}">
        <div class="et-form-grid bp-fields">
            <x-storefront.request-field :label="$ui['service']" required>
                <select class="et-select" required name="service">
                    <option value="">{{ $ui['choose'] }}</option>
                    @foreach($groups as $key=>$packages)<option value="{{ $key }}">{{ $t[$key] }}</option>@endforeach
                </select>
            </x-storefront.request-field>
            <x-storefront.request-field :label="$ui['category']" required>
                <select class="et-select" required name="category">@foreach($cars as $car)<option value="{{ $car }}">{{ $t[$car] }}</option>@endforeach</select>
            </x-storefront.request-field>
            <x-storefront.request-field :label="$ui['package']" required>
                <select class="et-select" required name="package"></select>
            </x-storefront.request-field>
        </div>
        <div class="et-form-stack" data-contact hidden>
            <div class="bp-summary"><div data-thumb></div><div><strong data-base></strong><p class="bp-bronze" data-pickup>{{ $t['pickup'] }}</p><p data-estimate>{{ $t['estimate'] }}</p></div></div>
            <fieldset class="et-fieldset bp-coating">
                <legend class="et-label">{{ $ui['coating'] }}</legend>
                <div class="et-radio-grid">
                    <label class="et-radio-card"><input type="radio" name="coating" value="" checked> <span>{{ $ui['none'] }}</span></label>
                    @foreach($coatings as $key)
                        <label class="et-radio-card"><input type="radio" name="coating" value="{{ $key }}">
                            <span><strong>{{ $t[$key] }} · <span data-extra="{{ $key }}"></span></strong>
                            <span>{{ $t[$key.'_intro'] }}</span><strong class="bp-bronze">{{ $t[$key.'_warranty'] }}</strong></span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
            <p class="bp-total" aria-live="polite" aria-atomic="true">{{ $ui['total'] }} · <strong data-total></strong> <small>{{ $ui['vat'] }}</small></p>
            <h3>{{ $ui['details'] }}</h3>
            <div class="et-form-grid bp-fields">
                <x-storefront.request-field :label="$ui['name']" required><input class="et-input" required name="name" autocomplete="name" maxlength="120"></x-storefront.request-field>
                <x-storefront.request-field :label="$ui['phone']" required><input class="et-input" required type="tel" name="phone" autocomplete="tel" maxlength="32" placeholder="+47 123 45 678"></x-storefront.request-field>
                <x-storefront.request-field :label="$ui['email']"><input class="et-input" type="email" name="email" autocomplete="email" maxlength="255"></x-storefront.request-field>
                <x-storefront.request-field :label="$ui['registration']" required><input class="et-input" required name="registration" maxlength="32" placeholder="AB 12345"></x-storefront.request-field>
                <div class="et-field et-request-field">
                    <label class="et-label" for="bps-date">{{ $ui['date'] }} <span class="et-required" aria-hidden="true">*</span></label>
                    <input class="et-input" id="bps-date" required type="date" name="date" min="{{ $today }}">
                    @include('storefront.requests.seasonal-calendar')
                </div>
                <x-storefront.request-field :label="$ui['address']" required><input class="et-input" required name="address" autocomplete="street-address" maxlength="255"></x-storefront.request-field>
            </div>
            <x-storefront.request-field :label="$ui['photos']"><input class="et-input" type="file" multiple name="photos[]" accept="image/jpeg,image/png,image/webp"></x-storefront.request-field>
            <x-storefront.request-field :label="$ui['note']"><textarea class="et-textarea" name="note" rows="2" maxlength="2000"></textarea></x-storefront.request-field>
            <label class="et-check"><input type="checkbox" name="consent" value="1" required> <span>{{ $ui['consent'] }}</span></label>
            <a href="{{ url((app()->getLocale()==='ru'?'/ru':'').'/personvern') }}">{{ $ui['privacy'] }}</a>
            <p>{{ $ui['pending'] }}</p>
            <p id="bp-error" data-error role="alert" tabindex="-1"></p>
            <button class="et-btn bp-gold" type="submit">{{ $ui['send'] }} <span aria-hidden="true">→</span></button>
        </div>
    </form>
</dialog>
