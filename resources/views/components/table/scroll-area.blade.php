<div x-data="{ isAtEnd: false }" {{ $attributes->class('v:group/scroll') }}>
    <div
        :class="{ 'v:text-left': isAtEnd, 'v:text-right': !isAtEnd }"
        class="v:text-right v:hidden v:group-data-[v-overflowing]/scroll:block v:px-4 v:py-2 v:bg-primary-100 v:dark:bg-primary-100 v:border-b v:border-primary-100 v:dark:border-primary-100 v:text-sm v:text-primary-700 v:dark:text-primary-700"
    >
        <button
            type="button"
            class="v:cursor-pointer"
            :aria-label="isAtEnd ? @js(__('verdant::table.scroll_to_start')) : @js(__('verdant::table.scroll_to_end'))"
            @click="$refs.scroller.scrollTo({ left: isAtEnd ? 0 : $refs.scroller.scrollWidth, behavior: 'smooth' })"
        >
            <i
                class="fas fa-long-arrow-right v:mr-2"
                :class="{ 'fa-long-arrow-left v:ml-2': isAtEnd, 'fa-long-arrow-right v:mr-2': !isAtEnd }"
            ></i>
        </button>
    </div>

    <div
        x-ref="scroller"
        @scroll.passive="
            isAtEnd = $el.scrollLeft > 0 && $el.scrollLeft + $el.clientWidth >= $el.scrollWidth - 5;
            $el.classList.toggle('is-scrolled', $el.scrollLeft > 0);
        "
        class="v:overflow-x-auto v:rounded-b"
    >
        {{ $slot }}
    </div>
</div>

<script>
    (() => {
        const area = document.currentScript.previousElementSibling;
        const scroller = area.lastElementChild;
        const observer = new ResizeObserver(() => {
            area.toggleAttribute('data-v-overflowing', scroller.scrollWidth > scroller.clientWidth);
        });
        observer.observe(scroller);
        observer.observe(scroller.querySelector('table, [data-v-table-header]'));
    })();
</script>
