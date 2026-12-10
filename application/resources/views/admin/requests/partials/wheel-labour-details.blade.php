@if ($request->wheel_labour_details)
    <div class="mt-4 space-y-2 text-sm">
        <p><span class="font-semibold">{{ __('wheel_labour.position') }}:</span> {{ __('wheel_labour.positions.'.$request->wheel_labour_details['position']) }}</p>
        @if ($request->wheel_count)
            <p><span class="font-semibold">{{ __('wheel_labour.quantity') }}:</span> {{ $request->wheel_count }}</p>
        @endif
        @if (! empty($request->wheel_labour_details['photo']))
            <a class="inline-flex min-h-11 items-center font-bold text-easytire-brand underline underline-offset-4" href="{{ route('admin.service-requests.wheel-damage', $request) }}">{{ __('wheel_labour.download') }}</a>
        @endif
    </div>
@endif
