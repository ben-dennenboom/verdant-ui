@props(['title', 'actions' => null, 'class' => 'v:shadow-sm'])

<div class="v:rounded v:bg-surface v:border v:border-gray-200 v:dark:border-gray-700 {{ $class }}">
    <x-v-table.scroll-area>
        <table class="v:min-w-full v:divide-y v:divide-gray-200 v:dark:divide-gray-700">
            <thead class="v:bg-surface-muted">
            {{ $header }}
            </thead>
            <tbody class="v:bg-surface v:divide-y v:divide-gray-200 v:dark:divide-gray-700">
            {{ $slot }}
            </tbody>
        </table>
    </x-v-table.scroll-area>

    @if(isset($pagination))
        <div class="v:px-6 v:py-4 v:border-t v:border-gray-200 v:dark:border-gray-700">
            {{ $pagination }}
        </div>
    @endif
</div>
