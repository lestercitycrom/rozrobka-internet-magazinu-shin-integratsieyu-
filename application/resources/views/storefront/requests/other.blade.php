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
<label class="et-field">{{ __('other.choose') }}
<select data-other-switch>
@foreach($pages as $p)
<option value="{{ route($prefix.'requests.create',$p->slug) }}" @selected($slug===$p->slug)>{{ $p->other_form['name_'.$lang] }}</option>
@endforeach
</select></label>
<noscript>@foreach($pages as $p)<p><a href="{{ route($prefix.'requests.create',$p->slug) }}">{{ $p->other_form['name_'.$lang] }}</a></p>@endforeach</noscript>
</div>
<form method="post" action="{{ route($prefix.'other.store',$slug) }}" data-other-form>
@csrf
<input type="hidden" name="version" value="{{ $version }}">
<input type="hidden" name="submission_token" value="{{ $value('submission_token') ?: \Illuminate\Support\Str::uuid() }}">
<input hidden name="website" tabindex="-1" autocomplete="off">
@if($errors->any())<div role="alert" class="et-form-error">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
@if($type==='battery')
<label>{{ __('other.detail_battery') }}<select name="detail" required><option value="">—</option>@foreach(['change','test','start'] as $key)<option value="{{ $key }}" @selected(old('detail')===$key)>{{ __('other.'.$key) }}</option>@endforeach</select></label>
@elseif(in_array($type,['lights','diagnosis']))
<label>{{ __('other.detail_'.$type) }}<textarea required name="detail" maxlength="600">{{ $value('detail') }}</textarea></label>
@endif
@foreach($form['questions'] as $i=>$q)
<label>{{ $q[$lang] }}<input name="answers[{{ $i }}]" maxlength="400" required value="{{ $value('answers.'.$i) }}"></label>
@endforeach
<label>{{ __('other.plate') }}<input required name="registration_number" maxlength="32" value="{{ $value('registration_number') }}"></label>
@if($type==='oil')
@include('storefront.requests.partials.oil-vehicle')
@endif
<label>{{ __('booking.fulfilment') }}<select name="fulfilment">@foreach($places as $p)<option value="{{ $p }}" @selected($place===$p)>{{ __('other.'.$p) }}</option>@endforeach</select></label>
@if(in_array('mobile',$places))
@if($type==='oil')
<p class="et-alert et-alert--info" role="status" data-garage-note>{{ __('other.garage_only') }}</p>
<label data-mobile>{{ __('other.garage') }}<select name="garage"><option value="">—</option>@foreach(['yes','no'] as $key)<option value="{{ $key }}" @selected(old('garage')===$key)>{{ __('other.'.$key) }}</option>@endforeach</select></label>
@endif
<label data-mobile>{{ __('booking.address') }}<input name="address" autocomplete="street-address" maxlength="255" value="{{ $value('address') }}"></label>
@endif
@if($type==='oil')
<fieldset>@foreach(['air','cabin','fuel'] as $filter)
<label class="et-other-check"><input type="checkbox" name="filters[]" value="{{ $filter }}" @checked(in_array($filter,(array)old('filters',[]),true))>{{ __('other.'.$filter) }}</label>
@endforeach<small>{{ __('other.extras') }}</small></fieldset>
@endif
<label>{{ __('booking.date') }}<input required name="preferred_date" type="date" min="{{ now('Europe/Oslo')->toDateString() }}" value="{{ $value('preferred_date') }}"><small>{{ __('other.date_hint') }}</small></label>
@foreach(['name'=>'text','phone'=>'tel','email'=>'email'] as $key=>$input)
<label>{{ __('booking.'.$key) }} @if($key==='email')({{ __('other.optional') }})@endif
<input name="{{ $key }}" type="{{ $input }}" autocomplete="{{ $key==='phone'?'tel':$key }}" @required($key!=='email') value="{{ $value($key) }}"></label>
@endforeach
<label>{{ __('booking.note') }} ({{ __('other.optional') }})<textarea name="note" maxlength="1200">{{ $value('note') }}</textarea></label>
<div aria-live="polite">
@foreach($quotes as $p=>$quote)
<section class="et-other-price" data-other-place="{{ $p }}">
<strong>{{ __('other.price') }} · {{ __('other.'.$p) }}</strong>
@if($type==='unlock' && $quote['total_minor']!==null)<p>{{ __('other.unlock_trip_included') }}</p>@endif
@foreach($quote['lines_minor'] as $k=>$amount)<p data-quote-line="{{ $k }}" data-minor="{{ $amount }}"><span>{{ __('other.'.$k) }}</span> <b>{{ \App\Modules\ServiceBooking\OtherRates::formatMinor($amount) }} kr</b></p>@endforeach
@if($quote['total_minor']===null)<p data-manual-total>{{ __('other.manual') }}</p>@endif
<p data-quote-total @if($quote['total_minor']===null) hidden @endif>{{ __('other.total') }} <b>{{ $quote['total_minor'] === null ? '' : \App\Modules\ServiceBooking\OtherRates::formatMinor($quote['total_minor']).' kr' }}</b></p>
</section>
@endforeach
</div>
<label class="et-other-check"><input type="checkbox" required name="consent" value="1">{{ __('booking.consent') }}</label>
<button class="et-btn et-btn--primary" type="submit">{{ __('booking.submit') }}</button>
@if($type==='unlock')<small><strong>{{ __('other.unlock') }}</strong></small>@endif
</form>
</section>
</x-layouts.storefront>
