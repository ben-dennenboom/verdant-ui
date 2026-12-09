<?php

namespace Dennenboom\VerdantUI\Tables;

use Dennenboom\VerdantUI\Contracts\DynamicTableDataProvider;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\AbstractPaginator;
use Illuminate\Support\Arr;

final class DynamicTableViewModel
{
    public array $headers;

    public array $rows;

    public array $columnKeys;

    public int $columnCount;

    public bool $usesKeys;

    public ?int $actionsColumnIndex;

    public ?AbstractPaginator $paginator = null;

    public ?DynamicTableSort $sort = null;

    public ?string $columnVisibilityKey = null;

    public ?array $defaultVisibleColumns = null;

    public ?array $searchableColumns = null;

    public string $searchTerm = '';

    public ?string $searchApiUrl = null;

    /** @var array<int, array<string, mixed>>|null */
    public ?array $filterColumns = null;

    /** @var array<string, mixed>|null */
    public ?array $filterValues = null;

    /** Number of actions to show inline before overflow dropdown. Null = use default (2). */
    public ?int $actionsMaxVisible = null;

    public bool $rowInteractionEnabled = false;

    public bool $openRowOnClick = false;

    /** @var array<int, array<string, mixed>>|null */
    public ?array $bulkFields = null;

    public ?string $bulkActionUrl = null;

    public bool $hasBulkEdit = false;

    public bool $columnOrderEnabled = false;

    public ?string $preferencesSaveUrl = null;

    /** @var array<string>|null */
    public ?array $defaultColumnOrder = null;

    /** @var array<string>|null */
    public ?array $storedVisibleColumns = null;

    /** @var array{threshold: int, max_rendered_pages: int, restore_context: int}|null */
    public ?array $infiniteScroll = null;

    /** @var array<int, string> Primary keys of all visible rows, for select-all. */
    public array $allRowKeys = [];

    /**
     * grid-template-columns value derived from header width hints (fixed widths + minmax(max-content,1fr) for the rest).
     */
    public string $gridTemplateColumns = '';

    /**
     * Parallel to headers / columnKeys: CSS length for fixed tracks, null for flexible columns.
     *
     * @var array<int, string|null>
     */
    public array $columnGridWidths = [];

    public const ACTIONS_KEY = 'actions';

    public const DEFAULT_TRACK = 'minmax(max-content, 1fr)';

    private function __construct() {}

