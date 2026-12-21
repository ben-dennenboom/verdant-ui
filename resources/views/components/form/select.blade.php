@props(['name', 'label', 'options' => [], 'valueKey' => 'value', 'labelKey' => 'label', 'selected' => null, 'multiple' => false, 'required' => false, 'first_empty' => true, 'disabled' => false, 'placeholder' => null, 'searchUrl' => null, 'selectedLabel' => null, 'selectedLabelExpression' => null, 'creatable' => false, 'resetable' => true])

@php
    $aligned = (bool) config('verdant.ui.aligned_form_controls');
    $cleanName = str_replace(['[]', '[', ']'], ['', '.', ''], $name);
    $fallbackSelected = old($cleanName, $selected);
    $id = uniqid();

    $labels = [];
    if ($labelKey instanceof \Closure) {
        foreach ($options as $option) {
            $labels[$option->{$valueKey}] = $labelKey($option);
        }
    }

    $xModelVar = $attributes->get('x-model');
    $xSearchUrl = $attributes->get('x-search-url');

    if ($searchUrl && $options === [] && filled($fallbackSelected) && ! $multiple) {
        $options = [[$valueKey => $fallbackSelected, $labelKey => $selectedLabel ?? $fallbackSelected]];
    }

    if ($searchUrl && $options === [] && filled($fallbackSelected) && $multiple) {
        $options = collect((array) $fallbackSelected)
            ->map(fn ($value) => [$valueKey => $value, $labelKey => is_array($selectedLabel) ? ($selectedLabel[$value] ?? $value) : $value])
            ->values()
            ->all();
    }
@endphp

<div {{ $attributes->merge(['class' => 'v:mb-4']) }}
     x-data="{
        isOpen: false,
        search: '',
        @if($xModelVar)
        get selected() {
            return {{ $xModelVar }};
        },
        set selected(value) {
            {{ $xModelVar }} = value;
        },
        @else
        selected: @js($multiple ? (is_array($fallbackSelected) ? $fallbackSelected : []) : $fallbackSelected),
        @endif
        options: @js($options),
        @if($xSearchUrl)
        get searchUrl() {
           return {{ $xSearchUrl }};
        },
        @else
        searchUrl: @js($searchUrl),
        @endif
        loading: false,
        searchFailed: false,
        searchController: null,
        knownOptions: {},
        @if($selectedLabelExpression)
        get fallbackLabel() {
            return {{ $selectedLabelExpression }};
        },
        @else
        fallbackLabel: null,
        @endif
        searchTimer: null,
        init() {
            this.options.forEach(option => this.remember(option));
            if (! this.searchUrl) return;
            this.$watch('search', () => {
                clearTimeout(this.searchTimer);
                this.searchTimer = setTimeout(() => this.fetchOptions(), 250);
            });
            this.$watch('isOpen', value => { if (value) this.fetchOptions(); });
        },
        async fetchOptions() {
            this.searchController?.abort();
            const controller = this.searchController = new AbortController();
            this.loading = true;
            this.searchFailed = false;
            try {
                const url = new URL(this.searchUrl, window.location.origin);
                url.searchParams.set('q', this.search);
                const response = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });
                if (! response.ok) throw new Error(`Search request failed with status ${response.status}`);
                const results = await response.json();
                this.options = Array.isArray(results) ? results : (Array.isArray(results?.data) ? results.data : []);
            } catch (error) {
                if (error.name === 'AbortError') return;
                this.searchFailed = true;
                this.options = [];
            } finally {
                if (this.searchController === controller) this.loading = false;
            }
        },
        remember(option) {
            this.knownOptions[String(this.getValue(option))] = option;
        },
        findOption(value) {
            return this.options.find(option => String(this.getValue(option)) === String(value)) ?? this.knownOptions[String(value)] ?? null;
        },
        labels: @js($labels),
        multiple: @js($multiple),
        required: @js($required),
        disabled: @js($disabled),
        name: @js($name),
        getLabel(option) {
            @if($labelKey instanceof \Closure)
                return this.labels[option.{{ $valueKey }}] ?? option.{{ $valueKey }};
            @else
                return option.{{ $labelKey }};
            @endif
        },
        getValue(option) {
            return option.{{ $valueKey }};
        },
        filteredOptions() {
            const term = this.search.trim();
            const options = this.searchUrl
                ? this.options
                : this.options.filter(option => String(this.getLabel(option)).toLowerCase().includes(term.toLowerCase()));
            @if($creatable)
                if (term.length < 1 || this.options.some(option => String(this.getLabel(option)).toLowerCase() === term.toLowerCase())) return options;
                return [{ __new: true, [@js($valueKey)]: term @unless($labelKey instanceof \Closure), [@js($labelKey)]: term @endunless }, ...options];
            @else
                return options;
            @endif
        },
        isSelected(option) {
            return this.multiple
                ? (Array.isArray(this.selected) && this.selected.some(value => String(value) === String(this.getValue(option))))
                : this.selected !== null && this.selected !== undefined && String(this.selected) === String(this.getValue(option));
        },
        toggleOption(option) {
            if (this.disabled) return;
            if (option.__new) {
                const { __new, ...created } = option;
                this.options = [...this.options, created];
                option = created;
            }
            this.remember(option);
            if (this.multiple) {
                if (!Array.isArray(this.selected)) this.selected = [];
                const value = this.getValue(option);
                const index = this.selected.findIndex(selected => String(selected) === String(value));
                if (index === -1) {
                    this.selected = [...this.selected, value];
                } else {
                    this.selected = this.selected.filter((_, i) => i !== index);
                }
            } else {
                this.selected = this.getValue(option);
                this.isOpen = false;
            }
            this.$dispatch('select-change', { name: this.name, value: this.selected, option });
        },
        reset() {
            this.selected = this.multiple ? [] : null;
            this.search = '';
        },
        selectedLabels() {
            if (this.selected === null || this.selected === undefined) return [];
            if (!this.multiple) {
                const option = this.findOption(this.selected);
                if (option) return [this.getLabel(option)];
                return this.fallbackLabel ? [this.fallbackLabel] : (@js($creatable) && this.selected !== '' ? [String(this.selected)] : []);
            }
            return this.selected.map(value => {
                const option = this.findOption(value);
                return option ? this.getLabel(option) : (@js($creatable) ? String(value) : '');
            }).filter(label => label);
        },
        displayedLabels() {
            const labels = this.selectedLabels();
            if (labels.length <= 5) return labels;
            return [...labels.slice(0, 5), @js(__('verdant::form.more', ['count' => '__COUNT__'])).replace('__COUNT__', labels.length - 5)];
        }
    }"
     x-init="$watch('isOpen', value => { if (!value) search = ''; })"
