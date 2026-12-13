<?php

namespace App\Livewire;

use App\Models\User;
use App\Support\Appearance;
use App\Support\Dashboard\DashboardHomeRegistry;
use App\Support\Dashboard\DashboardRegistry;
use App\Support\Dashboard\DashboardSection;
use Illuminate\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Generic dashboard host.
 *
 * It knows nothing about the product: it asks the registry for the widgets,
 * filters them by the actor, resolves the typed data and renders the fixed
 * sections. Adding a widget never requires touching this class or its view.
 * Root is the exception: it gets the operations center instead.
 */
#[Title('Dashboard')]
class Dashboard extends Component
{
    public function render(): View
    {
        /** @var User $actor */
        $actor = auth()->user();
        $now = now(Appearance::currentTimezone($actor));

        if ($actor->isRoot()) {
            // Root lands on the operations center, never on the business home.
            return view('livewire.dashboard', [
                'operations' => true,
                'name' => $actor->name,
                'today' => $now->isoFormat('dddd, LL'),
                'todayIso' => $now->toDateString(),
                'home' => null,
                'sections' => [],
            ])->layout('layouts.app');
        }

        $home = app(DashboardHomeRegistry::class)->forActor($actor);

        $sections = [];

        $sectionOrder = $home === null
            ? [DashboardSection::Sam, DashboardSection::Stats, DashboardSection::Access]
            : [DashboardSection::Access];

        foreach ($sectionOrder as $section) {
            $sections[] = [
                'section' => $section,
                'widgets' => app(DashboardRegistry::class)->resolvedFor($actor, $section),
            ];
        }

        return view('livewire.dashboard', [
            'operations' => false,
            'name' => $actor->name,
            'today' => $now->isoFormat('dddd, LL'),
            'todayIso' => $now->toDateString(),
            'home' => $home,
            'sections' => $sections,
        ])->layout('layouts.app');
    }
}
