@if ($contact['url'] !== null)
    <flux:button
        :icon="$contact['icon']"
        :size="$size ?? null"
        variant="primary"
        :href="$contact['url']"
        target="_blank"
        rel="noopener noreferrer"
    >
        {{ __($contact['label']) }}
    </flux:button>
@elseif (($topic ?? null) !== null)
    <flux:button
        :icon="$contact['icon']"
        :size="$size ?? null"
        variant="primary"
        x-data
        x-on:click="$dispatch({{ Js::from($contact['event']) }}, { help_topic: {{ Js::from($topic) }} })"
    >
        {{ __($contact['label']) }}
    </flux:button>
@else
    <flux:button
        :icon="$contact['icon']"
        :size="$size ?? null"
        variant="primary"
        x-data
        x-on:click="$dispatch({{ Js::from($contact['event']) }})"
    >
        {{ __($contact['label']) }}
    </flux:button>
@endif