    public static function from(
        DynamicTableDataProvider|array|null $data,
        array $fallbackHeaders = [],
        array $fallbackRows = []
    ): self {
        $vm = new self;

        [$headers, $rows] = self::resolveSource($data, $fallbackHeaders, $fallbackRows);

        $vm->headers = self::normalizeHeaders($headers, $rows);
        $vm->columnKeys = self::extractColumnKeys($vm->headers);
        $vm->usesKeys = in_array(true, array_map(fn ($k) => ! is_null($k), $vm->columnKeys), true);

        $idx = array_search(self::ACTIONS_KEY, $vm->columnKeys, true);
        $vm->actionsColumnIndex = $idx !== false ? $idx : null;

        $vm->rows = self::normalizeRows($rows, $vm);
        $vm->columnCount = count($vm->headers);
        $vm->allRowKeys = array_values(array_filter(array_map(fn ($r) => $r->rowKey, $vm->rows)));
        $vm->columnGridWidths = self::extractColumnGridWidths($vm->headers);
        $vm->gridTemplateColumns = self::buildGridTemplateColumnsFromWidths($vm->columnGridWidths);

        if ($data instanceof DynamicTableDataProvider && ! is_null($data->sort())) {
            $vm->sort = $data->sort();
        }

        if ($data instanceof DynamicTableDataProvider) {
            $vm->paginator = $data->paginator();

            $visibilityKey = $data->columnVisibilityKey();
            if (! is_null($visibilityKey)) {
                $vm->columnVisibilityKey = $visibilityKey;
            }

            $defaultVisible = $data->defaultVisibleColumns();
            if (! is_null($defaultVisible)) {
                $vm->defaultVisibleColumns = $defaultVisible;
            }

            $searchable = $data->searchableColumns();
            if (! is_null($searchable)) {
                $vm->searchableColumns = $searchable;
            }

            $apiUrl = $data->searchApiUrl();
            if (! is_null($apiUrl)) {
                $vm->searchApiUrl = $apiUrl;
            }

            $filterCols = $data->filterColumns();
            if (! is_null($filterCols) && $filterCols !== []) {
                $vm->filterColumns = self::normalizeFilterColumns($filterCols);
            }

            $maxVisible = $data->actionsMaxVisible();
            if (! is_null($maxVisible)) {
                $vm->actionsMaxVisible = $maxVisible;
            }

            $vm->rowInteractionEnabled = $data->rowInteractionEnabled();
            $vm->openRowOnClick = $data->openRowOnClick();

            $bulkFields = $data->bulkFields();
            if (! empty($bulkFields)) {
                $vm->bulkFields = self::normalizeBulkFields($bulkFields);
                $vm->bulkActionUrl = $data->bulkActionUrl();
                $vm->hasBulkEdit = true;
            }

            $vm->columnOrderEnabled = $data->columnOrderEnabled();
            $vm->preferencesSaveUrl = $data->preferencesSaveUrl();
            $vm->defaultColumnOrder = $data->defaultColumnOrder();
            $vm->storedVisibleColumns = $data->storedVisibleColumns();

            if ($data instanceof DynamicTableData) {
                $vm->infiniteScroll = $data->infiniteScroll();
            }
        }

        if (is_array($data)) {
            if (isset($data['column_visibility_key'])) {
                $vm->columnVisibilityKey = $data['column_visibility_key'];
            }
            if (isset($data['default_visible_columns'])) {
                $vm->defaultVisibleColumns = $data['default_visible_columns'];
            }
            if (isset($data['searchable_columns'])) {
                $vm->searchableColumns = $data['searchable_columns'];
            }
            if (isset($data['search_api_url'])) {
                $vm->searchApiUrl = $data['search_api_url'];
            }
            if (isset($data['filters']) && is_array($data['filters']) && $data['filters'] !== []) {
                $vm->filterColumns = self::normalizeFilterColumns($data['filters']);
            }
            if (isset($data['actions_max_visible']) && is_int($data['actions_max_visible'])) {
                $vm->actionsMaxVisible = $data['actions_max_visible'];
            }
            if (isset($data['bulk_fields']) && is_array($data['bulk_fields']) && $data['bulk_fields'] !== []) {
                $vm->bulkFields = self::normalizeBulkFields($data['bulk_fields']);
                $vm->bulkActionUrl = $data['bulk_action_url'] ?? null;
                $vm->hasBulkEdit = true;
            }
            if (isset($data['column_order_enabled'])) {
                $vm->columnOrderEnabled = (bool) $data['column_order_enabled'];
            }
            if (isset($data['preferences_save_url'])) {
                $vm->preferencesSaveUrl = $data['preferences_save_url'];
            }
            if (isset($data['default_column_order'])) {
                $vm->defaultColumnOrder = $data['default_column_order'];
            }
            if (isset($data['stored_visible_columns'])) {
                $vm->storedVisibleColumns = $data['stored_visible_columns'];
            }
        }

        $vm->filterValues = $vm->filterColumns !== null
            ? self::resolveFilterValues($vm->filterColumns)
            : null;

        $vm->searchTerm = (string) (is_array($data) && isset($data['search_term'])
            ? $data['search_term']
            : request('search', ''));

        return $vm;
    }

    private static function resolveSource(
        DynamicTableDataProvider|array|null $data,
        array $headers,
        array $rows
    ): array {
        if ($data instanceof DynamicTableDataProvider) {
            return [$data->headers(), $data->rows()];
        }

        if (is_array($data)) {
            return [$data['headers'] ?? $headers, $data['rows'] ?? $rows];
        }

        return [$headers, $rows];
    }

