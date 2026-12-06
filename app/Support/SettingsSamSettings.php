<?php

namespace App\Support;

use App\Models\Setting;
use Luinuxscl\LnxSam\ConfigSamSettings;
use Luinuxscl\LnxSam\SamMode;
use Luinuxscl\LnxSam\SamSettings;

/**
 * Sam settings kept in the database, with the configuration as the fallback.
 *
 * The ceiling and the turn limit are edited in the admin screen and apply on
 * the next request without a restart. A value the person never set stays null
 * and the deployment configuration (the `.env`) is the starting point.
 */
class SettingsSamSettings implements SamSettings
{
    public function __construct(private readonly ConfigSamSettings $config) {}

    public function maxMode(): SamMode
    {
        $mode = Setting::current()->sam_max_mode;

        return is_string($mode) && SamMode::tryFrom($mode) instanceof SamMode
            ? SamMode::from($mode)
            : $this->config->maxMode();
    }

    public function maxProposalsPerTurn(): ?int
    {
        $limit = Setting::current()->sam_max_proposals_per_turn;

        return is_int($limit) && $limit > 0 ? $limit : $this->config->maxProposalsPerTurn();
    }

    /**
     * Most drafts one identity may create per hour; null for no limit.
     */
    public function maxWritesPerHour(): ?int
    {
        $limit = Setting::current()->sam_max_writes_per_hour;

        if (is_int($limit)) {
            return $limit > 0 ? $limit : null;
        }

        $configured = (int) config('mcp_server.writes.default_max_per_hour', 60);

        return $configured > 0 ? $configured : null;
    }
}
