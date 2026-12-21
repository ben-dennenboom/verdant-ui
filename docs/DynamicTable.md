## Column definitions

Columns can be defined using the fluent `Column` DTO for better IDE support and discoverability:

```php
use Dennenboom\VerdantUI\Tables\Column;
use Dennenboom\VerdantUI\Tables\DynamicTableData;

$columns = [
    Column::make('last_name', 'Last Name')->default()->sortable(),
    Column::make('first_name', 'First Name')->sortable(),
    Column::make('full_name', 'Full Name')
        ->value(static fn (User $user) => $user->first_name . ' ' . $user->last_name)
        ->sortable('last_name'),
    Column::make('is_active', 'Active')
        ->format(static fn (bool $value) => $value ? 'Yes' : 'No'),
    Column::make('roles', 'Roles')
        ->render(static fn ($roles) => view('users.table.roles', compact('roles'))),
];
```

### Column methods

| Method                                     | Description                                                                                                                                       |
| ------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Column::make(string $key, string $label)` | Create a column with key and header label                                                                                                         |
| `->default()`                              | Include in default visible columns when column visibility is enabled; use with `withColumnVisibility($key, null)` to derive defaults from columns |
| `->value(callable)`                        | Computed value: `fn ($model) => mixed` – use when the column is not a model attribute                                                             |
| `->format(callable)`                       | Format value: `fn ($value, $model) => scalar\|array` – can return `['html' => true, 'value' => '...']` for trusted HTML                           |
| `->render(callable)`                       | Custom render: `fn ($value, $model) => Htmlable` – fully app-controlled UI (View, HtmlString, etc.)                                               |
| `->sortable(bool\|string\|callable)`       | `true` = sort by column key; string = DB column for ORDER BY; callable = in-memory sort value `fn ($model) => mixed`                              |
| `->sortValue(callable)`                    | Value used for in-memory sorting when not using DB pagination: `fn ($model) => mixed`                                                             |
| `->sortableQuery(callable)`                | Complex DB sort (joins, raw): `fn ($query, $direction) => void` – applied via `Column::applySort()`                                               |
| `->visibleWhen(callable)`                  | Table-level visibility: `fn ($context) => bool` – pass context as 4th arg to `fromCollection($items, $columns, $actions, $context)`               |
| `->pinned(bool)`                           | Column always visible, even when missing from the visible columns (default `true` when called)                                                    |
| `->width(string)`                          | Column width hint (e.g. `'8rem'`, `'minmax(100px, 1fr)'`, `'max-content'`); content-sized tracks stay aligned across rows                         |
| `->align(string)`                          | Text alignment: `'left'`, `'center'`, or `'right'`                                                                                                |
| `->tooltip(string)`                        | Header tooltip (title attribute)                                                                                                                  |
| `->class(string)`                          | Optional CSS class for the header cell                                                                                                            |

### Built-in renders

Calling `->render()` without a callback returns a `ColumnRenderer` with ready-made renders. Each one returns the `Column`, so you can keep chaining:

```php
Column::make('email', 'E-mail')->sortable()->searchable()->render()->email(),
Column::make('phone', 'Phone')->searchable()->render()->tel()->pinned(),
```

| Method                | Output                                                                         |
| --------------------- | ------------------------------------------------------------------------------ |
| `->render()->email()` | `<a href="mailto:…">` with the stored address as link text; `href` URL-encoded |
| `->render()->tel()`   | `<a href="tel:…">` with the stored number as link text                         |

An empty value shows `verdant.ui.empty_placeholder` as plain text (empty by default, e.g. set it to `'—'`).

The link takes the cell's text colour and is underlined on hover. The views live in `resources/views/components/dynamic-table/renders/`.

Search, sort and export keep using the raw value: renders only change what is shown in the cell.

### Default visible columns from Column::default()

When you use column visibility and pass `null` as the second argument, default visible columns are derived from columns marked with `->default()`:

```php
$table = DynamicTableData::fromCollection($users, $columns, $actions)
    ->withColumnVisibility('users-table', null);  // defaults from Column::default()
```

### Sort key resolution and server-side sort

When a column is computed (e.g. `full_name`) but you want to sort by a real DB column (e.g. `last_name`), use `sortable('last_name')`. For **simple** query building use `Column::resolveSortKey()`. For **complex** sorts (joins, raw SQL) use `sortableQuery()` and `Column::applySort()`:

```php
use Dennenboom\VerdantUI\Tables\Column;
use Dennenboom\VerdantUI\Tables\DynamicTableSort;

