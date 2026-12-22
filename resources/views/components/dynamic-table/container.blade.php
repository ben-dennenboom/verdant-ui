@props([
    'data' => null,
    'headers' => [],
    'rows' => [],
    'class' => '',
    'emptyText' => null,
    'columnVisibilityKey' => null,
    'filterActionsPosition' => null,
])

@php
    $emptyText ??= __('verdant::table.empty');
    $vm = \Dennenboom\VerdantUI\Tables\DynamicTableViewModel::from(
        $data,
        $headers,
        $rows
    );
    $vm->columnVisibilityKey = $columnVisibilityKey ?? $vm->columnVisibilityKey;
    $showSearch = !empty($vm->searchableColumns);
    $showFilter = !empty($vm->filterColumns);
    $filterActionsPosition = $filterActionsPosition ?? config('verdant.ui.filter_actions_position', 'bottom');
    $filterActionsPosition = in_array($filterActionsPosition, ['top', 'bottom'], true) ? $filterActionsPosition : 'bottom';
    $hasToolbarActions = isset($toolbar) && trim((string) $toolbar) !== '';
    $showColumnPicker = !is_null($vm->columnVisibilityKey);
    $showToolbar = $showSearch || $showFilter || $hasToolbarActions || $showColumnPicker;
    $bulkFormId = $vm->hasBulkEdit ? 'v-bulk-' . ($vm->columnVisibilityKey ? preg_replace('/[^a-zA-Z0-9_-]/', '-', $vm->columnVisibilityKey) : uniqid()) : null;
    $persistKey = $vm->columnVisibilityKey ?? (trim(request()->path(), '/') ?: 'root');
    $persistFilters = collect($vm->filterColumns ?? [])
        ->map(fn ($f) => ['key' => $f['key'], 'multiple' => !empty($f['multiple'])])
        ->values()
        ->all();
    $persistColumns = $showColumnPicker && $vm->preferencesSaveUrl === null;
    $bulkPrefix = $vm->hasBulkEdit ? '3rem ' : '';
    $infiniteAttributes = new \Illuminate\View\ComponentAttributeBag($vm->infiniteScrollAttributes());
    $showSelectBanner = $vm->hasBulkEdit && $vm->paginator?->hasPages();
    $selectTotal = $vm->paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator ? $vm->paginator->total() : null;
@endphp

@once
    <script>{!! \Dennenboom\VerdantUI\VerdantUI::inlineAsset('js/dynamic-table-persist.js') !!}</script>
@endonce

<div
    class="v:rounded v:bg-surface v:border v:border-gray-200 v:dark:border-gray-700 {{ $class }}"
    data-v-table
    data-v-persist="{{ $persistKey }}"
    data-v-persist-filters="{{ json_encode($persistFilters) }}"
    @if($showColumnPicker) data-v-columns="{{ json_encode($vm->columnPickerColumns()) }}" @endif
    @if($persistColumns) data-v-persist-columns @endif
    @if($persistColumns && $vm->columnOrderEnabled) data-v-persist-order @endif
    @if($bulkFormId) data-v-bulk-form="{{ $bulkFormId }}" @endif
    {{ $infiniteAttributes }}
