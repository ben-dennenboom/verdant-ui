@props(['title', 'actions' => null, 'class' => 'v:shadow-sm'])

<div x-data="{
    hasScroll: false,
    isAtEnd: false,
    checkScroll() {
        const tableWrapper = this.$refs.tableWrapper;
        this.hasScroll = tableWrapper.scrollWidth > tableWrapper.clientWidth;
        this.isAtEnd = tableWrapper.scrollLeft + tableWrapper.clientWidth >= tableWrapper.scrollWidth - 5;
    }
}"
     x-init="$nextTick(() => checkScroll()); window.addEventListener('resize', () => checkScroll())"
     class="v:rounded v:bg-surface v:border v:border-gray-200 v:dark:border-gray-700 {{ $class }}">

    <div x-cloak x-show="hasScroll"
         x-transition:enter="v:transition v:ease-out v:duration-300"
         x-transition:enter-start="v:opacity-0"
         x-transition:enter-end="v:opacity-100"
         x-transition:leave="v:transition v:ease-in v:duration-200"
         x-transition:leave-start="v:opacity-100"
         x-transition:leave-end="v:opacity-0"
         :class="isAtEnd ? 'v:text-left' : 'v:text-right'"
         class="v:px-4 v:py-2 v:bg-primary-100 v:dark:bg-primary-100 v:border-b v:border-primary-100 v:dark:border-primary-100 v:text-sm v:text-primary-700 v:dark:text-primary-700">
        <button
            type="button"
            class="v:cursor-pointer"
            :aria-label="isAtEnd ? @js(__('verdant::table.scroll_to_start')) : @js(__('verdant::table.scroll_to_end'))"
            @click="$refs.tableWrapper.scrollTo({ left: isAtEnd ? 0 : $refs.tableWrapper.scrollWidth, behavior: 'smooth' })"
        >
            <i class="fas" :class="isAtEnd ? 'fa-long-arrow-left v:ml-2' : 'fa-long-arrow-right v:mr-2'"></i>
        </button>
    </div>

    <div>
        <div x-ref="tableWrapper"
             @scroll.passive="checkScroll()"
             @scroll.throttle.50ms="$el.scrollLeft > 0 ? $el.classList.add('is-scrolled') : $el.classList.remove('is-scrolled')"
             class="v:overflow-x-auto">
            <table class="v:min-w-full v:divide-y v:divide-gray-200 v:dark:divide-gray-700">
                <thead class="v:bg-surface-muted">
                {{ $header }}
                </thead>
                <tbody class="v:bg-surface v:divide-y v:divide-gray-200 v:dark:divide-gray-700">
                {{ $slot }}
                </tbody>
            </table>
        </div>
    </div>

    @if(isset($pagination))
        <div class="v:px-6 v:py-4 v:border-t v:border-gray-200 v:dark:border-gray-700">
            {{ $pagination }}
        </div>
    @endif
</div>