$sortableKeys = ['name', 'email', 'created_at'];
$sort = DynamicTableSort::fromRequest($sortableKeys);
foreach ($sort->columns as $col) {
    Column::applySort($col['key'], $columns, $query, $col['direction']);
}
```

**Recommended:** Use `Column::applySort()` in your controller so each column's `sort_key` and `sort_query` are respected. Restrict accepted sort keys with `DynamicTableSort::fromRequest($allowedKeys)` to avoid arbitrary request params. `applySort()` runs the column's `sort_query` callback when present; otherwise it calls `orderBy(resolveSortKey(...), $direction)`.

### Export

Reuse the same column definitions (value + format, no render) to build export-ready rows:

```php
$rows = DynamicTableData::exportFromCollection($items, $columns);
// Optional: include a header row (column_key => label) as the first row
$rowsWithHeaders = DynamicTableData::exportFromCollection($items, $columns, true);
```

Columns with only `render` still export using value/format when present; `format` output is used as-is. If `format` returns `['html' => true, 'value' => '...']`, the export helper strips HTML to plain text.

### Conditional column visibility

Pass a context as the 4th argument to `fromCollection()`; columns with `->visibleWhen(callable)` are included only when the callback returns true for that context:

```php
$table = DynamicTableData::fromCollection($users, $columns, $actions, auth()->user());
// Columns with ->visibleWhen(fn ($user) => $user->isAdmin()) are only included for admin users
```

### Array-based column definitions (backward compatible)

The legacy format still works:

```php
DynamicTableData::fromCollection($users, [
    'name'  => ['label' => 'Name', 'sortable' => true],
    'email' => 'Email',
], $actions);
```

---

## Usage examples

The following patterns show how to build and render the dynamic table in common scenarios. For a full working example combining Column DTOs, actions (route + render), search, filters, column visibility, and sort, see [demo/resources/views/demo/tables.blade.php](demo/resources/views/demo/tables.blade.php).

### 1. Minimal (array only)

No paginator, sort, or filters—just headers and rows:

```php
$headers = [
    ['key' => 'name', 'label' => 'Name'],
    ['key' => 'email', 'label' => 'Email'],
];
$rows = [
    ['name' => 'John', 'email' => 'john@example.com'],
    ['name' => 'Jane', 'email' => 'jane@example.com'],
];
$tableData = DynamicTableData::from($headers, $rows);
```

Blade—pass `data` or use `headers`/`rows` as fallback:

```blade
<x-v-dynamic-table.container :data="$tableData" />
```

### 2. Collection with Column DTOs and actions

Paginated collection, Column definitions, and row actions (route-based buttons and/or custom render):

```php
$users = User::query()->paginate(15);
$columns = [
    Column::make('name', 'Name')->sortable(),
    Column::make('email', 'Email')->sortable(),
];
$table = DynamicTableData::fromCollection(
    $users,
    $columns,
    fn (User $user) => [
        ['label' => 'Edit', 'route' => 'users.edit', 'params' => ['user' => 'id'], 'button' => 'secondary'],
        'render' => fn () => view('users.table.actions', ['user' => $user]),
    ]
);
```

Blade:

```blade
<x-v-dynamic-table.container :data="$table" emptyText="No users found." />
```

### 3. Column visibility

Explicit default visible column keys:

```php
$table->withColumnVisibility('users-table', ['name', 'email', 'created_at']);
```

Defaults from columns marked `->default()` (pass `null` as second argument):

```php
$table->withColumnVisibility('users-table', null);
```

The server decides which columns are visible: pinned columns always, then stored preferences (`columns`, see [Persisting table preferences server-side](#persisting-table-preferences-server-side)), then the defaults. Hidden columns are rendered with `display: none`, so no JavaScript runs at page load.

A columns dropdown in the toolbar lets the user show or hide columns, show all, hide all, or reset to the defaults. Changes apply immediately in the browser and are saved through `saveUrl` when `withPersistentPreferences()` is set (automatic for tables built with `DynamicTableBuilder`); otherwise they last until the next page load. Pinned columns can't be unchecked.

### Column ordering

Let the user reorder columns via a "Change order" button at the bottom of the columns dropdown, which opens a dialog with drag & drop and up/down buttons. Requires `withColumnVisibility()` to also be set. Off by default.

```php
$table
    ->withColumnVisibility('users-table', null)
    ->withColumnOrder();
