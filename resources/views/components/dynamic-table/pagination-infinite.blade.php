<div
    class="v:sticky v:bottom-0 v:z-10 v:flex v:items-center v:justify-between v:gap-3 v:rounded-b v:border-t v:border-gray-200 v:dark:border-gray-700 v:bg-surface v:px-4 v:py-2 v:text-sm v:text-gray-500 v:dark:text-gray-400"
    data-v-infinite-footer
    data-v-text-showing="{{ __('verdant::table.showing_rows') }}"
    data-v-text-showing-range="{{ __('verdant::table.showing_range') }}"
    data-v-text-loading="{{ __('verdant::table.loading_more') }}"
    data-v-text-failed="{{ __('verdant::table.load_failed') }}"
    data-v-text-load-previous="{{ __('verdant::table.load_previous') }}"
>
    <span data-v-infinite-range aria-hidden="true"></span>

    <span class="v:flex v:items-center v:gap-3">
        <span data-v-infinite-status role="status" aria-live="polite"></span>
        <button
            type="button"
            data-v-infinite-retry
            hidden
            class="v:font-medium v:text-primary-600 v:dark:text-primary-400 v:hover:underline"
        >
            {{ __('verdant::table.retry') }}
        </button>

        @php
            $edgeButton = 'v:flex v:size-7 v:items-center v:justify-center v:rounded-full v:border v:border-gray-200 v:dark:border-gray-600 v:text-gray-500 v:dark:text-gray-300 v:transition-colors v:hover:bg-gray-100 v:dark:hover:bg-gray-700 v:hover:text-primary-600 v:focus-visible:outline-none v:focus-visible:ring-2 v:focus-visible:ring-primary-500';
        @endphp

        <span class="v:flex v:items-center v:gap-1.5">
            <button
                type="button"
                data-v-infinite-top
                title="{{ __('verdant::table.back_to_top') }}"
                aria-label="{{ __('verdant::table.back_to_top') }}"
                tabindex="-1"
                class="{{ $edgeButton }}"
            >
                <svg class="v:size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0-6 6m6-6 6 6"/>
                </svg>
            </button>

            <button
                type="button"
                data-v-infinite-end
                title="{{ __('verdant::table.go_to_end') }}"
                aria-label="{{ __('verdant::table.go_to_end') }}"
                tabindex="-1"
                class="{{ $edgeButton }}"
            >
                <svg class="v:size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0 6-6m-6 6-6-6"/>
                </svg>
            </button>
        </span>
    </span>

    <noscript>
        @if ($vm->paginator->previousPageUrl())
            <a href="{{ $vm->paginator->previousPageUrl() }}" rel="prev" class="v:text-primary v:hover:underline">{{ __('verdant::table.previous') }}</a>
        @endif
        @if ($vm->paginator->nextPageUrl())
            <a href="{{ $vm->paginator->nextPageUrl() }}" rel="next" class="v:ml-3 v:text-primary v:hover:underline">{{ __('verdant::table.next') }}</a>
        @endif
    </noscript>
</div>
