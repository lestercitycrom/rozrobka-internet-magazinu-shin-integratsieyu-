<x-layouts.admin :title="__('wheel_labour.settings')">
    <div class="mx-auto max-w-4xl space-y-6">
        <a class="font-semibold underline underline-offset-4" href="{{ route('admin.public-service-prices.index') }}">← {{ __('public_service_prices.title') }}</a>
        <h1 class="text-3xl font-black">{{ __('wheel_labour.settings') }}</h1>
        <p>{{ __('wheel_labour.settings_hint') }}</p>
        @if (session('status'))<p class="rounded-lg bg-green-50 p-3 text-green-800" role="status">{{ session('status') }}</p>@endif
        @if ($errors->any())
            <ul class="list-disc space-y-1 rounded-lg bg-red-50 p-5 pl-8 text-red-900" role="alert">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        @endif
        <form method="post" action="{{ route('admin.wheel-labour-settings.update') }}" class="space-y-6">
            @csrf
            @method('PUT')
            @foreach ($settings as $key => $variant)
                <section class="easytire-card space-y-4 rounded-xl p-5">
                    <h2 class="text-lg font-bold">{{ __('wheel_labour.variants.'.$key) }}</h2>
                    <fieldset>
                        <legend class="mb-3 text-sm font-bold">{{ __('wheel_labour.settings_sizes') }}</legend>
                        <div class="flex flex-wrap gap-3">
                            @foreach ($diameters as $diameter)
                                <label class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-easytire-border px-2">
                                    <input type="checkbox" name="settings[{{ $key }}][diameters][]" value="{{ $diameter }}"
                                        @checked(in_array($diameter, (array) old('settings.'.$key.'.diameters', $variant['diameters'])))>
                                    {{ $diameter }}″
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="grid gap-4 md:grid-cols-2">
                        @foreach ($locales as $locale)
                            <fieldset class="space-y-3">
                                <legend class="text-sm font-black uppercase">{{ $locale }}</legend>
                                @foreach (['description' => 600, 'note' => 1000] as $field => $limit)
                                    <label class="block text-sm font-bold">{{ __('wheel_labour.settings_'.$field) }}
                                        <textarea name="settings[{{ $key }}][{{ $locale }}][{{ $field }}]" rows="3" maxlength="{{ $limit }}"
                                            @required($field === 'description') class="easytire-input mt-1 w-full rounded-lg p-3">{{ old('settings.'.$key.'.'.$locale.'.'.$field, $variant[$locale][$field]) }}</textarea>
                                    </label>
                                @endforeach
                            </fieldset>
                        @endforeach
                    </div>
                </section>
            @endforeach
            <button type="submit" class="min-h-11 rounded-lg bg-easytire-brand px-5 font-bold text-white">{{ __('admin.services.save') }}</button>
        </form>
    </div>
</x-layouts.admin>
