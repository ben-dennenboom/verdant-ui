<div class="{{ $class }}">
    <x-v-button.light
        type="button"
        @click="$dispatch('close-modal')"
        class="v:border-gray-500 v:dark:border-gray-600 v:text-gray-700 v:dark:text-gray-300 v:hover:bg-gray-200 v:dark:hover:bg-gray-600 v:focus:ring-gray-500"
    >
        {{ __('verdant::table.cancel') }}
    </x-v-button.light>
    <div class="v:flex v:gap-2">
        @if($clearUrl)
            <x-v-button.danger
                :href="$clearUrl"
                outline
            >
                {{ __('verdant::table.reset') }}
            </x-v-button.danger>
        @endif
        <x-v-button.primary type="submit">
            {{ __('verdant::table.apply') }}
        </x-v-button.primary>
    </div>
</div>
