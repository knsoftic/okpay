@props(['name'])
@php
    $paths = [
        'home' => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 9.8V20h13V9.8"/><path d="M10 20v-5.5h4V20"/>',
        'in' => '<path d="M17 7 7 17"/><path d="M15.5 17H7V8.500"/>',
        'out' => '<path d="M7 17 17 7"/><path d="M8.500 7H17v8.500"/>',
        'orders' => '<path d="M6 3.500h12v17l-3-2-3 2-3-2-3 2z"/><path d="M9.500 8.500h5M9.500 12.500h5"/>',
        'accounts' => '<circle cx="9" cy="8.500" r="3.500"/><path d="M2.500 20c.6-3.600 3.200-5.500 6.500-5.500s5.900 1.900 6.500 5.500"/><path d="M15.500 5.300a3.500 3.500 0 0 1 0 6.400M18 14.900c2 .8 3.200 2.500 3.500 5.100"/>',
        'settings' => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>',
        'key' => '<circle cx="8" cy="15.500" r="4"/><path d="M11 12.700 19.500 4.500M16 8l3 3M13.500 10.300l2 2"/>',
        'logout' => '<path d="M14 4H6v16h8"/><path d="M10.500 12H21M17.500 8.500 21 12l-3.500 3.500"/>',
        'refresh' => '<path d="M19.500 12a7.500 7.500 0 1 1-2.300-5.400"/><path d="M19.500 3.500v4h-4"/>',
        'search' => '<circle cx="11" cy="11" r="6.500"/><path d="m16 16 4.500 4.500"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'back' => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
        'next' => '<path d="m9 5.500 6.500 6.500L9 18.500"/>',
        'copy' => '<rect x="8.500" y="8.500" width="11" height="11" rx="2"/><path d="M15.500 8.500v-4h-11v11h4"/>',
        'open' => '<path d="M13.500 4.500h6v6M19.500 4.500 11 13"/><path d="M17.500 14v5.500h-13v-13H10"/>',
        'edit' => '<path d="M4 20l1-4.500L16 4.500l3.500 3.500L8.500 19z"/>',
        'erase' => '<path d="M8.500 5.500H21v13H8.500L2.500 12z"/><path d="m12 9.500 5 5M17 9.500l-5 5"/>',
        'trash' => '<path d="M4 6.500h16M9 6.500V4h6v2.500M6.500 6.500 7.500 20h9l1-13.500M10.200 10.500v5.500M13.800 10.500v5.500"/>',
        'check' => '<path d="m5 12.500 4.500 4.500L19 7.500"/>',
        'alert' => '<path d="M12 4 2.800 19.500h18.400z"/><path d="M12 10v4.500M12 17v.2"/>',
    ];
@endphp
<svg {{ $attributes->class('icon') }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">{!! $paths[$name] ?? '' !!}</svg>
