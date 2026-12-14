@use(App\Modules\ServiceBooking\WheelLabourBooking)

<x-layouts.storefront :title="__('booking.title').' | '.$activeSettings['title']" active-section="services">
    <section class="et-section et-section--white">
        <div class="et-container et-wheel-booking">
            <div class="et-breadcrumbs"><a href="{{ route($prefix.'services.index') }}">{{ __('pro.nav.services') }}</a><span>{{ __('booking.title') }}</span></div>
            <form method="post" enctype="multipart/form-data" action="{{ $activeSettings['post'] }}" data-wheel-booking data-testid="wheel-booking"
                data-state="{{ json_encode($formState, JSON_THROW_ON_ERROR) }}">
                @csrf
                <input type="hidden" name="submission_token" value="{{ $submissionToken }}">
                <input type="hidden" name="service_variant" value="{{ $active }}">
                <input name="website" class="hidden" aria-hidden="true" tabindex="-1" autocomplete="off">

                <div class="et-booking-card et-wheel-booking__panel">
                    <header class="et-booking-card__head">
                        <p class="et-eyebrow">{{ __('wheel_labour.workshop') }}</p>
                        <h1 class="et-h1" data-wheel-title>{{ $activeSettings['title'] }}</h1>
                        <p class="et-copy" data-wheel-description>{{ $activeSettings['description'] }}</p>
                        @if (count($formState['variants']) > 1)
                            <nav aria-label="{{ __('wheel_labour.switch') }}" class="et-wheel-booking__switch">
                                <p class="et-label">{{ __('wheel_labour.switch') }}</p>
                                <div>
                                    @foreach ($formState['variants'] as $key => $variant)
                                        <a href="{{ $variant['url'] }}" data-wheel-variant="{{ $key }}" @if ($key === $active) aria-current="true" @endif>{{ $variant['title'] }}</a>
                                    @endforeach
                                </div>
                            </nav>
                        @endif
                    </header>

                    <div class="et-booking-card__body et-wheel-booking__fields">
                        @if ($needsQuoteReview)
                            <div class="et-alert et-alert--info" role="alert" data-testid="wheel-quote-review">
                                <span class="et-alert__icon" aria-hidden="true">i</span>
                                <p>{{ __('wheel_labour.quote_changed') }}</p>
                            </div>
                        @elseif ($errors->any())
                            <div class="et-alert et-alert--error" role="alert" data-testid="request-errors">
                                <span class="et-alert__icon" aria-hidden="true">!</span>
                                <div><strong>{{ __('pro.booking.error_title') }}</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                            </div>
                        @endif

                        <div class="et-wheel-booking__note">
                            <p class="et-copy" data-wheel-note @if(blank($activeSettings['note'])) hidden @endif>{{ $activeSettings['note'] }}</p>
                            <p class="et-copy" data-wheel-balancing-fee @if($active !== WheelLabourBooking::BALANCING) hidden @endif>{{ __('wheel_labour.balancing_fee') }}</p>
                            <a href="{{ route($prefix.'tires.index') }}" class="et-action-link" data-wheel-catalog @if($active !== WheelLabourBooking::MOUNTING) hidden @endif>
                                <span class="et-action-link__label">{{ __('wheel_labour.catalog') }}</span><x-icon name="arrow" :size="16" />
                            </a>
                        </div>

                        <div class="et-form-grid et-request-form-grid">
                            <div class="et-field">
                                <label class="et-label" for="wheel-diameter">{{ __('wheel_labour.diameter') }} <span class="et-required">*</span></label>
                                <select id="wheel-diameter" class="et-select easytire-input" name="diameter" required @error('diameter') aria-invalid="true" @enderror>
                                    <option value="">{{ __('wheel_labour.choose_size') }}</option>
                                    @foreach ($activeSettings['diameters'] as $diameter)
                                        <option value="{{ $diameter }}" @selected((int) old('diameter') === $diameter)>{{ $diameter }}″</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="et-field" data-wheel-count-field @if($active === WheelLabourBooking::REPAIR) hidden @endif>
                                <label class="et-label" for="wheel-count">{{ __('wheel_labour.quantity') }} <span class="et-required">*</span></label>
                                <select id="wheel-count" class="et-select easytire-input" name="wheel_count" @required($active !== WheelLabourBooking::REPAIR) @disabled($active === WheelLabourBooking::REPAIR) @error('wheel_count') aria-invalid="true" @enderror>
                                    <option value="">{{ __('wheel_labour.choose_quantity') }}</option>
                                    @foreach (range(1, 4) as $count)
                                        <option value="{{ $count }}" @selected((int) old('wheel_count') === $count)>{{ $count }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <fieldset class="et-fieldset">
                            <legend class="et-label">{{ __('wheel_labour.position') }} <span class="et-required">*</span></legend>
                            <div class="et-radio-grid">
                                @foreach (WheelLabourBooking::POSITIONS as $position)
                                    <label class="et-radio-card">
                                        <input type="radio" name="wheel_position" value="{{ $position }}" required @checked(old('wheel_position') === $position)>
                                        <span><strong>{{ __('wheel_labour.positions.'.$position) }}</strong></span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>

                        <div class="et-wheel-booking__quote" aria-live="polite" aria-atomic="true">
                            <span data-wheel-total @if($amount === null) hidden @endif>{{ __('wheel_labour.quote_total') }}</span>
                            <strong data-wheel-amount>
                                @if ($amount !== null)
                                    {{ number_format($amount / 100, $amount % 100 === 0 ? 0 : 2, ',', ' ') }} kr
                                @else
                                    {{ $needsQuoteSelection ? __('wheel_labour.quote_fill') : __('wheel_labour.quote_manual') }}
                                @endif
                            </strong>
                        </div>

                        <h2 class="et-h3">{{ __('wheel_labour.contact') }}</h2>
                        <div class="et-form-grid et-request-form-grid">
                            <div class="et-field">
                                <label class="et-label" for="wheel-registration">{{ __('service_requests.registration_number') }} <span class="et-required">*</span></label>
                                <input class="et-input easytire-input" id="wheel-registration" name="registration_number" value="{{ old('registration_number') }}" maxlength="32" required>
                            </div>
                            <div class="et-field">
                                <label class="et-label" for="wheel-date">{{ __('booking.date') }} <span class="et-required">*</span></label>
                                <input class="et-input easytire-input" id="wheel-date" name="preferred_date" type="date" min="{{ $today }}" value="{{ old('preferred_date') }}" required>
                                @include('storefront.requests.seasonal-calendar')
                            </div>
                            <div class="et-field">
                                <label class="et-label" for="wheel-name">{{ __('booking.name') }} <span class="et-required">*</span></label>
                                <input class="et-input easytire-input" id="wheel-name" name="name" autocomplete="name" value="{{ old('name') }}" maxlength="120" required>
                            </div>
                            <div class="et-field">
                                <label class="et-label" for="wheel-phone">{{ __('booking.phone') }} <span class="et-required">*</span></label>
                                <input class="et-input easytire-input" id="wheel-phone" name="phone" type="tel" autocomplete="tel" value="{{ old('phone') }}" maxlength="24" required aria-describedby="wheel-phone-hint">
                                <p id="wheel-phone-hint" class="et-help">{{ __('phone_validation.hint') }}</p>
                            </div>
                            <div class="et-field">
                                <label class="et-label" for="wheel-email">{{ __('booking.email') }} ({{ __('wheel_labour.optional') }})</label>
                                <input class="et-input easytire-input" id="wheel-email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" maxlength="255">
                            </div>
                            <div class="et-field et-field--full" data-wheel-photo-field @if($active !== WheelLabourBooking::REPAIR) hidden @endif>
                                <label class="et-label" for="wheel-photo">{{ __('wheel_labour.photo') }}</label>
                                <input class="et-input easytire-input" id="wheel-photo" name="damage_photo" type="file" accept="image/jpeg,image/png,image/webp" @disabled($active !== WheelLabourBooking::REPAIR) aria-describedby="wheel-photo-hint">
                                <p id="wheel-photo-hint" class="et-help">{{ __('wheel_labour.photo_hint') }}</p>
                            </div>
                            <div class="et-field et-field--full">
                                <label class="et-label" for="wheel-note">{{ __('wheel_labour.note') }} ({{ __('wheel_labour.optional') }})</label>
                                <textarea class="et-textarea easytire-input" id="wheel-note" name="note" rows="4" maxlength="2000" aria-describedby="wheel-note-hint">{{ old('note') }}</textarea>
                                <p id="wheel-note-hint" class="et-help">{{ __('wheel_labour.note_hint') }}</p>
                            </div>
                        </div>
                        <label class="et-checkbox-card">
                            <input type="checkbox" name="consent" value="1" required @checked(old('consent'))>
                            <span>{{ __('booking.consent') }}</span>
                        </label>
                        <button class="et-btn et-btn--primary" type="submit">{{ __('booking.submit') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </section>
</x-layouts.storefront>
