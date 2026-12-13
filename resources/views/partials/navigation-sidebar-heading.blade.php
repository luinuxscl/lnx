{{--
    Section heading for a fixed (non-expandable) sidebar group.

    `flux:sidebar.group` with a static heading hides its whole content when the
    desktop sidebar is collapsed, so fixed sections render their heading here
    and their items directly: collapsed, the heading becomes a thin divider and
    the items keep showing their icons.
--}}
<div class="px-3 pb-2 pt-3 text-sm font-medium leading-none text-zinc-400 truncate in-data-flux-sidebar-collapsed-desktop:hidden" @isset($dataTest) data-test="{{ $dataTest }}" @endisset>{{ $heading }}</div>
<div class="mx-auto my-2 h-px w-6 bg-zinc-200 not-in-data-flux-sidebar-collapsed-desktop:hidden dark:bg-white/10" aria-hidden="true"></div>
