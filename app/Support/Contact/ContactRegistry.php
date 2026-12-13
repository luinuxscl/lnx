<?php

namespace App\Support\Contact;

use Closure;
use InvalidArgumentException;

/**
 * In-memory registry for the active contact channel.
 *
 * The kit or an installed module declares a contact channel during service
 * provider registration; when multiple sources register one, the last
 * registration wins so an application can override the default channel.
 */
class ContactRegistry
{
    /**
     * Active channel definition, or null when no channel is registered.
     *
     * @var array{
     *     source: string,
     *     label: string,
     *     icon: string,
     *     event: string|null,
     *     url: Closure(): string|null,
     *     component: string|null,
     *     requests_url: Closure(): string|null,
     * }|null
     */
    private ?array $channel = null;

    /**
     * Register a contact channel. When multiple sources register one, the last
     * declaration wins.
     *
     * @param  array<string, mixed>  $channel
     *
     * @throws InvalidArgumentException when the channel declaration is invalid
     */
    public function register(string $source, array $channel): void
    {
        if ($source === '') {
            throw new InvalidArgumentException('The contact channel source must be a non-empty string.');
        }

        $label = $channel['label'] ?? null;
        if (! is_string($label) || $label === '') {
            throw new InvalidArgumentException('The contact channel must declare a non-empty label.');
        }

        $icon = $channel['icon'] ?? null;
        if (! is_string($icon) || $icon === '') {
            throw new InvalidArgumentException('The contact channel must declare a non-empty icon.');
        }

        $event = $channel['event'] ?? null;
        $url = $channel['url'] ?? null;

        if ($event !== null && $url !== null) {
            throw new InvalidArgumentException('A contact channel cannot declare both event and url.');
        }

        if ($event === null && $url === null) {
            throw new InvalidArgumentException('A contact channel must declare either event or url.');
        }

        if ($event !== null && (! is_string($event) || $event === '')) {
            throw new InvalidArgumentException('The contact channel event must be a non-empty string.');
        }

        if ($url !== null && ! $url instanceof Closure) {
            throw new InvalidArgumentException('The contact channel url must be a Closure.');
        }

        $component = $channel['component'] ?? null;
        if ($component !== null && (! is_string($component) || $component === '')) {
            throw new InvalidArgumentException('The contact channel component must be a non-empty string or null.');
        }

        $requestsUrl = $channel['requests_url'] ?? null;
        if ($requestsUrl !== null && ! $requestsUrl instanceof Closure) {
            throw new InvalidArgumentException('The contact channel requests_url must be a Closure or null.');
        }

        $this->channel = [
            'source' => $source,
            'label' => $label,
            'icon' => $icon,
            'event' => $event,
            'url' => $url,
            'component' => $component,
            'requests_url' => $requestsUrl,
        ];
    }

    /**
     * Resolve the active contact channel, or null when none is registered.
     *
     * @return array{
     *     source: string,
     *     label: string,
     *     icon: string,
     *     event: string|null,
     *     url: string|null,
     *     component: string|null,
     *     requests_url: string|null,
     * }|null
     */
    public function current(): ?array
    {
        if ($this->channel === null) {
            return null;
        }

        $url = $this->channel['url'];
        $requestsUrl = $this->channel['requests_url'];

        return [
            'source' => $this->channel['source'],
            'label' => $this->channel['label'],
            'icon' => $this->channel['icon'],
            'event' => $this->channel['event'],
            'url' => $url !== null ? (string) $url() : null,
            'component' => $this->channel['component'],
            'requests_url' => $requestsUrl !== null ? (string) $requestsUrl() : null,
        ];
    }
}
