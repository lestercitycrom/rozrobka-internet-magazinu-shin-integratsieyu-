<dialog data-booking aria-labelledby="bp-title">
    <button class="bp-close" data-close aria-label="{{ $ui['close'] }}">×</button>
    <h2 id="bp-title">{{ $ui['booking'] }}</h2>
    <p data-success role="status" tabindex="-1" hidden></p>
    <form method="post" action="{{ url()->current() }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="version" value="{{ $version }}">
        <input type="hidden" name="token" value="{{ Str::uuid() }}">
        <div class="bp-fields">
            <label>{{ $ui['service'] }} *
                <select required name="service">
                    <option value="">{{ $ui['choose'] }}</option>
                    @foreach($groups as $key=>$packages)<option value="{{ $key }}">{{ $t[$key] }}</option>@endforeach
                </select>
            </label>
            <label>{{ $ui['category'] }} *
                <select required name="category">@foreach($cars as $car)<option value="{{ $car }}">{{ $t[$car] }}</option>@endforeach</select>
            </label>
            <label>{{ $ui['package'] }} *<select required name="package"></select></label>
        </div>
        <div data-contact hidden>
            <div class="bp-summary"><div data-thumb></div><div><strong data-base></strong><p class="bp-bronze" data-pickup>{{ $t['pickup'] }}</p><p data-estimate>{{ $t['estimate'] }}</p></div></div>
            <fieldset>
                <legend>{{ $ui['coating'] }}</legend>
                <label><input type="radio" name="coating" value="" checked> {{ $ui['none'] }}</label>
                @foreach($coatings as $key)
                    <label><input type="radio" name="coating" value="{{ $key }}"> <b>{{ $t[$key] }} · <span data-extra="{{ $key }}"></span></b>
                        <span>{{ $t[$key.'_intro'] }}</span><strong class="bp-bronze">{{ $t[$key.'_warranty'] }}</strong>
                    </label>
                @endforeach
            </fieldset>
            <p class="bp-total" aria-live="polite">{{ $ui['total'] }} · <strong data-total></strong> <small>{{ $ui['vat'] }}</small></p>
            <h3>{{ $ui['details'] }}</h3>
            <div class="bp-fields">
                <label>{{ $ui['name'] }} *<input required name="name" autocomplete="name" maxlength="120"></label>
                <label>{{ $ui['phone'] }} *<input required type="tel" name="phone" autocomplete="tel" maxlength="32" placeholder="+47 123 45 678"></label>
                <label>{{ $ui['email'] }}<input type="email" name="email" autocomplete="email" maxlength="255"></label>
                <label>{{ $ui['registration'] }} *<input required name="registration" maxlength="32" placeholder="AB 12345"></label>
                <label>{{ $ui['date'] }} *<input required type="date" name="date" min="{{ $today }}"></label>
                <label>{{ $ui['address'] }} *<input required name="address" autocomplete="street-address" maxlength="255"></label>
            </div>
            <label>{{ $ui['photos'] }}<input type="file" multiple name="photos[]" accept="image/jpeg,image/png,image/webp"></label>
            <label>{{ $ui['note'] }}<textarea name="note" rows="2" maxlength="2000"></textarea></label>
            <label><input type="checkbox" name="consent" value="1" required> {{ $ui['consent'] }}</label>
            <a href="{{ url((app()->getLocale()==='ru'?'/ru':'').'/personvern') }}">{{ $ui['privacy'] }}</a>
            <p>{{ $ui['pending'] }}</p>
            <p data-error role="alert" tabindex="-1"></p>
            <button class="bp-gold" type="submit">{{ $ui['send'] }} →</button>
        </div>
    </form>
</dialog>
