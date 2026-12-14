{{--
    Горизонтальный логотип «Митров — Цифровые решения»
    (.docs/UI/mitrov-horizontal-light.svg / -dark.svg). Текст и разделитель —
    обычные элементы: цвет переключается классом темы, тёмный вариант
    показывается через классы .dark (MITROV §14: горизонтальный —
    для авторизации и брендовых зон).
--}}
<div {{ $attributes }}>
    <div class="flex items-center gap-5">
        <x-brand-mark class="h-14 w-16 shrink-0" />
        <span class="w-px self-stretch bg-brand-orange"></span>
        <span class="flex flex-col leading-tight">
            <span class="text-3xl font-extrabold tracking-tight text-ink dark:text-ink">Митров</span>
            <span class="text-sm text-ink-secondary">Цифровые решения</span>
        </span>
    </div>
</div>
