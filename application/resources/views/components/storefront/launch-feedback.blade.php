@props(['email'])
<button class="et-launch-badge" type="button" aria-haspopup="dialog" aria-controls="et-launch-dialog" data-launch-trigger hidden>
    <svg width="25" height="25" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M4 3h16a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H9l-6 4V5a2 2 0 0 1 1-2Z"/><path d="M8 8h9m-9 5h5"/>
    </svg>
    <span><strong>{{ __('launch_feedback.badge') }}</strong><span>{{ __('launch_feedback.action') }}</span></span>
</button>
<dialog id="et-launch-dialog" class="et-launch-dialog" aria-labelledby="et-launch-title">
    <button type="button" autofocus class="et-launch-close" aria-label="{{ __('launch_feedback.close') }}" data-launch-close>
        <svg width="24" height="24" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
    </button>
    <h2 id="et-launch-title">{{ __('launch_feedback.title') }}</h2>
    <p>{{ __('launch_feedback.text') }}</p>
    <p>{{ __('launch_feedback.invite') }}</p>
    <a href="mailto:{{ $email }}" class="et-btn et-btn--primary">{{ __('launch_feedback.action') }}</a>
    <span class="et-launch-email">{{ $email }}</span>
    <p class="et-launch-thanks">{{ __('launch_feedback.thanks') }}</p>
</dialog>
