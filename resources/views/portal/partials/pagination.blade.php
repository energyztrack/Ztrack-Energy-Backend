<div x-show="(pagination.{{ $key }}?.total || 0) > 0"
     class="flex flex-wrap items-center justify-between gap-3 bg-white rounded-2xl border border-slate-200 px-4 py-3 text-xs">
    <div class="text-slate-600">
        Page <strong x-text="pagination.{{ $key }}.current_page"></strong>
        of <strong x-text="pagination.{{ $key }}.last_page"></strong>
        (<span x-text="pagination.{{ $key }}.total"></span> total)
    </div>
    <div class="flex items-center gap-2">
        <a :href="buildPageHref('{{ $key }}', Math.max(1, (pagination.{{ $key }}.current_page || 1) - 1))"
           @click.prevent="if ((pagination.{{ $key }}.current_page || 1) > 1) {{ $loader }}(pagination.{{ $key }}.current_page - 1)"
           :class="(pagination.{{ $key }}.current_page || 1) <= 1 ? 'pointer-events-none opacity-40' : 'hover:bg-slate-100'"
           class="inline-flex items-center justify-center min-h-[40px] px-3 py-1.5 rounded-lg border border-slate-200 bg-white font-semibold text-slate-700">
            &larr; Previous
        </a>
        <a :href="buildPageHref('{{ $key }}', Math.min(pagination.{{ $key }}.last_page || 1, (pagination.{{ $key }}.current_page || 1) + 1))"
           @click.prevent="if ((pagination.{{ $key }}.current_page || 1) < (pagination.{{ $key }}.last_page || 1)) {{ $loader }}(pagination.{{ $key }}.current_page + 1)"
           :class="(pagination.{{ $key }}.current_page || 1) >= (pagination.{{ $key }}.last_page || 1) ? 'pointer-events-none opacity-40' : 'hover:bg-slate-100'"
           class="inline-flex items-center justify-center min-h-[40px] px-3 py-1.5 rounded-lg border border-slate-200 bg-white font-semibold text-slate-700">
            Next &rarr;
        </a>
    </div>
</div>
