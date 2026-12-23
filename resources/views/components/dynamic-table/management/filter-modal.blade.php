@props(['vm', 'modalId', 'actionsPosition' => 'bottom'])

@php
    $filterColumns = $vm->filterColumns ?? [];
    $filterValues = $vm->filterValues ?? [];
    $filterKeys = collect($filterColumns)->pluck('key')->all();
    $currentQuery = request()->except([...$filterKeys, 'page', \Dennenboom\VerdantUI\Tables\DynamicTableQuery::FILTERED_PARAM]);
    $activeCount = collect($filterValues)->filter(function ($v) {
        if (is_array($v)) {
            return count($v) > 0;
        }
        return $v !== null && $v !== '' && $v !== false;
    })->count();
    $hasExplicitFilterInQuery = collect($filterKeys)->contains(fn($key) => request()->query->has($key));
    $currentPath = \Illuminate\Support\Str::before(request()->getRequestUri(), '?');
    $clearUrl = match (true) {
        \Dennenboom\VerdantUI\Tables\DynamicTableQuery::usesExplicitClear() && $activeCount > 0 => $currentPath . '?' . http_build_query([...$currentQuery, ...array_fill_keys($filterKeys, '')]),
        $activeCount > 0 && $hasExplicitFilterInQuery => $currentPath . (count($currentQuery) ? '?' . http_build_query($currentQuery) : ''),
        default => null,
    };
    $formId = $modalId . '-form';
    $actionsOnTop = ($actionsPosition ?? 'bottom') === 'top';
@endphp

<div class="v:shrink-0 v:flex v:items-center v:gap-2" x-data>
    <x-v-button.light
        type="button"
        icon="filter"
        aria-label="{{ __('verdant::table.filter_table') }}"
        aria-haspopup="dialog"
        aria-controls="{{ $modalId }}"
        @click="$dispatch('open-modal', '{{ $modalId }}')"
        class="v:text-sm v:border-gray-500 v:dark:border-gray-600 v:text-gray-700 v:whitespace-nowrap v:dark:text-gray-300 v:hover:bg-gray-200 v:dark:hover:bg-gray-600 v:focus:ring-gray-500"
    >
        @if($activeCount > 0)
            <span class="v:ml-1 v:-my-1 v:align-middle v:inline-flex v:items-center v:justify-center v:min-w-5 v:h-5 v:rounded-full v:bg-primary-100 v:dark:bg-primary-900 v:text-primary-800 v:dark:text-primary-200 v:text-xs">
                {{ $activeCount }}
            </span>
        @endif
    </x-v-button.light>

    @if($clearUrl)
        <a
            href="{{ $clearUrl }}"
            class="v:text-red-500 v:text-sm v:whitespace-nowrap"
        >
            {{ __('verdant::table.clear') }}
        </a>
    @endif

    <template x-teleport="body">
        <x-v-modal :id="$modalId" maxWidth="2xl">
            <form
                id="{{ $formId }}"
                method="GET"
                action="{{ $currentPath }}"
                class="v-form v-auto-filter"
            >
                @if(collect($filterColumns)->whereNotNull('default')->isNotEmpty())
                    <input type="hidden" name="{{ \Dennenboom\VerdantUI\Tables\DynamicTableQuery::FILTERED_PARAM }}" value="1" />
                @endif
                @foreach ($currentQuery as $name => $value)
                    @if (is_array($value))
                        @foreach ($value as $v)
                            <input type="hidden" name="{{ $name }}[]" value="{{ $v }}" />
                        @endforeach
                    @else
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}" />
                    @endif
                @endforeach

                @if ($actionsOnTop)
                    <div class="v:sticky v:top-0 v:z-10 v:-mx-4 v:-mt-4 v:px-4 v:pt-4 v:sm:-mx-6 v:sm:-mt-6 v:sm:px-6 v:sm:pt-6 v:pb-4 v:bg-floating v:rounded-t v:border-b v:border-gray-200 v:dark:border-gray-700 v:flex v:flex-wrap v:items-center v:justify-between v:gap-3">
                        <h3 class="v:text-lg v:font-medium v:leading-6 v:text-gray-900 v:dark:text-gray-100" id="{{ $modalId }}-title">
                            {{ __('verdant::table.filters') }}
                        </h3>

                        @include('verdant::components.dynamic-table.management.filter-modal-actions', [
                            'clearUrl' => $clearUrl,
                            'class' => 'v:flex v:flex-wrap v:gap-2',
                        ])
                    </div>
                @else
                    <h3 class="v:text-lg v:font-medium v:leading-6 v:text-gray-900 v:dark:text-gray-100" id="{{ $modalId }}-title">
                        {{ __('verdant::table.filters') }}
                    </h3>
                @endif

                <div @class(['v:mt-4 v:space-y-4', 'v:mb-4' => ! $actionsOnTop])>
                    @foreach ($filterColumns as $col)
                        @php
                            $key = $col['key'];
                            $label = $col['label'];
                            $type = $col['type'] ?? 'text';
                            $value = $filterValues[$key] ?? null;
                            $placeholder = $col['placeholder'] ?? null;
                            $options = $col['options'] ?? null;
                            $multiple = !empty($col['multiple']);
                            $valueArray = $multiple ? (array) $value : null;
                        @endphp

                        @if ($type === 'checkbox')
                            <input type="hidden" name="{{ $key }}" value="" />
                            <x-v-form.checkbox
                                :name="$key"
                                :label="$label"
                                value="1"
                                :checked="!!$value"
                                :id="$modalId . '-' . $key"
                                class="v:mb-0"
                            />
                        @elseif ($type === 'select')
                            <x-v-form.select
                                :name="$multiple ? $key . '[]' : $key"
                                :label="$label"
                                :options="$options ?? []"
                                :selected="$multiple ? $valueArray : $value"
                                :multiple="$multiple"
                                :first_empty="false"
                            />
                        @else
                            <x-v-form.input
                                :name="$key"
                                :label="$label"
                                :type="$type === 'date' ? 'date' : ($type === 'number' ? 'number' : 'text')"
                                :value="$value"
                                :placeholder="$placeholder"
                                :id="$modalId . '-' . $key"
                                class="v:mb-0"
                            />
                        @endif
                    @endforeach
                </div>

                @unless ($actionsOnTop)
                    @include('verdant::components.dynamic-table.management.filter-modal-actions', [
                        'clearUrl' => $clearUrl,
                        'class' => 'v:mt-5 v:sm:mt-4 v:flex v:justify-between',
                    ])
                @endunless
            </form>
        </x-v-modal>
    </template>
</div>