```

At load the server renders the stored `order` preference. It lists all non-pinned columns, hidden ones included. To keep it short, the end of the list is left out where it already matches the default order, and missing columns are appended in their original order. Saving in the dialog reorders the columns in place and, with `withPersistentPreferences()`, saves the new order through `saveUrl`. Pinned columns (see `->pinned()` / `Column::make()->pinned()`) always stay in their original position.

### 4. Sorting

Attach sort state from the request and (optionally) restrict allowed keys:

```php
$sort = DynamicTableSort::fromRequest(['name', 'email', 'created_at']);
$table->withSorting($sort);
```

Sortable headers are links. Clicking one cycles that column asc → desc → asc and moves it to the end of the sort chain (multi-column sort); a reset link clears all sorting.

Server-side: apply sort in the controller with `Column::applySort()` so `sort_key` and `sort_query` are respected (see [Sort key resolution and server-side sort](#sort-key-resolution-and-server-side-sort)). When not using a paginator, `withSorting($sort)` sorts the current rows in memory.

### Row open URL

Chain `withRowOpenUrl()` after `fromCollection()`, or override `protected static function rowOpenUrl(): ?callable` on a `BaseTable` subclass (`make()` applies it only when that method returns a non-null callback).
The callback receives each row’s source model (or array row) and should return a URL string, or `null`/empty for none. Double-clicking a row opens its URL. Call `withRowOpenOnClick()` to open on a single click instead (ignored with bulk edit, where single click is left free). Each row then also gets a real link behind its content, so it can be reached with Tab and opened with Enter. Mouse clicks on the row go through JS so cell text can still be selected: clicks that end a text selection don't navigate, and ctrl/⌘-click and middle-click open the row in a new tab. Clicks on links, buttons, inputs, the actions cell and the bulk checkbox never open the row. In double-click mode (without bulk edit), a single click highlights the row.
Pass `null` to `withRowOpenUrl()` to disable; reserved keys `_row_key` / `_row_open_url` are removed only if row-open had been applied earlier on the same `DynamicTableData` instance.

If you use `withSorting()` **without** a paginator, call `withRowOpenUrl()` **before** `withSorting()` so row metadata stays aligned when rows are reordered in memory.

```php
$table = DynamicTableData::fromCollection($users, $columns, $actions)
    ->withRowOpenUrl(fn (User $user) => route('users.edit', $user))
    ->withSorting($sort);
```

### 5. Filters

Add filter definitions (Filter DTO only) and apply request params in the controller:

```php
use Dennenboom\VerdantUI\Tables\Filter;

$table->withFilters([
    Filter::make('status', 'Status', 'select')->multiple()->options($statusOptions),
    Filter::make('verified', 'Verified only', 'checkbox'),
    Filter::make('q', 'Keyword', 'text')->placeholder('Search…'),
]);
```

Controller: read the same keys from the request and apply to the query (e.g. `request('status')`, `request('verified')`, `request('q')`). Array-based table data can include a `filters` key with Filter DTO instances instead of using a provider.

### 6. Search

Form-submit search: show the search bar and apply the term in the controller:

```php
$table->withSearchableColumns(['name', 'email']);
// In controller: if ($q = request('search')) { $query->where(...); }
```

API search (dropdown with results from an endpoint while typing, with arrow keys and Enter to open a result):

```php
$table->withSearchApiUrl(route('api.users.search'));
```

The API should return JSON: an array of objects with at least `url` and `label` (or `{data: [...]}` / `{results: [...]}`). Submitting the form still does a normal search.

### 7. Export

Reuse column definitions for CSV/Excel:

```php
$rows = DynamicTableData::exportFromCollection($items, $columns);
$rowsWithHeaders = DynamicTableData::exportFromCollection($items, $columns, true);
```

### 8. BaseTable

Define columns and actions in a dedicated table class:

```php
$tableData = UsersTable::make($users)
    ->withSorting(DynamicTableSort::fromRequest())
    ->withColumnVisibility('users-table', null);
```

Optional context for `Column::visibleWhen()`:

```php
UsersTable::make($users, context: auth()->user());
```

### 9. Conditional column visibility

Pass context as the 4th argument to `fromCollection()`; columns with `->visibleWhen(callable)` are included only when the callback returns true:

```php
$table = DynamicTableData::fromCollection($users, $columns, $actions, auth()->user());
// Column::make('admin_only', 'Admin')->visibleWhen(fn ($user) => $user->isAdmin())
```

### 10. Blade component props

| Prop                    | Description                                                                                                                                                                               |
| ----------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `data`                  | `DynamicTableDataProvider` instance or array with `headers`, `rows`, and optionally `filters`, `column_visibility_key`, `default_visible_columns`, `searchable_columns`, `search_api_url` |
| `headers`               | Fallback array of headers when `data` is not provided                                                                                                                                     |
| `rows`                  | Fallback array of rows when `data` is not provided                                                                                                                                        |
| `class`                 | Optional CSS class on the container                                                                                                                                                       |
| `emptyText`             | Text shown when there are no rows (default: "No data available.")                                                                                                                         |
| `columnVisibilityKey`   | Override the storage key for column visibility (when using array `data`)                                                                                                                  |
| `filterActionsPosition` | Where the filter modal's Cancel / Reset / Apply buttons sit: `bottom` (default) or `top`. Falls back to `config('verdant.ui.filter_actions_position')`                                    |

---

## Dynamic Table – Filter modal

The Dynamic Table can show a **Filter** button that opens a modal (`x-v-modal`, requires Alpine). Filter controls (text, number, date, checkbox, select) are built from a definition array, similar to column headers.

### Providing filters

- **Via data provider**: Implement `filterColumns(): ?array` on your `DynamicTableDataProvider`. Return `null` or an empty array to hide the filter UI. Existing implementors must add this method (e.g. `return null;` if they do not use filters).
- **Via array config**: When passing an array as table data, include a `filters` key with an array of **Filter DTO** instances.

### Filter DTO

Filters are defined using the fluent `Filter` DTO only (same pattern as the Column DTO). Pass Filter instances to `withFilters([...])` or to the array `filters` key:

```php
use Dennenboom\VerdantUI\Tables\Filter;
use Dennenboom\VerdantUI\Tables\DynamicTableData;

