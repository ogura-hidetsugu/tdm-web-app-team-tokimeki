<svg viewBox="0 0 36 36" class="w-12 h-12 mb-2 text-brand-blue" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
    @switch($icon)
        @case('canned')
            <ellipse cx="18" cy="10" rx="10" ry="4"/><path d="M8 10v16c0 5 20 5 20 0V10M8 18c0 5 20 5 20 0"/>
            @break
        @case('bottle')
            <path d="M15 5h6v4l4 5v15H11V14l4-5z"/><path d="M11 18h14"/>
            @break
        @case('pump')
            <path d="M18 12V7h-6M11 12h14v17H11z"/><circle cx="18" cy="21" r="3"/>
            @break
        @case('tissue')
            <rect x="6" y="18" width="24" height="12" rx="2"/><path d="M12 18l4-8 4 5 3-3 1 6"/>
            @break
        @case('cosme')
            <ellipse cx="18" cy="12" rx="9" ry="5"/><ellipse cx="18" cy="24" rx="10" ry="5"/>
            @break
        @case('pill')
            <rect x="10" y="8" width="12" height="22" rx="6" transform="rotate(35 16 19)"/><path d="M10 19l10 7"/>
            @break
        @default
            <path d="M7 13l11-5 11 5v14l-11 5L7 27zM7 13l11 5 11-5M18 18v14"/>
    @endswitch
</svg>
