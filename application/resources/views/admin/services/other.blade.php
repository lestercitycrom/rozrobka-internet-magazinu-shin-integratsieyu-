<x-layouts.admin :title="__('other_admin.title')">
    @php($field = 'mt-1 block w-full rounded-md border border-easytire-border bg-easytire-panel px-3 py-2')
    <div class="max-w-4xl space-y-5">
        <a class="underline" href="{{ route('admin.services.edit',$page) }}">← {{ app()->getLocale()==='ru' ? $page->title_ru : $page->title_nb }}</a>
        <h1 class="text-3xl font-bold">{{ __('other_admin.title') }}</h1>
        <p>{{ __('other_admin.archive') }}</p>
        @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
        @if($errors->any())
            <ul class="border-l-4 border-easytire-brand p-4" role="alert">
                @foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach
            </ul>
        @endif
        <form class="space-y-5" method="post" action="{{ route('admin.other.update',$page) }}">
            @csrf @method('PUT')
            <input type="hidden" name="version" value="{{ old('version',$version) }}">
            <div class="grid gap-5 md:grid-cols-2">
                @foreach(['nb','ru'] as $lang)
                    <fieldset class="space-y-3 rounded-xl border p-4">
                        <legend class="font-bold">{{ strtoupper($lang) }}</legend>
                        <label class="block">{{ __('other_admin.name') }}
                            <input class="{{ $field }}" name="name_{{ $lang }}" required maxlength="160" value="{{ old('name_'.$lang,$form['name_'.$lang]) }}">
                        </label>
                        <label class="block">{{ __('other_admin.intro') }}
                            <textarea class="{{ $field }}" rows="5" name="intro_{{ $lang }}" required maxlength="2000">{{ old('intro_'.$lang,$form['intro_'.$lang]) }}</textarea>
                        </label>
                    </fieldset>
                @endforeach
            </div>
            <div class="grid gap-4 rounded-xl border p-4 md:grid-cols-2">
                <label>{{ __('other_admin.place') }}
                    <select class="{{ $field }}" name="place" required>
                        @foreach($places as $place)<option value="{{ $place }}" @selected(old('place',$form['place'])===$place)>{{ __('other_admin.'.$place) }}</option>@endforeach
                    </select>
                </label>
                @foreach($form['type']==='oil' ? ['price','filter','litre'] : ['price'] as $key)
                    <label>{{ __('other_admin.'.$key) }}
                        <input class="{{ $field }}" name="{{ $key }}" type="number" min="0" max="999999" value="{{ old($key,$form[$key]) }}" @required($key!=='price')>
                    </label>
                @endforeach
                @if($form['type']==='unlock')
                    <input type="hidden" name="includes_trip" value="1">
                    <p class="md:col-span-2">{{ __('other.unlock_trip_included') }}</p>
                @else
                    <input type="hidden" name="includes_trip" value="0">
                    <label class="md:col-span-2"><input type="checkbox" name="includes_trip" value="1" @checked(old('includes_trip',$form['includes_trip']))> {{ __('other_admin.includes_trip') }}</label>
                @endif
            </div>
            <section class="rounded-xl border border-amber-500 p-4">
                <label class="font-bold">{{ __('other_admin.fee') }}
                    <input class="{{ $field }}" name="fee" type="number" required min="0" max="999999" value="{{ old('fee',$fee) }}">
                </label>
                <p>{{ __('other_admin.fee_hint') }}</p>
            </section>
            <details class="space-y-3 rounded-xl border p-4" @if($errors->any() || $form['questions']) open @endif>
                <summary class="cursor-pointer font-bold">{{ __('other_admin.questions') }}</summary>
                <p>{{ __('other_admin.hint') }}</p>
                @for($i=0;$i<10;$i++)
                    <div class="grid gap-3 md:grid-cols-2">
                        @foreach(['nb','ru'] as $lang)
                            <label>{{ $i+1 }} · {{ strtoupper($lang) }}
                                <input class="{{ $field }}" name="questions[{{ $i }}][{{ $lang }}]" maxlength="240" value="{{ old('questions.'.$i.'.'.$lang,$form['questions'][$i][$lang] ?? '') }}">
                            </label>
                        @endforeach
                    </div>
                @endfor
            </details>
            <button class="et-btn et-btn--primary" type="submit">{{ __('other_admin.save') }}</button>
        </form>
    </div>
</x-layouts.admin>
