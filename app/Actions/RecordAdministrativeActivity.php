<?php

namespace App\Actions;

use App\Enums\AdministrativeAction;
use App\Models\AdministrativeActivity;
use App\Models\HelpEntry;
use App\Models\HelpGroup;
use App\Models\NavigationGroup;
use App\Models\NavigationItem;
use App\Models\NavigationMenu;
use App\Models\SamModeCeiling;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;

class RecordAdministrativeActivity
{
    private const FIELDS = [
        'user' => ['name', 'email', 'role', 'suspended_at', 'avatar_path'],
        'invitation' => ['email', 'role', 'locale', 'expires_at', 'sent_at', 'send_failed_at', 'accepted_at', 'revoked_at'],
        'setting' => ['site_title', 'site_tagline', 'meta_description', 'admin_email', 'footer_text', 'analytics_id', 'maintenance_mode', 'registration_mode', 'home_enabled', 'maintenance_message', 'logo_path', 'logo_dark_path', 'favicon_path', 'apple_touch_icon_path', 'sam_max_mode', 'sam_max_proposals_per_turn', 'sam_max_writes_per_hour'],
        'navigation_group' => ['audience', 'label_key', 'label_es', 'label_en', 'icon', 'position', 'enabled'],
        'navigation_item' => ['audience', 'type', 'route_name', 'url', 'label_key', 'label_es', 'label_en', 'icon', 'position'],
        'navigation_menu' => ['audience'],
        'help_entry' => ['source', 'slug', 'type', 'title_key', 'summary_key', 'body_key', 'title_es', 'title_en', 'summary_es', 'summary_en', 'body_es', 'body_en', 'roles', 'position', 'route_name', 'enabled', 'overridden'],
        'help_group' => ['source', 'group_key', 'position', 'enabled', 'overridden'],
        'sam_mode_ceiling' => ['role', 'mode'],
        'role' => ['label', 'description', 'permissions', 'template', 'template_state'],
    ];

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function handle(?User $actor, AdministrativeAction $action, Model $resource, array $before = [], array $after = [], ?int $invitationId = null): ?AdministrativeActivity
    {
        $type = match (true) {
            $resource instanceof User => 'user',
            $resource instanceof UserInvitation => 'invitation',
            $resource instanceof Setting => 'setting',
            $resource instanceof NavigationGroup => 'navigation_group',
            $resource instanceof NavigationItem => 'navigation_item',
            $resource instanceof NavigationMenu => 'navigation_menu',
            $resource instanceof HelpEntry => 'help_entry',
            $resource instanceof HelpGroup => 'help_group',
            $resource instanceof SamModeCeiling => 'sam_mode_ceiling',
            $resource instanceof Role => 'role',
            default => throw new \InvalidArgumentException('Unsupported administrative resource.'),
        };

        $changes = [];
        foreach (self::FIELDS[$type] as $field) {
            if (array_key_exists($field, $before) || array_key_exists($field, $after)) {
                $old = $before[$field] ?? null;
                $new = $after[$field] ?? null;
                if ($old !== $new) {
                    $changes[$field] = ['old' => $old, 'new' => $new];
                }
            }
        }

        if ($changes === [] && in_array($action, [AdministrativeAction::UserUpdated, AdministrativeAction::SettingsUpdated, AdministrativeAction::SamSettingsUpdated, AdministrativeAction::NavigationGroupUpdated, AdministrativeAction::NavigationItemUpdated, AdministrativeAction::HelpEntryUpdated, AdministrativeAction::HelpGroupUpdated, AdministrativeAction::RoleUpdated], true)) {
            return null;
        }

        return AdministrativeActivity::create([
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name,
            'actor_email' => $actor?->email,
            'action' => $action,
            'resource_type' => $type,
            'resource_id' => $resource->getKey(),
            'resource_name' => match (true) {
                $resource instanceof User => $resource->name,
                $resource instanceof SamModeCeiling => $resource->role,
                $resource instanceof Role => is_string($resource->getAttribute('label')) && $resource->getAttribute('label') !== ''
                    ? $resource->getAttribute('label')
                    : $resource->name,
                default => null,
            },
            'resource_email' => $resource instanceof User || $resource instanceof UserInvitation ? $resource->email : null,
            'invitation_id' => $invitationId,
            'changes' => $changes,
            'occurred_at' => now(),
        ]);
    }
}
