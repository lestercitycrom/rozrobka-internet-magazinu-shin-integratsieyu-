@props(['label', 'required' => false])
<label {{ $attributes->class(['et-field', 'et-request-field']) }}>
    <span class="et-label">{{ $label }}@if ($required) <span class="et-required" aria-hidden="true">*</span>@endif</span>
    {{ $slot }}
</label>
