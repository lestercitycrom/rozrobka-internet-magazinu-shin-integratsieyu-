@php
$type=$form['type'];
$title=$form['name_'.$lang];
$place=old('fulfilment',request('fulfilment'));
if(!in_array($place,$places,true)) $place=$places[0];
$value=fn($key)=>is_string(old($key))?old($key):'';
@endphp
<x-layouts.storefront :title="$title" active-section="services">
<section class="et-container et-other">
<div>
<p class="et-eyebrow">EasyTire · Tromsø</p>
<h1 class="et-h1">{{ $title }}</h1>
<p class="et-lead">{{ $form['intro_'.$lang] }}</p>
<x-storefront.request-field :label="__('other.choose')">
<select class="et-select" data-other-switch>
@foreach($pages as $p)
<option value="{{ route($prefix.'requests.create',$p->slug) }}" @selected($slug===$p->slug)>{{ $p->other_form['name_'.$lang] }}</option>
@endforeach
</select></x-storefront.request-field>
<noscript>@foreach($pages as $p)<p><a href="{{ route($prefix.'requests.create',$p->slug) }}">{{ $p->other_form['name_'.$lang] }}</a></p>@endforeach</noscript>
</div>
<form method="post" action="{{ route($prefix.'other.store',$slug) }}" data-other-form>
@csrf
<input type="hidden" name="version" value="{{ $version }}">
<input type="hidden" name="submission_token" value="{{ $value('submission_token') ?: \Illuminate\Support\Str::uuid() }}">
<input hidden name="website" tabindex="-1" autocomplete="off">
@if($errors->any())<div role="alert" class="et-form-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if($type==='battery')
<x-storefront.request-field :label="__('other.detail_battery')" required><select class="et-select" name="detail" required @error('detail') aria-invalid="true" @enderror><option value="">—</option>@foreach(['change','test','start'] as $key)<option value="{{ $key }}" @selected(old('detail')===$key)>{{ __('other.'.$key) }}</option>@endforeach</select></x-storefront.request-field>
@elseif(in_array($type,['lights','diagnosis']))
<x-storefront.request-field :label="__('other.detail_'.$type)" required><textarea class="et-textarea" required name="detail" maxlength="600" @error('detail') aria-invalid="true" @enderror>{{ $value('detail') }}</textarea></x-storefront.request-field>
@endif
@foreach($form['questions'] as $i=>$q)
<x-storefront.request-field :label="$q[$lang]" required><input class="et-input" name="answers[{{ $i }}]" maxlength="400" required value="{{ $value('answers.'.$i) }}" @error('answers.'.$i) aria-invalid="true" @enderror></x-storefront.request-field>
@endforeach
<x-storefront.request-field :label="__('other.plate')" required><input class="et-input" required name="registration_number" maxlength="32" value="{{ $value('registration_number') }}" @error('registration_number') aria-invalid="true" @enderror></x-storefront.request-field>
@if($type==='oil')
@include('storefront.requests.partials.oil-vehicle')
@endif
<x-storefront.request-field :label="__('booking.fulfilment')"><select class="et-select" name="fulfilment" @error('fulfilment') aria-invalid="true" @enderror>@foreach($places as $p)<option value="{{ $p }}" @selected($place===$p)>{{ __('other.'.$p) }}</option>@endforeach</select></x-storefront.request-field>
@if(in_array('mobile',$places))
@if($type==='oil')
<p class="et-alert et-alert--info" role="status" data-garage-note>{{ __('other.garage_only') }}</p>
<x-storefront.request-field data-mobile :label="__('other.garage')"><select class="et-select" name="garage" @error('garage') aria-invalid="true" @enderror><option value="">—</option>@foreach(['yes','no'] as $key)<option value="{{ $key }}" @selected(old('garage')===$key)>{{ __('other.'.$key) }}</option>@endforeach</select></x-storefront.request-field>
@endif
<x-storefront.request-field data-mobile :label="__('booking.address')"><input class="et-input" name="address" autocomplete="street-address" maxlength="255" value="{{ $value('address') }}" @error('address') aria-invalid="true" @enderror></x-storefront.request-field>
@endif
@if($type==='oil')
<fieldset>@foreach(['air','cabin','fuel'] as $filter)
<label class="et-other-check"><input type="checkbox" name="filters[]" value="{{ $filter }}" @checked(in_array($filter,(array)old('filters',[]),true))>{{ __('other.'.$filter) }}</label>
@endforeach<small>{{ __('other.extras') }}</small></fieldset>
@endif
<div class="et-field et-request-field">
    <label class="et-label" for="other-date">{{ __('booking.date') }} <span class="et-required" aria-hidden="true">*</span></label>
    <input id="other-date" class="et-input" required name="preferred_date" type="date" min="{{ now('Europe/Oslo')->toDateString() }}" value="{{ $value('preferred_date') }}" aria-describedby="other-date-hint" @error('preferred_date') aria-invalid="true" @enderror>
    @include('storefront.requests.seasonal-calendar')
    <small id="other-date-hint">{{ __('other.date_hint') }}</small>
</div>
@foreach(['name'=>'text','phone'=>'tel','email'=>'email'] as $key=>$input)
<x-storefront.request-field :label="__('booking.'.$key).($key==='email'?' ('.__('other.optional').')':'')" :required="$key!=='email'">
<input class="et-input" name="{{ $key }}" type="{{ $input }}" autocomplete="{{ $key==='phone'?'tel':$key }}" @required($key!=='email') value="{{ $value($key) }}" @error($key) aria-invalid="true" @enderror></x-storefront.request-field>
@endforeach
<x-storefront.request-field :label="__('booking.note').' ('.__('other.optional').')'"><textarea class="et-textarea" name="note" maxlength="1200" @error('note') aria-invalid="true" @enderror>{{ $value('note') }}</textarea></x-storefront.request-field>
<div aria-live="polite">
@foreach($quotes as $p=>$quote)
<section class="et-other-price" data-other-place="{{ $p }}">
<strong>{{ __('other.price') }} · {{ __('other.'.$p) }}</strong>
@if($type==='unlock' && $quote['total_minor']!==null)<p>{{ __('other.unlock_trip_included') }}</p>@endif
@foreach($quote['lines_minor'] as $k=>$amount)<p data-quote-line="{{ $k }}" data-minor="{{ $amount }}"><span>{{ __('other.'.$k) }}</span> <b>{{ \App\Modules\ServiceBooking\OtherRates::formatMinor($amount) }} kr</b></p>@endforeach
@if($quote['total_minor']===null)<p data-manual-total>{{ __('other.manual') }}</p>@endif
<p data-quote-total @if($quote['total_minor']===null) hidden @endif><span>{{ __('other.total') }}</span> <b>{{ $quote['total_minor'] === null ? '' : \App\Modules\ServiceBooking\OtherRates::formatMinor($quote['total_minor']).' kr' }}</b></p>
@if($type==='oil')
<small data-oil-estimate-note hidden>{{ __('other.oil_estimate_note') }}</small>
@endif
</section>
@endforeach
</div>
<label class="et-other-check"><input type="checkbox" required name="consent" value="1">{{ __('booking.consent') }}</label>
<button class="et-btn et-btn--primary" type="submit">{{ __('booking.submit') }}</button>
@if($type==='unlock')<small><strong>{{ __('other.unlock') }}</strong></small>@endif
</form>
</section>
</x-layouts.storefront>
