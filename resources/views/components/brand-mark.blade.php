{{--
    Знак «Митров» — геометрическая «М» (.docs/UI/mitrov-mark.svg).
    Инлайн, чтобы не было лишнего запроса; фиксированные цвета — знак
    читаем на любой подложке (MITROV §13, критерий 9).
--}}
<svg viewBox="0 0 128 112" role="img" aria-label="Митров" {{ $attributes }}>
    <defs>
        <linearGradient id="mitrov-orange-left" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#FF9A1F"/><stop offset="1" stop-color="#F47716"/>
        </linearGradient>
        <linearGradient id="mitrov-orange-right" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#FF7A0B"/><stop offset="1" stop-color="#D95308"/>
        </linearGradient>
        <linearGradient id="mitrov-black-face" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0" stop-color="#303030"/><stop offset="1" stop-color="#111111"/>
        </linearGradient>
    </defs>
    <path d="M8 28 31 8 64 32 97 8 120 28 120 88 97 104 97 47 64 70 31 47 31 104 8 88Z" fill="url(#mitrov-orange-left)"/>
    <path d="M64 32 97 8 120 28 120 88 97 104 97 47 64 70Z" fill="url(#mitrov-orange-right)"/>
    <path d="M31 47 64 70 97 47 97 78 64 101 31 78Z" fill="url(#mitrov-black-face)"/>
    <path d="M31 47 64 70 64 101 31 78Z" fill="#171717"/>
    <path d="M64 70 97 47 97 78 64 101Z" fill="#242424"/>
    <path d="M8 28 31 8 31 47 8 28Z" fill="#FFAA2A" opacity=".55"/>
    <path d="M97 8 120 28 97 47Z" fill="#FF8A16" opacity=".45"/>
</svg>