$table = DynamicTableData::fromCollection($users, $columns, $actions)
    ->withFilters([
        Filter::make('status', 'Status', 'select')
            ->options([['value' => 'active', 'label' => 'Active'], ['value' => 'archived', 'label' => 'Archived']])
            ->multiple(),
        Filter::make('verified', 'Verified only', 'checkbox')->default(false),
        Filter::make('q', 'Keyword', 'text')->placeholder('Search…'),
    ]);
```

**Filter methods:**

| Method                                                   | Description                                                                                                |
| -------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| `Filter::make(string $key, string $label, string $type)` | Create a filter; `$type` is one of `text`, `number`, `date`, `checkbox`, `select`                          |
| `->options(array\|callable)`                             | For select: array of `['value' => x, 'label' => y]` or `value => label`; callable is invoked at build time |
| `->placeholder(string)`                                  | Placeholder for text/number inputs                                                                         |
| `->default(mixed)`                                       | Default value when no request value                                                                        |
| `->multiple(bool)`                                       | For select: allow multiple values (default `true` when called)                                             |

The form submits via GET to the current URL. Your controller or data provider should read the same parameter names from the request and apply them when building the table data.

### Button position

By default the Cancel / Reset / Apply buttons sit below the filters. With many filters, put them at the top instead. They then share a sticky header with the "Filters" title, so they stay visible while the modal scrolls:

```blade
<x-v-dynamic-table.container :data="$table" filter-actions-position="top" />
```

To change the default for every table, set `'filter_actions_position' => 'top'` under `ui` in `config/verdant.php`. The prop always wins over the config value.

### Usage example

**Controller** – build a reusable query object once, then let `DynamicTableQueryApplier` handle search, filters, and sort:

```php
use Dennenboom\VerdantUI\Tables\Column;
use Dennenboom\VerdantUI\Tables\DynamicTableQuery;
use Dennenboom\VerdantUI\Tables\DynamicTableQueryApplier;
use Dennenboom\VerdantUI\Tables\DynamicTableData;
use Dennenboom\VerdantUI\Tables\Filter;

class UserTableController extends Controller
{
    public function index()
    {
        $columns = [
            Column::make('name', 'Name')->sortable(),
            Column::make('email', 'Email')->sortable(),
            Column::make('status', 'Status')->searchable(),
            Column::make('company', 'Company')
                ->searchableQuery(static function ($query, string $search): void {
                    $query->orWhereHas('company', static function ($companyQuery) use ($search): void {
                        $companyQuery->where('name', 'like', '%' . $search . '%');
                    });
                }),
        ];

        $filters = [
            Filter::make('status', 'Status', 'select')
                ->multiple()
                ->options([
                    ['value' => 'active', 'label' => 'Active'],
                    ['value' => 'inactive', 'label' => 'Inactive'],
                ]),
            Filter::make('verified', 'Verified only', 'checkbox')
                ->applyQuery(static function ($query, bool $checked): void {
                    if ($checked) {
                        $query->whereNotNull('email_verified_at');
                    }
                }),
            Filter::make('company_id', 'Company', 'select')
                ->queryKey('company_id')
                ->options(static fn () => Company::query()->pluck('name', 'id')->all()),
        ];

        $tableQuery = DynamicTableQuery::fromRequest(
            filters: $filters,
            allowedSortKeys: Column::sortableKeys($columns),
            defaultPerPage: 15,
        );

        $query = User::query()->with('company');

        DynamicTableQueryApplier::apply(
            $query,
            $tableQuery,
            columns: $columns,
            filters: $filters,
        );

        $users = $query->paginate($tableQuery->perPage ?? 15)->withQueryString();

        $table = DynamicTableData::fromCollection($users, $columns, fn ($user) => [/* actions */])
            ->withColumnVisibility('users-table')
            ->withFilters($filters)
            ->withSearchableColumns(Column::searchableKeys($columns))
            ->withSorting($tableQuery->sort);

        return view('users.index', ['table' => $table]);
    }
}
```

**Demo project shape** - keep query definitions reusable, but expose them from your app table class rather than from the package `BaseTable` itself:

```php
use App\Models\User;
use App\Tables\UsersTable;
use Dennenboom\VerdantUI\Tables\Column;
use Dennenboom\VerdantUI\Tables\DynamicTableQuery;
use Dennenboom\VerdantUI\Tables\DynamicTableQueryApplier;

public function index()
{
    $columns = UsersTable::queryColumns();
    $filters = UsersTable::queryFilters();

    $tableQuery = DynamicTableQuery::fromRequest(
        filters: $filters,
        allowedSortKeys: Column::sortableKeys($columns),
        defaultPerPage: 15,
    );

    $query = User::query();

    DynamicTableQueryApplier::apply(
        $query,
        $tableQuery,
        columns: $columns,
        filters: $filters,
    );

    $users = $query->paginate($tableQuery->perPage ?? 15)->withQueryString();

    return view('users.index', [
        'table' => UsersTable::make($users)
            ->withFilters($filters)
            ->withSearchableColumns(Column::searchableKeys($columns))
            ->withSorting($tableQuery->sort),
    ]);
}
```

```php
use Dennenboom\VerdantUI\Tables\BaseTable;
use Dennenboom\VerdantUI\Tables\Column;
use Dennenboom\VerdantUI\Tables\Filter;

