<?php

namespace App\Actions;

use App\Models\User;
use App\Support\DevRootCredentials;

/**
 * Builds the system health checks shown in the operations center.
 *
 * It reuses the setup diagnostics and adds the MCP server (informative) and
 * the development password (critical). Every check carries a state, a status
 * label, a one-line detail and, when it can be resolved, a link to the screen
 * that does it, so the UI never relies on color alone.
 */
class BuildSystemHealth
{
    public const OK = 'ok';

    public const WARNING = 'warning';

    public const CRITICAL = 'critical';

    public const INFO = 'info';

    public function __construct(private readonly DiagnoseSetup $diagnose) {}

    /**
     * @return list<array{key: string, name: string, state: string, status: string, detail: string, href: ?string, action: ?string}>
     */
    public function handle(User $actor): array
    {
        $steps = $this->diagnose->handle($actor);

        return [
            $this->identity($steps['identity']),
            $this->email($steps['email']),
            $this->storage($steps['storage']),
            $this->registration($steps['registration']),
            $this->ai($steps['ai']),
            $this->mcp(),
            $this->developmentPassword($actor),
        ];
    }

    /**
     * Summarize the checks: how many are fine, need action or are informative.
     *
     * @param  list<array{state: string}>  $checks
     * @return array{ok: int, action: int, info: int}
     */
    public function summarize(array $checks): array
    {
        $states = array_count_values(array_column($checks, 'state'));

        return [
            'ok' => $states[self::OK] ?? 0,
            'action' => ($states[self::WARNING] ?? 0) + ($states[self::CRITICAL] ?? 0),
            'info' => $states[self::INFO] ?? 0,
        ];
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array{key: string, name: string, state: string, status: string, detail: string, href: ?string, action: ?string}
     */
    private function identity(array $step): array
    {
        $verified = $step['status'] === 'verified';

        return $this->check(
            'identity',
            __('Site identity'),
            $verified ? self::OK : self::WARNING,
            $verified
                ? __(':title · administration email set.', ['title' => (string) $step['title']])
                : __('The site title or the administration email is missing.'),
            $verified ? null : route('admin.settings.edit'),
            __('Configure identity'),
        );
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array{key: string, name: string, state: string, status: string, detail: string, href: ?string, action: ?string}
     */
    private function email(array $step): array
    {
        $state = match ($step['status']) {
            'verified' => self::OK,
            'error' => self::CRITICAL,
            default => self::WARNING,
        };

        $detail = match ($state) {
            self::OK => __('Test email accepted by the :driver transport.', ['driver' => (string) $step['driver']]),
            self::CRITICAL => __('The last test email failed to send.'),
            default => __('Outgoing mail has not been verified with a test email.'),
        };

        return $this->check(
            'email',
            __('Email'),
            $state,
            $detail,
            $state === self::OK ? null : route('admin.setup.index'),
            __('Send a test email'),
        );
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array{key: string, name: string, state: string, status: string, detail: string, href: ?string, action: ?string}
     */
    private function storage(array $step): array
    {
        $verified = $step['status'] === 'verified';

        $detail = match (true) {
            $verified => __('The public disk is linked and writable.'),
            ! $step['linked'] => __('The public storage link is missing.'),
            default => __('The public disk failed a write or read check.'),
        };

        return $this->check(
            'storage',
            __('Storage'),
            $verified ? self::OK : self::CRITICAL,
            $detail,
            $verified ? null : route('admin.setup.index'),
            __('Review storage'),
        );
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array{key: string, name: string, state: string, status: string, detail: string, href: ?string, action: ?string}
     */
    private function registration(array $step): array
    {
        $verified = $step['status'] === 'verified';

        $detail = $verified
            ? ($step['mode'] === 'invitation_only'
                ? __('Accounts are created by invitation only.')
                : __('Anyone can create an account.'))
            : __('The registration mode has not been configured yet.');

        return $this->check(
            'registration',
            __('Registration'),
            $verified ? self::OK : self::WARNING,
            $detail,
            $verified ? null : route('admin.settings.edit'),
            __('Choose registration mode'),
        );
    }

    /**
     * @param  array<string, mixed>  $step
     * @return array{key: string, name: string, state: string, status: string, detail: string, href: ?string, action: ?string}
     */
    private function ai(array $step): array
    {
        $state = match ($step['status']) {
            'verified' => self::OK,
            'error' => self::CRITICAL,
            default => self::WARNING,
        };

        $detail = match (true) {
            $state === self::OK => __(':provider · model :model.', ['provider' => (string) $step['provider'], 'model' => (string) $step['model']]),
            ! $step['enabled'] => __('The AI integration is disabled.'),
            ! $step['api_key_set'] => __('The AI provider has no API key.'),
            $state === self::CRITICAL => __('The AI provider configuration has errors.'),
            default => __('The AI provider is not fully configured.'),
        };

        return $this->check(
            'ai',
            __('AI'),
            $state,
            $detail,
            $state === self::OK ? null : route('admin.ai.index'),
            __('Configure AI'),
        );
    }

    /**
     * @return array{key: string, name: string, state: string, status: string, detail: string, href: ?string, action: ?string}
     */
    private function mcp(): array
    {
        $enabled = (bool) config('mcp_server.enabled');

        return [
            'key' => 'mcp',
            'name' => __('MCP server'),
            'state' => self::INFO,
            'status' => $enabled ? __('Enabled') : __('Disabled'),
            'detail' => $enabled
                ? __('Clients connect to /:path with a Bearer token.', ['path' => (string) config('mcp_server.path')])
                : __('Set MCP_SERVER_ENABLED=true to let MCP clients connect.'),
            'href' => null,
            'action' => null,
        ];
    }

    /**
     * @return array{key: string, name: string, state: string, status: string, detail: string, href: ?string, action: ?string}
     */
    private function developmentPassword(User $actor): array
    {
        $active = DevRootCredentials::isActive();

        return $this->check(
            'development-password',
            __('Development password'),
            $active ? self::CRITICAL : self::OK,
            $active
                ? __('A root account still uses the default development password.')
                : __('No root account uses the development password.'),
            $active
                ? (DevRootCredentials::isActiveFor($actor) ? route('security.edit') : route('admin.users.index'))
                : null,
            DevRootCredentials::isActiveFor($actor) ? __('Change password') : __('Review users'),
        );
    }

    /**
     * @return array{key: string, name: string, state: string, status: string, detail: string, href: ?string, action: ?string}
     */
    private function check(string $key, string $name, string $state, string $detail, ?string $href, string $action): array
    {
        return [
            'key' => $key,
            'name' => $name,
            'state' => $state,
            'status' => match ($state) {
                self::OK => __('In order'),
                self::WARNING => __('Needs action'),
                self::CRITICAL => __('Critical'),
                default => __('Informative'),
            },
            'detail' => $detail,
            'href' => $href,
            'action' => $href === null ? null : $action,
        ];
    }
}
