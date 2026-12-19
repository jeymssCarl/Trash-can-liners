{{-- Decorative drawing of rolled sheet material. No product details or measurements. --}}
<svg viewBox="0 0 580 440" fill="none" aria-hidden="true" class="mx-auto w-full max-w-96 md:max-w-none">
    <defs>
        <pattern id="hatch" width="5" height="5" patternUnits="userSpaceOnUse">
            <path d="M-1 3 7-1M-1 8 7 4" stroke="currentColor" stroke-width=".7"/>
        </pattern>
        <linearGradient id="roll" x1="0" x2=".55" y1="0" y2="1">
            <stop stop-color="#0e3d32"/>
            <stop offset=".32" stop-color="#487762"/>
            <stop offset=".55" stop-color="#1d5643"/>
            <stop offset="1" stop-color="#0d332b"/>
        </linearGradient>
        <linearGradient id="sheet" x1=".2" x2=".86" y1=".38" y2=".92">
            <stop stop-color="#0c392f"/>
            <stop offset="1" stop-color="#3b6f5b"/>
        </linearGradient>
    </defs>
    <g transform="translate(7 0)" stroke-linejoin="round">
        <path d="M8 260 226 151 541 308 323 417Z" fill="url(#hatch)" opacity=".18"/>
        <path d="M143 309 345 208 536 303 334 404Z" fill="url(#sheet)" stroke="#143e33" stroke-width="2"/>
        <g stroke="#c4dcca">
            <path d="M227 351 429 250" stroke-dasharray="5 5" opacity=".65"/>
            <path d="m189 298 166 83m-162-86 166 83m-82-119 167 82m-157-85 164 82" opacity=".35"/>
            <path d="M325 399 527 298m-2-2L321 397" opacity=".55"/>
        </g>
        <path d="M81 126 283 25C335-1 432 74 432 163Q432 188 407 202L205 303Z" fill="url(#roll)" stroke="#143e33" stroke-width="2"/>
        <g stroke="#d7e9ce" stroke-width="1" opacity=".35">
            <path d="m100 121 202-101m-189 102 202-101m-190 104 202-101m-153 128 202-101m-198 105 202-101m-195 108 202-101m-186 122 202-101m-194 114 202-101m-184 147 202-101m-200 110 202-101"/>
        </g>
        <g transform="matrix(1 .5 0 1.02 143 220)">
            <circle r="87" fill="#e0e9dc" stroke="#163b31" stroke-width="2"/>
            <g stroke="#285244" stroke-width="1.4">
                @for ($radius = 22; $radius < 87; $radius += 3)
                    <circle r="{{ $radius }}" />
                @endfor
            </g>
            <circle r="18" fill="#133b32" stroke="#163b31" stroke-width="2"/>
            <path d="M-12 12A17 17 0 0 1 11-12Q-7-11-12 12" fill="#55816b"/>
        </g>
    </g>
</svg>