class UsersTable extends BaseTable
{
    public static function queryColumns(): array
    {
        return [
            Column::make('name', 'Name')->sortable()->searchable(),
            Column::make('email', 'Email')->sortable()->searchable(),
        ];
    }

    public static function queryFilters(): array
    {
        return [
            Filter::make('status', 'Status', 'select')
                ->options([
                    ['value' => 'active', 'label' => 'Active'],
                    ['value' => 'inactive', 'label' => 'Inactive'],
                ]),
        ];
    }

    protected static function columns(): array
    {
        return static::queryColumns();
    }
}
```

**Blade** – pass the provider as `data`:

```blade
<x-v-dynamic-table.container :data="$table" emptyText="No users found." />
```

**Array-based alternative** (no provider): pass `headers`, `rows`, and `filters` (Filter DTO instances) in the view or controller:

```php
use Dennenboom\VerdantUI\Tables\Filter;

return view('users.index', [
    'tableData' => [
        'headers' => [['key' => 'name', 'label' => 'Name'], ['key' => 'email', 'label' => 'Email']],
        'rows'    => $rows,
        'filters' => [
            Filter::make('status', 'Status', 'select')->options($statusOptions),
            Filter::make('q', 'Keyword', 'text')->placeholder('Search…'),
        ],
    ],
]);
```

```blade
<x-v-dynamic-table.container :data="$tableData" />
```

---

## BaseTable

Verdant UI provides an abstract `BaseTable` for defining table columns and actions in a dedicated class. Use it when you want a single place per table (e.g. `UsersTable`, `OrdersTable`).

```php
use Dennenboom\VerdantUI\Tables\BaseTable;
use Dennenboom\VerdantUI\Tables\Column;
use Dennenboom\VerdantUI\Tables\DynamicTableSort;

// In your controller:
$tableData = UsersTable::make($users)->withSorting(DynamicTableSort::fromRequest());
```

**Subclass** – implement `columns()`; override `actions()` when needed. You can use the Column DTO or the legacy array format:

```php
namespace App\Tables;

use App\Models\User;
use Dennenboom\VerdantUI\Tables\BaseTable;
use Dennenboom\VerdantUI\Tables\Column;

class UsersTable extends BaseTable
{
    protected static function columns(): array
    {
        return [
            Column::make('last_name', 'Last Name')->default()->sortable(),
            Column::make('first_name', 'First Name')->sortable(),
            Column::make('is_active', 'Active')
                ->format(static fn (bool $value) => $value ? 'Yes' : 'No'),
            Column::make('roles', 'Roles')
                ->render(static fn ($roles) => view('system.users.table.roles', compact('roles'))),
        ];
    }

    protected static function actions(): ?callable
    {
        return static fn (User $user) => [
            'render' => fn () => view('system.users.table.actions', compact('user')),
        ];
    }

    protected static function rowOpenUrl(): ?callable
    {
        return static fn (User $user) => route('users.edit', $user);
    }
}
```

Legacy array format still works:

```php
protected static function columns(): array
{
    return [
        'last_name' => ['label' => 'Last Name', 'sortable' => true],
        'first_name' => 'First Name',
        'is_active' => ['label' => 'Active', 'format' => fn (bool $v) => $v ? 'Yes' : 'No'],
    ];
}
```

**Optional context** for `Column::visibleWhen()`:

```php
UsersTable::make($users, context: auth()->user());
```

**BaseTable hook methods:**

| Method                     | Description                                                                |
| -------------------------- | -------------------------------------------------------------------------- |
| `columns(): array`         | **(required)** Column DTOs or legacy key => definition array               |
| `actions(): ?callable`     | Row actions; receives each model, returns action array or `render` closure |
| `rowOpenUrl(): ?callable`  | URL opened on row double-click; receives the model, return `null` to skip  |
| `bulkFields(): array`      | `BulkField` instances; non-empty enables the bulk-edit bar                 |
| `bulkActionUrl(): ?string` | POST URL for the bulk-edit form; receives `_ids[]` + each field value      |
| `actionsMaxVisible(): int` | Inline actions before the overflow menu (default `2`)                      |

---

## Bulk edit

When `withBulkEdit()` is called (or `bulkFields()` is overridden in a `BaseTable` subclass), the table gains:

- A **checkbox column** prepended to every row. On devices with a mouse the checkboxes appear on hover, and stay visible once any row is selected.
- **Shift+click** on a row to toggle its checkbox. Selected rows are highlighted.
- A **select-all checkbox** in the header that toggles all rows on the current page (indeterminate when only some are selected).
- A **floating bar** pinned to the bottom of the viewport that appears as soon as a row is selected, with the selected count, the bulk fields, an apply button and a clear (reset) button.

The checkboxes belong to the bulk form through the HTML `form` attribute, so submitting works without JavaScript in the table layout. Select-all comes from `dynamic-table.js`; the selected count is a CSS counter. The form POSTs to `bulkActionUrl` with `_ids[]` (the selected row primary keys) plus the value of each bulk field.

Both the table and the card layout render a checkbox per row (only one is visible per breakpoint). Only the table checkbox carries `name="_ids[]"`, so each id is sent once; `dynamic-table.js` mirrors the card checkbox into it, which means selecting in the card layout needs JavaScript. In a multi-select bulk field, choosing the `_none` option clears the other values and vice versa, and the button shows a summary ("3 statuses" or the none label).

### BulkField DTO

```php
use Dennenboom\VerdantUI\Tables\BulkField;
use Dennenboom\VerdantUI\Tables\DynamicTableData;