>
    <div class="v:flex v:items-center v:justify-between">
        <label for="{{ $id }}" class="v:block v:font-medium v:text-gray-700 v:dark:text-gray-300">{{ $label }}@if($required)<span class="required_asterisk">*</span>@endif</label>
        @unless($required && config('verdant.ui.hide_reset_on_required_selects') || ! $resetable)
            <button type="button" @click="reset" :disabled="disabled" :class="disabled ? 'v:opacity-40 v:cursor-not-allowed' : ''" class="v:text-red-500 v:text-sm">{{ __('verdant::form.reset') }}</button>
        @endunless
    </div>

    <div class="v:relative v:mt-1 v:group">
        <button type="button"
                @click="if (!disabled) isOpen = !isOpen"
                :disabled="disabled"
                :class="disabled ? 'v:opacity-50 v:cursor-not-allowed v:bg-gray-100 v:dark:bg-gray-700' : ''"
                @class([
                    'v:bg-white v:dark:bg-gray-800 v:relative v:w-full v:text-left v:text-gray-900 v:dark:text-gray-100 v:border v:border-secondary-300 v:dark:border-gray-600 v:group-focus-within:ring-1 v:group-focus-within:ring-secondary-500 v:group-focus-within:border-secondary-500',
                    'v:py-2 v:pl-3 v:pr-10 v:rounded v:text-base v:sm:text-sm v:leading-6 v:sm:leading-5' => $aligned,
                    'v:px-4 v:py-2' => ! $aligned
                ])
                tabindex="0">
            <div x-show="!selectedLabels().length" class="{{ $aligned ? 'v:truncate ' : '' }}v:text-gray-500 v:dark:text-gray-400">
                {{ $placeholder ?? __('verdant::form.nothing_selected') }}
            </div>
            @if($aligned)
                <div x-show="selectedLabels().length && !multiple" class="v:truncate" x-text="selectedLabels()[0]"></div>
            @endif
            <div x-show="selectedLabels().length{{ $aligned ? ' && multiple' : '' }}" class="v:flex v:flex-wrap v:gap-1">
                <template x-for="(label, index) in displayedLabels()" :key="index">
                    <span class="v:inline-flex v:items-center {{ $aligned ? 'v:rounded v:px-1.5' : 'v:px-2 v:py-0.5' }} v:bg-gray-100 v:dark:bg-gray-700 v:text-gray-800 v:dark:text-gray-200"
                          x-text="label"></span>
                </template>
            </div>
            <span class="v:absolute v:inset-y-0 v:right-0 v:flex v:items-center v:pr-2">
                <svg class="v:h-5 v:w-5 v:text-gray-400 v:group-focus-within:text-gray-500 v:group-hover:text-gray-500 v:dark:text-gray-500 v:group-hover:dark:text-gray-400 v:group-focus-within:dark:text-gray-400 v:transition-colors v:duration-200" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd"
                          d="M10 3a1 1 0 01.707.293l3 3a1 1 0 01-1.414 1.414L10 5.414 7.707 7.707a1 1 0 01-1.414-1.414l3-3A1 1 0 0110 3zm-3.707 9.293a1 1 0 011.414 0L10 14.586l2.293-2.293a1 1 0 011.414 1.414l-3 3a1 1 0 01-1.414 0l-3-3a1 1 0 010-1.414z"
                          clip-rule="evenodd"/>
                </svg>
            </span>
        </button>

        <div x-cloak x-show="isOpen" @click.away="isOpen = false"
             @class([
                'v:absolute v:z-10 v:mt-1 v:w-full v:bg-floating v:border v:border-secondary-300 v:dark:border-gray-600 v:shadow',
                'v:rounded' => $aligned
             ])>
            <div class="v:p-2">
                <input type="text" x-model="search" x-ref="searchInput"
                    x-init="$watch('isOpen', value => { if (value) $nextTick(() => $refs.searchInput.focus()); })"
                    @if($creatable) @keydown.enter.prevent="const first = filteredOptions()[0]; if (first?.__new) toggleOption(first)" @endif
                    @class([
                        'v:w-full v:border v:border-secondary-300 v:dark:border-gray-600 v:shadow-sm v:px-3 v:py-2 v:focus:ring-secondary-500 v:focus:border-secondary-500 v:bg-white v:dark:bg-gray-700 v:text-gray-900 v:dark:text-gray-100 v:dark:placeholder-gray-400',
                        'v:rounded' => $aligned
                    ])

                    placeholder="{{ __('verdant::form.search_placeholder') }}">
            </div>

            <ul class="v:max-h-60 v:overflow-auto v:py-1 v:list-none v:scrollbar-thin">
                @if($searchUrl || $xSearchUrl)
                    <li x-show="loading" class="v:flex v:items-center v:gap-2 v:px-4 v:py-2 v:text-sm v:text-gray-500 v:dark:text-gray-400">
                        <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                        <span>{{ __('verdant::form.searching') }}</span>
                    </li>
                    <li x-show="! loading && searchFailed" class="v:px-4 v:py-2 v:text-sm v:text-red-600 v:dark:text-red-400">{{ __('verdant::form.search_failed') }}</li>
                @endif
                @if($searchUrl || $xSearchUrl || $aligned)
                    <li x-show="! loading && ! searchFailed && filteredOptions().length === 0" class="v:px-4 v:py-2 v:text-sm v:text-gray-500 v:dark:text-gray-400">{{ __('verdant::form.no_results') }}</li>
                @endif
                <template x-for="(option, index) in filteredOptions()" :key="index">
                    <li @click="toggleOption(option)"
                        :class="{'v:bg-primary-100 v:dark:bg-primary-500': isSelected(option) }"
                        class="v:group/item v:px-4 v:py-2 v:cursor-pointer v:hover:bg-gray-100 v:dark:hover:bg-gray-700 v:text-gray-900 v:dark:text-gray-100">
                        <span @if($creatable) x-show="! option.__new" @endif x-text="getLabel(option)"></span>
                        @if($creatable)
                            <button x-show="option.__new" type="button" class="v:flex v:items-center v:border v:px-2 v:py-1 v:border-primary-700 v:text-primary-700 v:group-hover/item:bg-primary-700 v:group-hover/item:text-white v:cursor-pointer v:rounded">
                                <span x-text="getLabel(option)"></span>
                                <i class="fa-solid fa-plus v:text-sm v:ml-1" aria-hidden="true"></i>
                            </button>
                        @endif
                    </li>
                </template>
            </ul>
        </div>
    </div>

    <template x-if="multiple">
        <template x-for="value in selected" :key="value">
            <input type="hidden" :name="name" :value="value">
        </template>
    </template>

    <template x-if="!multiple">
        <input type="hidden" :name="name" :value="selected" :required="required">
    </template>

    @error($cleanName)
    <p class="v:mt-2 v:text-red-600">{{ $message }}</p>
    @enderror
</div>
