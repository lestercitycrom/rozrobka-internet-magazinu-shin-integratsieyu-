<button type="button" hidden class="et-input et-date-choice" id="seasonal-date-button"
        aria-haspopup="dialog" aria-controls="seasonal-calendar" aria-describedby="seasonal-closed-day">
    <span>{{ __('booking_calendar.public.pick_date') }}</span>
    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
        <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 2v6m10-6v6M3 11h18"/>
    </svg>
</button>
<noscript><small>{{ __('booking_calendar.public.closed_sunday') }}</small></noscript>
<dialog id="seasonal-calendar" class="et-date-picker" aria-labelledby="seasonal-month">
    <div class="et-date-picker__bar">
        <strong>{{ __('booking_calendar.public.pick_date') }}</strong>
        <button type="button" data-date-close aria-label="{{ __('booking_calendar.public.close_calendar') }}">×</button>
    </div>
    <div class="et-date-picker__bar">
        <button type="button" data-month="-1" aria-label="{{ __('booking_calendar.public.prev_month') }}">‹</button>
        <strong id="seasonal-month" aria-live="polite"></strong>
        <button type="button" data-month="1" aria-label="{{ __('booking_calendar.public.next_month') }}">›</button>
    </div>
    <div class="et-date-picker__week" aria-hidden="true"></div>
    <div class="et-date-picker__days" role="group" aria-labelledby="seasonal-month"></div>
    <button type="button" hidden data-clear-date>{{ __('booking_calendar.public.clear_date') }}</button>
    <p id="seasonal-closed-day">{{ __('booking_calendar.public.closed_sunday') }}</p>
</dialog>