$table = DynamicTableData::fromCollection($users, $columns, $actions)
    ->withBulkEdit(
        fields: [
            BulkField::make('status', 'Status', 'select')
                ->options([
                    ['value' => 'active',   'label' => 'Active'],
                    ['value' => 'archived', 'label' => 'Archived'],
                ]),
            BulkField::make('notify', 'Send notification', 'checkbox'),
        ],
        actionUrl: route('users.bulk-update'),
    );
```

**BulkField methods:**

| Method                                                      | Description                                                                                              |
| ----------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- |
| `BulkField::make(string $key, string $label, string $type)` | Create a field; `$type` is one of `text`, `number`, `date`, `checkbox`, `select`                         |
| `->options(array\|callable)`                                | For select: array of `['value' => x, 'label' => y]` or `value => label`; callable resolved at build time |
| `->placeholder(string)`                                     | Placeholder for text/number inputs                                                                       |
| `->multiple(bool)`                                          | For select: allow multiple values; field name becomes `key[]` (default `true` when called)               |

### `DynamicTableData::withBulkEdit()`

```php
$table->withBulkEdit(array $fields, ?string $actionUrl = null): self
```

- `$fields` — array of `BulkField` instances; passing an empty array is a no-op.
- `$actionUrl` — URL that the form POSTs to. Falls back to `request()->url()` when `null`.

### Handling the POST in your controller

```php
Route::post('/users/bulk-update', function (Request $request) {
    $ids    = $request->input('_ids', []);   // array of selected row PKs (strings)
    $status = $request->input('status');      // one of your field keys
    $notify = $request->boolean('notify');

    User::whereIn('id', $ids)->update(['status' => $status]);

    if ($notify) {
        // dispatch notification job…
    }

    return redirect()->back()->with('success', "Updated {$ids} users.");
})->name('users.bulk-update');
```

### Selecting every row

When every row on the page is selected, a banner above the table offers to select all rows of the table, across every page (like Gmail): "All 15 rows on this page are selected. Select all 3061 rows". The bulk bar then shows the total, and with infinite scroll, rows loaded later arrive already checked. Unchecking a row or "Clear selection" leaves that mode.

In that mode the form sends no ids. It posts `_all=1`, with the table's current search, filters and sort in the query string of the bulk URL, so the controller runs the same query as the table:

```php
public function bulkUpdate(Request $request)
{
    $query = User::query();

    if ($request->boolean('_all')) {
        DynamicTableQueryApplier::apply(
            $query,
            DynamicTableQuery::fromRequest($filters, $allowedSortKeys),
            columns: $columns,
            filters: $filters,
        );
    } else {
        $query->whereIn('id', $request->input('_ids', []));
    }

    $query->update(['status' => $request->input('status')]);

    return back();
}
```

The banner needs a paginated table; with `paginate()` it shows the total, with `simplePaginate()` it reads "Select all rows".

### Using bulk edit with BaseTable

Override `bulkFields()` and `bulkActionUrl()` in your table class. `make()` applies them automatically.

```php
use Dennenboom\VerdantUI\Tables\BaseTable;
use Dennenboom\VerdantUI\Tables\BulkField;
use Dennenboom\VerdantUI\Tables\Column;

class UsersTable extends BaseTable
{
    protected static function columns(): array
    {
        return [
            Column::make('last_name', 'Last Name')->default()->sortable(),
            Column::make('email', 'Email')->sortable(),
        ];
    }

    protected static function bulkFields(): array
    {
        return [
            BulkField::make('status', 'Status', 'select')
                ->options([
                    ['value' => 'active',   'label' => 'Active'],
                    ['value' => 'archived', 'label' => 'Archived'],
                ]),
            BulkField::make('delete', 'Delete', 'checkbox'),
        ];
    }

    protected static function bulkActionUrl(): ?string
    {
        return route('users.bulk-update');
    }
}
```

Then in your controller, just call `UsersTable::make($users)` — no extra wiring needed:

```php
$table = UsersTable::make($users)
    ->withSorting($tableQuery->sort)
    ->withColumnVisibility('users-table', null);