    private static function normalizeHeaders(array $headers, array $rows): array
    {
        $normalized = [];

        foreach ($headers as $header) {
            $normalized[] = is_array($header)
                ? $header
                : ['label' => $header, 'key' => null];
        }

        if (self::rowsContainActions($rows)
            && ! collect($normalized)->contains(fn ($h) => ($h['key'] ?? null) === self::ACTIONS_KEY)
        ) {
            $normalized[] = [
                'label' => __('verdant::table.actions'),
                'key' => self::ACTIONS_KEY,
                'align' => 'center',
                'sortable' => false,
                'width' => 'minmax(5rem, 0.4fr)',
            ];
        }

        return $normalized;
    }

    private static function extractColumnKeys(array $headers): array
    {
        return array_map(fn ($h) => $h['key'] ?? null, $headers);
    }

    private static function rowsContainActions(array $rows): bool
    {
        foreach ($rows as $row) {
            if (is_array($row) && (! empty($row[self::ACTIONS_KEY]) || isset($row['actions_render']))) {
                return true;
            }
        }

        return false;
    }

    private static function normalizeRows(array $rows, self $vm): array
    {
        return array_map(function ($row) use ($vm) {
            return new DynamicTableRow($row, $vm);
        }, $rows);
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<int, array<string, mixed>>
     */
    private static function normalizeBulkFields(array $fields): array
    {
        $normalized = [];
        foreach ($fields as $field) {
            if (! is_array($field) || empty($field['key']) || empty($field['label']) || empty($field['type'])) {
                continue;
            }
            $item = [
                'key' => (string) $field['key'],
                'label' => (string) $field['label'],
                'type' => (string) $field['type'],
                'placeholder' => $field['placeholder'] ?? null,
                'multiple' => ! empty($field['multiple']),
            ];
            if (($field['type'] ?? '') === 'select' && isset($field['options']) && is_array($field['options'])) {
                $item['options'] = self::normalizeSelectOptions($field['options']);
            } else {
                $item['options'] = null;
            }
            $normalized[] = $item;
        }

        return $normalized;
    }

    /**
     * @param  array<Filter>  $filters
     * @return array<int, array<string, mixed>>
     */
    private static function normalizeFilterColumns(array $filters): array
    {
        $normalized = [];
        foreach ($filters as $filter) {
            if ($filter instanceof Filter) {
                $filter = $filter->toDefinition();
            }
            if (! is_array($filter) || empty($filter['key']) || empty($filter['label']) || empty($filter['type'])) {
                continue;
            }
            $item = [
                'key' => (string) $filter['key'],
                'label' => (string) $filter['label'],
                'type' => (string) $filter['type'],
                'placeholder' => $filter['placeholder'] ?? null,
                'default' => $filter['default'] ?? null,
                'multiple' => ! empty($filter['multiple']),
            ];
            if (($filter['type'] ?? '') === 'select' && isset($filter['options']) && is_array($filter['options'])) {
                $item['options'] = self::normalizeSelectOptions($filter['options']);
            } else {
                $item['options'] = null;
            }
            $normalized[] = $item;
        }

        return $normalized;
    }

    /**
     * @param  array<int|string, mixed>  $options
     * @return array<int, array{value: string|int|float, label: string}>
     */
    private static function normalizeSelectOptions(array $options): array
    {
        $out = [];
        foreach ($options as $value => $label) {
            if (is_array($label) && isset($label['value'], $label['label'])) {
                $out[] = ['value' => $label['value'], 'label' => (string) $label['label']];
            } elseif (is_int($value)) {
                $out[] = ['value' => $label, 'label' => (string) $label];
            } else {
                $out[] = ['value' => $value, 'label' => (string) $label];
            }
        }

        return $out;
    }

    /**
     * @param  array<int, array<string, mixed>>  $filterColumns
     * @return array<string, mixed>
     */
    private static function resolveFilterValues(array $filterColumns): array
    {
        $values = [];
        foreach ($filterColumns as $col) {
            $key = $col['key'] ?? null;
            if ($key === null) {
                continue;
            }
            $default = $col['default'] ?? null;
            if (! empty($col['multiple'])) {
                $values[$key] = request()->has($key) ? (array) request($key) : (is_array($default) ? $default : []);
            } else {
                $values[$key] = request($key, $default);
            }
        }

        return $values;
    }

    /**
     * Resolve the column key for a given index (used for visibility and grid alignment).
     */
    public function columnKeyForIndex(int $index): string
    {
        $key = $this->columnKeys[$index] ?? null;

        return ! is_null($key) ? (string) $key : 'col-'.$index;
    }

    /**
     * @param  array<int, array<string, mixed>|string>  $headers
     * @return array<int, string|null>
     */
    private static function extractColumnGridWidths(array $headers): array
    {
        $widths = [];
        foreach ($headers as $header) {
            if (is_array($header) && ! empty($header['width'])) {
                $widths[] = (string) $header['width'];
            } else {
                $widths[] = null;
            }
        }

        return $widths;
    }

    /**
     * @param  array<int, string|null>  $widths
     */
    private static function buildGridTemplateColumnsFromWidths(array $widths): string
    {
        if ($widths === []) {
            return '';
        }

        $parts = [];
        foreach ($widths as $w) {
            $parts[] = ($w !== null && $w !== '') ? $w : self::DEFAULT_TRACK;
        }

        return implode(' ', $parts);
    }

    /**
     * @return array<int, string>
     */
    public function pinnedColumnKeys(): array
    {
        $pinned = [];
        $hasExplicit = false;

        foreach ($this->headers as $i => $header) {
            if (is_array($header) && array_key_exists('pinned', $header)) {
                $hasExplicit = true;
                if ($header['pinned']) {
                    $pinned[] = $this->columnKeyForIndex($i);
                }
            }
        }

        return $hasExplicit ? $pinned : [self::ACTIONS_KEY];
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function alignClasses(int $index): array
    {
        return match ($this->headers[$index]['align'] ?? '') {
            'center' => ['v:text-center', 'v:justify-center'],
            'right' => ['v:text-right', 'v:justify-end'],
            default => ['v:text-left', 'v:justify-start'],
        };
    }

    public function isColumnVisible(int $index): bool
    {
        if (is_null($this->columnVisibilityKey)) {
            return true;
        }

        $key = $this->columnKeyForIndex($index);
        $visibleKeys = $this->storedVisibleColumns ?? $this->defaultVisibleColumns;

        return in_array($key, $this->pinnedColumnKeys(), true)
            || is_null($visibleKeys)
            || in_array($key, $visibleKeys, true);
    }

    public function isColumnDefaultVisible(int $index): bool
    {
        $key = $this->columnKeyForIndex($index);

        return in_array($key, $this->pinnedColumnKeys(), true)
            || is_null($this->defaultVisibleColumns)
            || in_array($key, $this->defaultVisibleColumns, true);
    }

    /**
     * @return array<int, int>
     */
    public function orderedColumnIndexes(): array
    {
        $indexes = array_keys($this->headers);

        if (is_null($this->columnVisibilityKey) || ! $this->columnOrderEnabled || empty($this->defaultColumnOrder)) {
            return $indexes;
        }

        $pinned = $this->pinnedColumnKeys();
        $byKey = [];
        foreach ($indexes as $i) {
            if (! in_array($this->columnKeyForIndex($i), $pinned, true)) {
                $byKey[$this->columnKeyForIndex($i)] = $i;
            }
        }

        $queue = [];
        foreach ($this->defaultColumnOrder as $key) {
            if (isset($byKey[$key])) {
                $queue[] = $byKey[$key];
                unset($byKey[$key]);
            }
        }
        $queue = [...$queue, ...array_values($byKey)];

        return array_map(
            function ($i) use ($pinned, &$queue) {
                return in_array($this->columnKeyForIndex($i), $pinned, true) ? $i : array_shift($queue);
            },
            $indexes
        );
    }

    /**
     * @return array<int, int>
     */
    public function visibleColumnIndexes(): array
    {
        return array_values(array_filter($this->orderedColumnIndexes(), fn ($i) => $this->isColumnVisible($i)));
    }

    /**
     * @return array<int, array{index: int, key: string, label: string, pinned: bool, width: string|null, visible: bool, defaultVisible: bool}>
     */
    public function columnPickerColumns(): array
    {
        $pinned = $this->pinnedColumnKeys();

        return array_map(fn ($i) => [
            'index' => $i,
            'key' => $this->columnKeyForIndex($i),
            'label' => $this->headerLabel($i),
            'pinned' => in_array($this->columnKeyForIndex($i), $pinned, true),
            'width' => ($this->columnGridWidths[$i] ?? null) ?: self::DEFAULT_TRACK,
            'visible' => $this->isColumnVisible($i),
            'defaultVisible' => $this->isColumnDefaultVisible($i),
        ], $this->orderedColumnIndexes());
    }

    public function visibleGridTemplateColumns(): string
    {
        $widths = array_map(fn ($i) => $this->columnGridWidths[$i] ?? null, $this->visibleColumnIndexes());

        return self::buildGridTemplateColumnsFromWidths($widths) ?: self::DEFAULT_TRACK;
    }

    /**
     * @return array<string, string|int|null>
     */
    public function infiniteScrollAttributes(): array
    {
        $paginator = $this->paginator;

        if (! $this->infiniteScroll || ! $paginator) {
            return [];
        }

        $isLengthAware = $paginator instanceof LengthAwarePaginator;

        return [
            'data-v-infinite' => '',
            'data-v-infinite-url' => $paginator->url(1),
            'data-v-infinite-page-name' => $paginator->getPageName(),
            'data-v-infinite-page' => $paginator->currentPage(),
            'data-v-infinite-per-page' => $paginator->perPage(),
            'data-v-infinite-has-more' => $paginator->hasMorePages() ? '1' : '0',
            'data-v-infinite-total' => $isLengthAware ? $paginator->total() : null,
            'data-v-infinite-threshold' => $this->infiniteScroll['threshold'],
            'data-v-infinite-max-pages' => $this->infiniteScroll['max_rendered_pages'],
            'data-v-infinite-restore' => $this->infiniteScroll['restore_context'],
        ];
    }

    public function rowOpenTrigger(): ?string
    {
        if (! $this->rowInteractionEnabled) {
            return null;
        }

        return $this->openRowOnClick && ! $this->hasBulkEdit ? 'click' : 'dblclick';
    }

    public function sortUrl(string $key): string
    {
        $sort = $this->sort ?? new DynamicTableSort([]);

        return $this->urlWithSort($sort->cycle($key));
    }

    public function resetSortUrl(): ?string
    {
        return empty($this->sort?->columns) ? null : $this->urlWithSort([]);
    }

    /**
     * @param  array<int, array{key: string, direction: string}>  $columns
     */
    private function urlWithSort(array $columns): string
    {
        $sortQuery = DynamicTableSort::queryFor($columns);

        if ($sortQuery === [] && DynamicTableQuery::usesExplicitClear()) {
            $sortQuery = ['sort' => ''];
        }

        $query = array_merge(
            Arr::except(request()->query(), ['sort', 'direction', 'page']),
            $sortQuery
        );

        return request()->url().($query ? '?'.Arr::query($query) : '');
    }

    /**
     * Resolve the header label for a given column index.
     */
    public function headerLabel(int $index): string
    {
        $header = $this->headers[$index] ?? null;

        if (is_null($header)) {
            return (string) $index;
        }

        return is_array($header)
            ? (string) ($header['label'] ?? $index)
            : (string) $header;
    }
}
