@php
    $rootUser = auth()->user();
@endphp

@if ($rootUser && \App\Support\DevRootCredentials::isActiveFor($rootUser))
    <a
        href="{{ route('security.edit') }}"
        wire:navigate
        data-test="dev-credentials-pill"
        title="{{ __('The root account is still using the default development password. Change it before deploying to production.') }}"
        class="inline-flex h-7 items-center gap-1.5 rounded-full border border-amber-200 bg-amber-50 px-2.5 text-xs font-medium text-amber-800 hover:bg-amber-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-600 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300 dark:hover:bg-amber-500/20"
    >
        <flux:icon.exclamation-triangle variant="micro" class="size-4 shrink-0" aria-hidden="true" />
        <span class="max-sm:sr-only">{{ __('Development password') }}</span>
    </a>
@endif