```

---

## Persisting table preferences

By default a user's visible columns, column order, search term, sort and active filters are remembered in `localStorage`, per browser. The table is still rendered by Blade first. The container inlines the built `dynamic-table-persist.js` once per page (read from the package's `public/build`, so it needs no publishing and no extra request), and a one-line inline script right after the table hands it the table element, so the stored state is applied before the page is painted:

- When the URL has no `search`, `sort`, `direction` or filter params of its own and the visitor didn't come from the same page, the stored search/sort/filters are appended to the URL with `location.replace()`. Otherwise the current params are saved (`verdant.table.state.<key>`).
- The stored column visibility and order (`verdant.table.columns.<key>`, same `{ visible_columns, column_order }` shape as the server payload) are applied to the server-rendered markup, and the columns dropdown picks them up.

The configuration travels on the table element as `data-v-persist*` attributes.

`<key>` is the table's `withColumnVisibility()` key (the request path for the search/filter state when there is none). Because "coming from the same page" skips the restore, clearing the search or filters sticks without needing `ui.explicit_table_clear`. That check relies on the browser sending the referrer; if your app sends `Referrer-Policy: no-referrer`, enable `ui.explicit_table_clear` so clearing still sticks.

To keep preferences per user instead, use a server-side store as described below; column preferences then come from the server and are not read from `localStorage`.

## Persisting table preferences server-side

By default, a user's visible columns, column order, active filters, search term, and sort are remembered via `localStorage` only — they're per-browser and lost if storage is cleared or the user switches devices. To make preferences follow the user instead, implement `DynamicTablePreferencesStore` and bind it in your app; verdant-ui reads from it to seed defaults and writes to it when the user changes something.

### The contract

```php
namespace Dennenboom\VerdantUI\Contracts;

interface DynamicTablePreferencesStore
{
    /** @return array<string, mixed>|null */
    public function get(string $key): ?array;

    /** @param array<string, mixed> $preferences */
    public function put(string $key, array $preferences): void;
}
```

`$key` only identifies the _table_ (the same string passed to `withColumnVisibility()`) — your implementation is responsible for scoping storage to the current user (e.g. `Auth::id()`), the same way you'd scope a cache or session store. `put()` receives the full preferences array to store each time (already merged with whatever existed); treat it as a replace, not a patch.

A minimal database-backed implementation, mirroring a `user_table_preferences` table keyed by user + table:

```php
use Dennenboom\VerdantUI\Contracts\DynamicTablePreferencesStore;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DatabaseTablePreferencesStore implements DynamicTablePreferencesStore
{
    public function get(string $key): ?array
    {
        $row = DB::table('user_table_preferences')
            ->where('user_id', Auth::id())
            ->where('table_key', $key)
            ->first();

        return $row ? json_decode($row->preferences, true) : null;
    }

    public function put(string $key, array $preferences): void
    {
        DB::table('user_table_preferences')->updateOrInsert(
            ['user_id' => Auth::id(), 'table_key' => $key],
            ['preferences' => json_encode($preferences), 'updated_at' => now()],
        );
    }
}
```

Bind it in a service provider:

```php
$this->app->bind(DynamicTablePreferencesStore::class, DatabaseTablePreferencesStore::class);
```

### Filters, search, and sort

These already round-trip through the server on every request, so no AJAX is needed. `DynamicTableQuery` gained two helpers:

```php
use Dennenboom\VerdantUI\Tables\DynamicTableQuery;

$store = app(DynamicTablePreferencesStore::class);

// Before building the query: if the request has no explicit search/sort/filter
// params of its own, merge in whatever was last saved for this table + user.
DynamicTableQuery::restoreFromStore($store, 'users-table', $filters);

$tableQuery = DynamicTableQuery::fromRequest($filters, $allowedSortKeys, $defaultPerPage);

// After: persist the resolved state, but only if the request actually carried
// explicit params — plain/default page loads don't re-save defaults.
$tableQuery->saveTo($store, 'users-table');
```

`restoreFromStore()` is a no-op once the request already has `search`, `sort`, or any of the given filter keys — explicit params always win over stored ones.

### Column visibility and order

Column visibility and order changes happen entirely client-side (no server round-trip otherwise), so persisting them needs an endpoint. verdant-ui ships the controller; you register the route:

```php
use Dennenboom\VerdantUI\Http\Controllers\TablePreferencesController;

Route::post('/table-preferences/{key}', [TablePreferencesController::class, 'store'])
    ->middleware(['web', 'auth']);
```

Then enable it on the table — call `withPersistentPreferences()` after `withColumnVisibility()` (and `withColumnOrder()`, if used) so it can reuse the same key, passing the store and the URL you just registered:

```php
$table = UsersTable::make($users)
    ->withColumnVisibility('users-table', null)
    ->withColumnOrder()
    ->withPersistentPreferences(
        store: app(DynamicTablePreferencesStore::class),
        saveUrl: route('table-preferences.store', ['key' => 'users-table']),
    );