>
    @if($showToolbar)
        <div class="v:flex v:flex-col v:md:flex-row v:items-stretch v:md:items-center v:justify-end v:gap-3 v:px-4 v:py-3 v:border-b v:border-gray-200 v:dark:border-gray-700">
            @if($showSearch)
                <div class="v:w-full v:md:flex-1 v:md:min-w-0">
                    @include('verdant::components.dynamic-table.management.search-bar', [
                        'searchTerm' => $vm->searchTerm,
                        'paramName' => 'search',
                        'placeholder' => __('verdant::table.search_placeholder'),
                        'searchApiUrl' => $vm->searchApiUrl,
                    ])
                </div>
            @endif

            @if($showFilter || $hasToolbarActions || $showColumnPicker)
                <div class="v:flex v:items-center v:gap-2 v:shrink-0">
                    @if($hasToolbarActions)
                        {{ $toolbar }}
                    @endif
                    @if($showFilter)
                        @include('verdant::components.dynamic-table.management.filter-modal', [
                            'vm' => $vm,
                            'modalId' => 'v:dynamic-table-filter-' . ($vm->columnVisibilityKey ?? 'default'),
                            'actionsPosition' => $filterActionsPosition,
                        ])
                    @endif
                    @if($showColumnPicker)
                        @include('verdant::components.dynamic-table.management.column-picker', [
                            'vm' => $vm,
                            'hasFilter' => $showFilter,
                        ])
                    @endif
                </div>
            @endif
        </div>
    @endif


    @if($showSelectBanner)
        @php
            $bannerButton = 'v:rounded-md v:px-2 v:py-0.5 v:font-medium v:text-primary-700 v:dark:text-primary-300 v:transition-colors v:hover:bg-primary-100 v:dark:hover:bg-primary-900/40 v:focus-visible:outline-none v:focus-visible:ring-2 v:focus-visible:ring-primary-500';
        @endphp
        <div
            class="v:flex v:flex-wrap v:items-center v:justify-center v:gap-x-2 v:gap-y-1 v:border-b v:border-gray-200 v:dark:border-gray-700 v:bg-primary-50 v:dark:bg-primary-900/20 v:px-4 v:py-1.5 v:text-sm v:text-gray-700 v:dark:text-gray-200"
            data-v-select-banner
            @if($selectTotal !== null) data-v-total="{{ $selectTotal }}" @endif
            data-v-text-page="{{ $vm->infiniteScroll ? __('verdant::table.all_loaded_selected') : __('verdant::table.all_on_page_selected') }}"
            data-v-text-everything="{{ $selectTotal === null ? __('verdant::table.all_selected_unknown') : __('verdant::table.all_selected') }}"
            data-v-text-select-everything="{{ $selectTotal === null ? __('verdant::table.select_everything_unknown') : __('verdant::table.select_everything') }}"
            hidden
        >
            <span data-v-select-banner-text></span>
            <button type="button" class="{{ $bannerButton }}" data-v-select-everything></button>
            <button type="button" class="{{ $bannerButton }}" data-v-select-clear hidden>
                {{ __('verdant::table.clear_selection') }}
            </button>
        </div>
    @endif

    <div
        x-data="{
            hasScroll: false,
            isAtEnd: false,
            checkScroll() {
                const scroller = this.$refs.scroller;
                this.hasScroll = scroller.scrollWidth > scroller.clientWidth;
                this.isAtEnd = scroller.scrollLeft + scroller.clientWidth >= scroller.scrollWidth - 5;
            }
        }"
        x-init="
            const observer = new ResizeObserver(() => checkScroll());
            observer.observe($refs.scroller);
            observer.observe($refs.scroller.querySelector('[data-v-table-header]'));
        "
        class="v:hidden v:lg:block"
    >
        <div
            x-cloak
            x-show="hasScroll"
            :class="isAtEnd ? 'v:text-left' : 'v:text-right'"
            class="v:px-4 v:py-2 v:bg-primary-100 v:dark:bg-primary-100 v:border-b v:border-primary-100 v:dark:border-primary-100 v:text-sm v:text-primary-700 v:dark:text-primary-700"
        >
            <button
                type="button"
                class="v:cursor-pointer"
                :aria-label="isAtEnd ? @js(__('verdant::table.scroll_to_start')) : @js(__('verdant::table.scroll_to_end'))"
                @click="$refs.scroller.scrollTo({ left: isAtEnd ? 0 : $refs.scroller.scrollWidth, behavior: 'smooth' })"
            >
                <i class="fas" :class="isAtEnd ? 'fa-long-arrow-left v:ml-2' : 'fa-long-arrow-right v:mr-2'"></i>
            </button>
        </div>

        <div x-ref="scroller" @scroll.passive="checkScroll()" class="v:overflow-x-auto v:rounded-b">
            <div
                class="v:grid v:min-w-full"
                data-v-grid="{{ $bulkPrefix }}"
                data-v-body="grid"
                data-v-default-track="{{ \Dennenboom\VerdantUI\Tables\DynamicTableViewModel::DEFAULT_TRACK }}"
                style="grid-template-columns: {{ $bulkPrefix }}{{ $vm->visibleGridTemplateColumns() }};"
            >
                @include('verdant::components.dynamic-table.header')
                @include('verdant::components.dynamic-table.body-table', [
                    'emptyText' => $emptyText,
                    'bulkFormId' => $bulkFormId,
                ])
            </div>
        </div>
    </div>

    <div class="v:block v:lg:hidden v:p-4" data-v-body="cards">
        @include('verdant::components.dynamic-table.body-cards', [
            'emptyText' => $emptyText,
            'bulkFormId' => $bulkFormId,
        ])
    </div>

    @include('verdant::components.dynamic-table.pagination')
</div>

<script>window.verdantTablePersist?.(document.currentScript.previousElementSibling)</script>

@if($vm->hasBulkEdit)
    @include('verdant::components.dynamic-table.bulk-bar', ['vm' => $vm, 'bulkFormId' => $bulkFormId])
@endif

@if($showColumnPicker || $vm->hasBulkEdit || $vm->rowOpenTrigger() || ($showSearch && $vm->searchApiUrl) || $vm->infiniteScroll)
    @once
        <script src="{{ asset('vendor/verdant/js/dynamic-table.js') }}" type="module"></script>
    @endonce
@endif
