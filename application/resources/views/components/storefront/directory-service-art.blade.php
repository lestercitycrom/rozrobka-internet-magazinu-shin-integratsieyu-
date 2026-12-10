@props(['service'])

<span class="et-service-card__fallback et-directory-art" aria-hidden="true">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 500 260" fill="none" focusable="false" stroke-linecap="round" stroke-linejoin="round">
        <g stroke="#bca69a" stroke-width="1" opacity=".33">
            <path d="M43 49V36h22m370 0h22v13M43 211v13h22m370 0h22v-13M74 207h352"/>
            <path d="M76 72h32m-32 8h18m298 91h32m-18 8h18"/>
            <path d="M113 207v6m46-6v6m45-6v6m46-6v9m46-9v6m45-6v6m46-6v6"/>
        </g>

        @switch($service)
            @case('dekk-felg-og-hjulpakker')
                <g transform="translate(205 125)">
                    <path d="M0-83h-25c-43 0-70 38-70 83s27 83 70 83H0" fill="#292321" stroke="#bba99b" stroke-width="2.3"/>
                    <g stroke="#907d71" stroke-width="1.5">
                        <path d="m-31-82-11 34 8 25-7 29 6 27-4 30 7 19m16-163-11 34 8 25-7 29 6 27-4 30 7 19"/>
                        <path d="m-67-65 32 4m-41 9 34 4m-42 10 45 5m-49 10 54 4m-58 11 51 4m-51 11 50 4m-47 11 51 4m-46 11 50 4m-43 10 39 4m-27 11 31 4"/>
                    </g>
                    <ellipse rx="65" ry="83" fill="#302824" stroke="#e5d5c7" stroke-width="2.6"/>
                    <ellipse rx="53" ry="70" stroke="#938075" stroke-width="1.4"/>
                    <path d="M-48-38c10-23 30-35 48-35s37 12 48 35" stroke="#ec504b" stroke-width="3.5"/>
                </g>
                <g transform="translate(309 134)" stroke="#ebdfd3">
                    <circle r="77" fill="#302824" stroke-width="2.7"/>
                    <circle r="69" stroke-width="1.4" opacity=".62"/>
                    <circle r="62" fill="#241e1c" stroke-width="2.2"/>
                    <circle r="53" stroke="#9f897b" stroke-width="1.2" stroke-dasharray="2 7.25"/>
                    @foreach ([0, 72, 144, 216, 288] as $angle)
                        <path d="M-10-15-20-57l8-3L0-30l12-30 8 3L10-15" transform="rotate({{ $angle }})" fill="#6d5d55" stroke-width="1.7"/>
                    @endforeach
                    <circle r="19" fill="#4b423d" stroke-width="2"/>
                    <circle r="7" stroke="#ec504b" stroke-width="2.6"/>
                    <path d="M0-13h.1m12 9h.1m-5 15h.1m-15 0h.1m-5-15h.1" stroke-width="2.6"/>
                </g>
                @break

            @case('tpms-sensor')
                <g transform="rotate(-22 245 135)" stroke="#e6d9ce">
                    <path d="M111 120h41l9 13v34l-9 13h-41v-12h-15v-36h15z" fill="#3c332e" stroke-width="2.1"/>
                    <path d="M91 138h33v24H91z" fill="#584b43" stroke-width="1.6"/>
                    <path d="M98 139v22m9-22v22m9-22v22m15-30v38m8-40v42m8-40v38" opacity=".55"/>
                    <path d="M161 140h32v20h-32zm15 2v16m8-16v16" stroke-width="1.8"/>
                    <path d="M191 119q0-12 13-15l105-15q15-2 25 11l22 32v32l-13 17H203q-12 0-12-13z" fill="#302824" stroke-width="2.7"/>
                    <path d="m191 144 15 21h133l17-14m-149 22h126" stroke="#9e8b80" stroke-width="1.4"/>
                    <path d="M209 122q1-5 7-6l88-13q11-2 18 7l18 26-11 14H220l-11-9z" fill="#56463e" stroke-width="1.65"/>
                    <path d="M228 131h20l11-9h28m-51 18h17l11-9h13" stroke="#d3bdad" stroke-width="1.3"/>
                    <path d="M284 119h27v21h-27z" fill="#2b2421" stroke="#ec504b" stroke-width="2"/>
                    <path d="M290 116v3m8-3v3m7-3v3m-15 21v3m8-3v3m7-3v3m-25-19h4m-4 10h4m27-10h4m-4 10h4" stroke="#ec504b" stroke-width="1.1"/>
                    <circle cx="342" cy="164" r="4" stroke-width="1.4"/>
                </g>
                <g stroke="#ec504b" stroke-width="3">
                    <path d="M366 90c7 6 11 13 13 22m-4-35c11 7 19 20 22 32m-11-47c17 10 27 26 30 44"/>
                    <circle cx="361" cy="104" r="2" fill="#ec504b" stroke="none"/>
                </g>
                @break

            @case('utelasing-bil')
                <g stroke="#e6d9ce">
                    <path d="M85 180v-23q0-15 22-21l44-9 42-41q17-14 43-15h67q23 0 40 14l39 32 25 8q9 3 12 14l5 24-9 17h-30a31 31 0 0 0-62 0H177a31 31 0 0 0-62 0z" fill="#302824" stroke-width="2.7"/>
                    <path d="m174 125 28-30q12-11 35-11h65q20 1 35 13l29 24-65-1-61 4z" fill="#5d5149" stroke-width="2.1"/>
                    <path d="m251 84-9 40-9 53m17-53-8 53m83-92 22 35 4 15m-111-11h-65l-17 23m-43 30h-11m77-14h43m-42-15 49-5m155 26h17" opacity=".67" stroke-width="1.5"/>
                    <path d="M255 136h24m83-2 10-1 5-7m28 12h13m-1 9h-10M87 155h18l10-13h-14" stroke-width="2.2"/>
                    <circle cx="146" cy="181" r="22" fill="#201b19" stroke-width="2.2"/>
                    <circle cx="146" cy="181" r="11" opacity=".72" stroke-width="1.45"/>
                    <circle cx="354" cy="181" r="22" fill="#201b19" stroke-width="2.2"/>
                    <circle cx="354" cy="181" r="11" opacity=".72" stroke-width="1.45"/>
                    <path d="M225 54h-22m93 0h22m-77-10h35" stroke="#baa395" stroke-width="1.15" opacity=".65"/>
                </g>
                <path d="M245 151h54v45h-54z" fill="#352723" stroke="#ef5851" stroke-width="2.7"/>
                <path d="M257 151v-16a15 15 0 1 1 30 0" stroke="#ef5851" stroke-width="4"/>
                <path d="M249 157h46" stroke="#805048" stroke-width="1.4"/>
                <circle cx="272" cy="170" r="5" fill="#ef5851"/>
                <path d="M272 174v10" stroke="#ef5851" stroke-width="3"/>
                @break

            @case('lyspaerer-viskerblad')
                <g transform="rotate(-14 190 132)" stroke="#e6d9ce">
                    <path d="M161 152v-5c0-12-12-20-12-45a41 41 0 1 1 82 0c0 25-12 33-12 45v5z" fill="#4a4039" stroke-width="2.6"/>
                    <path d="M161 101a30 30 0 0 1 20-26m30 14c8 13 5 27-3 38m-44-13c2 9 8 17 8 30m30-51-20 31v28m-4-60 19 32v28" stroke="#cfbeb0" stroke-width="1.4"/>
                    <path d="M180 105h20m-21 4h22m-22 4h22" stroke="#ef5851" stroke-width="2.3"/>
                    <path d="M158 152h64v12l-7 2v23l-10 8h-30l-10-8v-23l-7-2z" fill="#3c332f" stroke-width="2.1"/>
                    <path d="m165 175 50-5m-50 12 50-5m-47 12 45-5m-34 13v8h22v-8" stroke-width="1.7"/>
                </g>
                <g transform="rotate(-33 308 143)" stroke="#e6d9ce">
                    <path d="M218 154q91-34 180-5l-3 11q-88-23-174 5z" fill="#3c332e" stroke-width="2.5"/>
                    <path d="M222 157q86-31 172-4m-158-7 16-15 37-6 19-11 22 6 33 7 14 15" stroke-width="1.7"/>
                    <path d="m254 131 7 9m17-12 6 8m44-15-4 13m27-9-1 11m13-9-3 11m-71-14 1 10" opacity=".65" stroke-width="1.3"/>
                    <path d="m299 123-1-16 5-5 18 1 5 6-5 13z" fill="#3b2d29" stroke="#ef5851" stroke-width="2.3"/>
                    <path d="m306 109 12 1" stroke="#ef5851" stroke-width="1.5"/>
                </g>
                <path d="m133 62-8-11m28 2-4-12m-27 43-13-5" stroke="#ef5851" stroke-width="2.3"/>
                @break
        @endswitch
    </svg>
</span>
