@use(App\Modules\Content\OilServiceDetails)

<fieldset class="space-y-4 rounded-lg border border-easytire-border p-4">
    <legend class="px-2 text-base font-bold">{{ $page->slug === OilServiceDetails::SLUG ? __('oil_service.editor') : __('oil_service.service_editor') }} — {{ $label }}</legend>
    <p class="text-sm text-easytire-muted">
        <a class="underline underline-offset-2" href="{{ route('admin.media.index') }}">{{ __('oil_service.media_library') }}</a>
    </p>
    @include('admin.services._oil-image', ['role' => OilServiceDetails::heroRole($locale), 'imageLabel' => __('oil_service.hero_image')])

    @if ($details['blocks'] !== [])
        <label class="block text-sm font-medium">
            {{ __('oil_service.intro') }}
            <textarea class="easytire-input mt-1 w-full rounded-lg p-3" name="oil_intro[{{ $locale }}]" rows="3">{{ old('oil_intro.'.$locale, $details['intro']) }}</textarea>
        </label>
        <p class="text-sm text-easytire-muted">{{ __('oil_service.markdown_hint') }}</p>
    @endif
    @foreach ($details['blocks'] as $key => $block)
        <fieldset class="space-y-3 rounded-lg border border-easytire-border p-3">
            <legend class="px-2 text-sm font-bold">{{ __('oil_service.block_number', ['number' => $loop->iteration]) }}</legend>
            <label class="block text-sm font-medium">
                {{ __('oil_service.question') }}
                <input class="easytire-input mt-1 w-full rounded-lg p-3" name="oil_blocks[{{ $locale }}][{{ $key }}][question]"
                    value="{{ old('oil_blocks.'.$locale.'.'.$key.'.question', $block['question']) }}" maxlength="255" required>
            </label>
            <label class="block text-sm font-medium">
                {{ __('oil_service.answer') }}
                <textarea class="easytire-input mt-1 w-full rounded-lg p-3" name="oil_blocks[{{ $locale }}][{{ $key }}][answer]" rows="5">{{ old('oil_blocks.'.$locale.'.'.$key.'.answer', $block['answer']) }}</textarea>
            </label>
            @include('admin.services._oil-image', ['role' => OilServiceDetails::blockRole($locale, $key), 'imageLabel' => __('oil_service.block_image')])
        </fieldset>
    @endforeach
</fieldset>
