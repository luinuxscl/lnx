<?php

namespace App\Actions;

use App\Enums\AdministrativeAction;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Luinuxscl\LnxSam\Events\SamKillSwitchEngaged;
use Luinuxscl\LnxSam\SamMode;

/**
 * Emergency switch: puts Sam back in read only and drops what it proposed.
 *
 * The ceiling is lowered first and audited, then the modules are told through
 * `SamKillSwitchEngaged` so each one rejects its pending drafts. Nothing that
 * was already confirmed is touched: undo remains the way back for that.
 */
class PanicSam
{
    public function __construct(private readonly RecordAdministrativeActivity $activity) {}

    public function handle(?User $actor, string $reason = 'Interruptor de emergencia'): void
    {
        DB::transaction(function () use ($actor): void {
            $settings = Setting::query()->first() ?? new Setting;
            $before = $settings->only(['sam_max_mode']);

            $settings->sam_max_mode = SamMode::ReadOnly->value;
            $settings->save();

            $this->activity->handle($actor, AdministrativeAction::SamKillSwitchEngaged, $settings, $before, ['sam_max_mode' => SamMode::ReadOnly->value]);
        });

        Setting::forgetCache();

        event(new SamKillSwitchEngaged($actor, $reason));
    }
}
