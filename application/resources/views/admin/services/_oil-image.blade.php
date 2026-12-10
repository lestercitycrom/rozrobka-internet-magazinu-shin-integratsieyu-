@php($selectedImage = old('oil_images.'.$role, $oilAssignments->get($role)))
<label class="block text-sm font-medium">
    {{ $imageLabel }}
    <select class="easytire-input mt-1 w-full rounded-lg p-3" name="oil_images[{{ $role }}]">
        <option value="">{{ __('oil_service.default_image') }}</option>
        @if ($selectedImage && ! $oilImages->contains('id', $selectedImage))
            <option value="{{ $selectedImage }}" disabled selected>{{ __('oil_service.unavailable_image') }}</option>
        @endif
        @foreach ($oilImages as $asset)
            <option value="{{ $asset->id }}" @selected($selectedImage === $asset->id)>{{ $asset->original_name }}{{ ($alt = $asset->getAttribute('alt_'.$locale)) ? ' — '.$alt : '' }}</option>
        @endforeach
    </select>
</label>
