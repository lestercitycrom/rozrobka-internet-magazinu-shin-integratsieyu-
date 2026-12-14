@php
    $paths = [
        'car'=>'M3 11l2-6h14l2 6 1 2v6h-3v-2H5v2H2v-6l1-2Zm0 0h18M5 14h3m8 0h3',
        'gem'=>'M2 9l5-6h10l5 6-10 12L2 9Zm0 0h20M7 3l5 18 5-18',
        'clock'=>'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0ZM12 6v7h5',
        'pin'=>'M12 22S4 14 4 10a8 8 0 1 1 16 0c0 4-8 12-8 12Zm3-12a3 3 0 1 1-6 0 3 3 0 1 1 6 0Z',
        'shield'=>'M12 2c3 2 6 3 9 3v6c0 5-4 9-9 11-5-2-9-6-9-11V5c3 0 6-1 9-3Zm-4 10 3 3 5-6',
        'interior'=>'M4 20h14l2-15c0-3-6-3-6 0l-2 9H5a3 3 0 0 0-1 6Zm9-10h6M6 17h6',
        'polishing'=>'M10 3c1 6 2 8 8 9-6 1-7 3-8 9-1-6-2-8-8-9 6-1 7-3 8-9Zm9-2 1 3 3 1-3 1-1 3-1-3-3-1 3-1Z',
        'repair'=>'M4 2h3l15 15v3l-2 2h-3L2 7V4Zm9 6 5-6h2l2 2v3l-6 5m-4 4-5 6H4l-2-2v-3l6-5',
    ];
@endphp
<svg class="bp-icon" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $paths[$icon] }}"/></svg>
