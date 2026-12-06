<?php

namespace App\Actions;

use App\Enums\AdministrativeAction;
use App\Models\Setting;
use App\Models\User;
use App\Support\SettingsSamSettings;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Luinuxscl\LnxSam\SamMode;
use Luinuxscl\LnxSam\SamSettings;

/**
 * Saves the global Sam ceiling and the volume limits.
 *
 * The database wins over the `.env`. Raising the ceiling widens what the agent
 * may put in front of people, so it needs an explicit acknowledgement; lowering
 * it never does. Every change is audited with its old and new value.
 */
class UpdateSamSettings
{
    public const FIELDS = ['sam_max_mode', 'sam_max_proposals_per_turn', 'sam_max_writes_per_hour'];

    public function __construct(private readonly RecordAdministrativeActivity $activity) {}

    /**
     * Returns false when nothing changed.
     */
    public function handle(User $actor, string $mode, ?int $proposalsPerTurn, ?int $writesPerHour, bool $acknowledgedRaise = false): bool
    {
        $newMode = SamMode::tryFrom($mode) ?? throw new InvalidArgumentException('That mode is not valid.');

        foreach ([$proposalsPerTurn, $writesPerHour] as $limit) {
            if ($limit !== null && ($limit < 1 || $limit > 1000)) {
                throw new InvalidArgumentException('A limit must be between 1 and 1000.');
            }
        }

        $current = app(SamSettings::class)->maxMode();

        if ($newMode->rank() > $current->rank() && ! $acknowledgedRaise) {
            throw new InvalidArgumentException('Raising the ceiling needs an explicit acknowledgement.');
        }

        $changed = DB::transaction(function () use ($actor, $newMode, $proposalsPerTurn, $writesPerHour): bool {
            $settings = Setting::query()->first() ?? new Setting;
            $before = $settings->only(self::FIELDS);

            $settings->fill([
                'sam_max_mode' => $newMode->value,
                'sam_max_proposals_per_turn' => $proposalsPerTurn,
                'sam_max_writes_per_hour' => $writesPerHour,
            ]);

            if ($settings->exists && ! $settings->isDirty()) {
                return false;
            }

            $settings->save();

            $this->activity->handle($actor, AdministrativeAction::SamSettingsUpdated, $settings, $before, $settings->only(self::FIELDS));

            DB::afterCommit(fn () => Setting::forgetCache());

            return true;
        });

        if ($changed) {
            Setting::forgetCache();
            self::applyRuntimeLimits();
        }

        return $changed;
    }

    /**
     * Publish the hourly allowance where the modules read it.
     */
    public static function applyRuntimeLimits(): void
    {
        config(['mcp_server.writes.max_per_hour' => app(SettingsSamSettings::class)->maxWritesPerHour() ?? 0]);
    }
}
