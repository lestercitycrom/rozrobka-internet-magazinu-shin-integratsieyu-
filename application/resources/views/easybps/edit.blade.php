<x-layouts.admin title="EasyBPS">
    @php($labels = $catalog[app()->getLocale()])
    <h1 class="text-3xl font-bold">EasyBPS</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @foreach($errors->all() as $error)<p role="alert">{{ $error }}</p>@endforeach
    <form method="post" action="{{ route('admin.easybps.update') }}" class="space-y-5">
        @csrf @method('PUT')
        <input type="hidden" name="version" value="{{ old('version',$version) }}">
        <p>{{ __('easybps.prices') }}</p>
        @foreach($catalog['prices'] as $key=>$prices)
            <fieldset class="rounded-xl border p-4">
                <legend class="font-bold">{{ $labels[$key] }}</legend>
                <div class="flex flex-wrap items-center gap-4">
                    @foreach($prices as $car=>$price)
                        <label>{{ $labels[$car] ?? 'NOK' }}
                            <input class="block w-32 rounded border p-2" type="number" min="1" max="999999" name="prices[{{ $key }}][{{ $car }}]" value="{{ old('prices.'.$key.'.'.$car,$price) }}">
                        </label>
                    @endforeach
                    @if(isset($catalog['pickup'][$key]))
                        <input type="hidden" name="pickup[{{ $key }}]" value="0">
                        <label><input type="checkbox" name="pickup[{{ $key }}]" value="1" @checked(old('pickup.'.$key,$catalog['pickup'][$key]))> {{ $labels['pickup'] }}</label>
                    @endif
                </div>
            </fieldset>
        @endforeach
        <details class="rounded-xl border p-4" @if($errors->any()) open @endif>
            <summary class="cursor-pointer font-bold">{{ __('easybps.images') }}</summary>
            <a class="underline" target="_blank" rel="noopener" href="{{ route('admin.media.index') }}">{{ __('easybps.images') }} ↗</a>
            @foreach($catalog['images'] as $key=>$id)
                <label class="my-3 block">{{ $labels[$key] ?? __('easybps.'.$key) }}
                    <select class="block w-full rounded border p-2" name="images[{{ $key }}]">
                        <option value="">{{ __('easybps.default') }}</option>
                        @foreach($assets as $asset)
                            <option value="{{ $asset->id }}" @selected(old('images.'.$key,$id)===$asset->id)>{{ $asset->original_name }} · {{ $asset->alt_nb }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
        </details>
        <details class="rounded-xl border p-4" @if($errors->any()) open @endif>
            <summary class="cursor-pointer font-bold">{{ __('easybps.text') }}</summary>
            @foreach($catalog['nb'] as $key=>$value)
                <div class="my-4 grid gap-3 md:grid-cols-2">
                    @foreach(['nb','ru'] as $locale)
                        <label>{{ strtoupper($locale) }} · {{ $key }}
                            <textarea class="block w-full rounded border p-2" rows="{{ max(2,substr_count($value,"\n")+1) }}" maxlength="2000" required name="{{ $locale }}[{{ $key }}]">{{ old($locale.'.'.$key,$catalog[$locale][$key]) }}</textarea>
                        </label>
                    @endforeach
                </div>
            @endforeach
        </details>
        <button class="et-btn et-btn--primary" type="submit">{{ __('easybps.save') }}</button>
    </form>
</x-layouts.admin>