```

This reads any previously stored `visible_columns`/`column_order` and renders the table with them (column preferences are then not read from or written to `localStorage`), and wires the column picker to `POST` `{ visible_columns: [...], column_order: [...] }` to `saveUrl` whenever the user toggles a column, shows/hides all, resets, or drags columns into a new order.
---

## Toolbar actions

Put your own buttons (export, import…) next to the filter button with the `toolbar` slot:

```blade
<x-v-dynamic-table.container :data="$table">
    <x-slot:toolbar>
        <x-v-button.secondary :href="request()->fullUrlWithQuery(['export' => 'xlsx'])" icon="file-export">Export</x-v-button.secondary>
    </x-slot:toolbar>
</x-v-dynamic-table.container>
```

## Translations and pagination

All table texts go through `__('verdant::table.*')` (English, French and Dutch included, publishable via `lang/vendor/verdant`). Length-aware paginators show page numbers with ellipses and a “from–to of total” summary.

## Infinite scroll

Replace the pagination links with infinite scrolling by calling `withInfiniteScroll()` on a paginated table. The controller does not change: each next page is the same URL with `?page=N`, rendered by the server.

```php
$users = $query->orderBy('id')->paginate(100)->withQueryString();

$table = UsersTable::make($users)
    ->withInfiniteScroll();
```

| Argument           | Default | Description                                                                                        |
| ------------------ | ------- | -------------------------------------------------------------------------------------------------- |
| `threshold`        | `30`    | The next page loads when the row this many rows before the end of the loaded rows comes into view. |
| `maxRenderedPages` | `3`     | Pages kept in the DOM. Pages scrolled far away are swapped for spacers of the same height.         |
| `restoreContext`   | `50`    | Rows loaded around the last row seen when the user comes back to the table.                        |

With 100 rows per page and the defaults, the next 100 rows load once row 70 is in view, and at most 300 rows are in the DOM however far the user scrolls.

- **Coming back:** the row at the top of the view is saved in the browser history and `?page=` in the URL follows the scroll. After opening a row and pressing Back (or reloading), that row is back at the same place, with at least `restoreContext` rows loaded above and below it.
- **Scrolling back up:** removed pages come back from memory without a new request. A link opened at `?page=20` starts at page 20 with a "Load previous rows" button above it.
- **Bulk edit:** the selection survives pages being removed and is still submitted. The header checkbox selects every loaded row, and the banner can then select every row of the table (see [Selecting every row](#selecting-every-row)).
- **Top and end:** two arrow buttons in the footer, on the right, jump to the first row and to the last row (handy when the sort puts the rows you need at the end). They show only when there is somewhere to go; going to the end needs the total, so it is not offered with `simplePaginate()`.
- **Footer:** a sticky footer shows the rows in view ("1–16 of 3061") and the loading state, with a retry button when a page fails to load.
- **Sorting:** sort on a unique column last (for example `orderBy('id')`), otherwise rows with the same value can move between pages and show up twice or not at all.
- `simplePaginate()` works too; the footer then shows no total. Without JavaScript, the table shows previous/next links.

## Form helpers

- `<x-v-form.input>` accepts `hint` (help text under the field) and `revealable` (show/hide button, for passwords).
- `<x-v-form.toggle>` accepts `description` (text under the label) and works with array names such as `permissions[members.view]`.
- `<x-v-form.select>` accepts `search-url` (options fetched from that URL as the user types: `GET url?q=term` returning `[{value, label, ...}]`, see [Select](Select.md)) with `selected-label` for the initial value, and dispatches a `select-change` event (`detail: {name, value, option}`) whenever an option is picked.
- `selected-label-expression` (JavaScript expression) gives the label of the selected value when the option is not loaded, e.g. inside `x-for` rows with remote options.

## Server rendering

The table is fully server-rendered. The only JavaScript is `dynamic-table.js`, loaded when the table has column visibility, bulk edit, row actions, a row open URL, API search or infinite scroll. Hover checkboxes, the selected-row highlight and the selected count are pure CSS (`resources/css/components/dynamic-table.css` and `:has()` utilities); the bulk script marks the table with `data-v-has-selection` to show the floating bulk bar, instead of a `:has()` on the whole table, which made every change inside a large table restyle all of it. The JS powers the columns dropdown and reorder dialog, search autocomplete, the bulk multi-select fields, the bulk select-all and Shift+click, and opening rows on click or double-click:

- Sorting, search, filters and pagination are links and GET forms.
- The filter panel is an `x-v-modal` dialog. It starts hidden and needs Alpine to open; submitting is a normal GET.
- Visible columns and their order are rendered by the server (defaults, or a server-side store's preferences); `dynamic-table-persist.js` applies the `localStorage` preferences right after the table, before paint.
- Row actions show the first `actionsMaxVisible` inline and the rest in a `<details>` menu. Fewer actions are shown inline when the cell is narrow (none under 100px, one under 170px); this is done with CSS container queries on the action cell, so there is no shift after load.
- Bulk edit is a plain POST form.
- The card layout (below the `lg` breakpoint) is a CSS swap.
