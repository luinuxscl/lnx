<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-900">
        <flux:sidebar sticky collapsible class="border-e border-zinc-200 bg-zinc-50 dark:border-white/10 dark:bg-zinc-950">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="in-data-flux-sidebar-on-desktop:not-in-data-flux-sidebar-collapsed-desktop:-mr-2" />
            </flux:sidebar.header>

            @php
                $navigation = app(\App\Support\Navigation\MenuResolver::class)->resolve(auth()->user());
                $mainNavigation = array_values(array_filter($navigation, fn ($group) => $group['region'] === 'main'));
                $modulesNavigation = array_values(array_filter($navigation, fn ($group) => $group['region'] === 'modules'));
                $bottomNavigation = array_values(array_filter($navigation, fn ($group) => $group['region'] === 'bottom'));
                $contact = app(\App\Support\Contact\ContactRegistry::class)->current();
            @endphp

            <flux:sidebar.nav>
                @include('partials.navigation-sidebar', ['groups' => $mainNavigation])

                @if ($modulesNavigation !== [])
                    @include('partials.navigation-sidebar-heading', ['heading' => __('Modules'), 'dataTest' => 'sidebar-modules'])
                    @include('partials.navigation-sidebar', ['groups' => $modulesNavigation])
                @endif
            </flux:sidebar.nav>

            <flux:spacer />

            @if ($bottomNavigation !== [] || $contact !== null)
                <flux:sidebar.nav>
                    @include('partials.navigation-sidebar', ['groups' => $bottomNavigation])

                    @if ($contact !== null)
                        @if ($contact['url'] !== null)
                            <flux:sidebar.item
                                :icon="$contact['icon']"
                                :href="$contact['url']"
                                target="_blank"
                                rel="noopener noreferrer"
                                data-test="contact-sidebar-item"
                            >
                                {{ __($contact['label']) }}
                            </flux:sidebar.item>
                        @else
                            <flux:sidebar.item
                                as="button"
                                type="button"
                                :icon="$contact['icon']"
                                x-data
                                x-on:click="$dispatch({{ Js::from($contact['event']) }})"
                                data-test="contact-sidebar-item"
                            >
                                {{ __($contact['label']) }}
                            </flux:sidebar.item>
                        @endif
                    @endif
                </flux:sidebar.nav>
            @endif

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <x-dev-credentials-pill />

            <flux:button
                variant="ghost"
                size="sm"
                square
                icon="lifebuoy"
                :href="route('help.index')"
                wire:navigate
                class="cursor-pointer"
                data-test="help-button"
                :aria-label="__('Help')"
                :title="__('Help')"
            />
            <livewire:notifications.bell />

            <flux:button
                x-data
                x-on:click="$flux.dark = ! $flux.dark"
                variant="ghost"
                size="sm"
                square
                class="cursor-pointer"
                data-test="theme-toggle"
                :aria-label="__('Toggle dark mode')"
            >
                <flux:icon.sun x-show="! $flux.dark" variant="mini" />
                <flux:icon.moon x-show="$flux.dark" variant="mini" />
            </flux:button>

            @if (app(\Luinuxscl\LnxSam\SamRuntime::class)->surface())
                <x-lnx-ui::sam-trigger />
            @endif

            <flux:dropdown position="top" align="end">
                <flux:profile icon-trailing="chevron-down">
                    <x-slot:avatar>
                        <x-user-avatar :user="auth()->user()" size="sm" />
                    </x-slot:avatar>
                </flux:profile>

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <x-user-avatar :user="auth()->user()" />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @if ($contact !== null && $contact['component'] !== null)
            @livewire($contact['component'])
        @endif

        @php($samSurface = app(\Luinuxscl\LnxSam\SamRuntime::class)->surface())
        @if ($samSurface)
            @livewire($samSurface)
        @endif

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
