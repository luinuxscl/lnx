<?php

namespace App\Providers;

use App\Actions\UpdateSamSettings;
use App\Ai\AiApplicationRegistry;
use App\Ai\OpenRouter\OpenRouterStreamCosts;
use App\Ai\OpenRouter\StreamCostParser;
use App\Ai\OpenRouter\UsageTrackingOpenRouterGateway;
use App\Enums\Role;
use App\Mail\RecordingMailManager;
use App\Mcp\McpToolRegistry;
use App\Models\SupportTicket;
use App\Models\User;
use App\Support\Api\McpPersonalTokenResolver;
use App\Support\AppVersion;
use App\Support\Contact\ContactRegistry;
use App\Support\Dashboard\DashboardHomeRegistry;
use App\Support\Dashboard\DashboardRegistry;
use App\Support\Dashboard\IndicatorRegistry;
use App\Support\Dashboard\Widgets\AccountWidget;
use App\Support\Dashboard\Widgets\UsersWidget;
use App\Support\DevRootCredentials;
use App\Support\Help\HelpRegistry;
use App\Support\Notifications\NotificationTypeRegistry;
use App\Support\Packages\PackageRegistry;
use App\Support\Permissions\PermissionRegistry;
use App\Support\Permissions\RoleTemplateRegistry;
use App\Support\RecordAccess\RecordAccessRegistry;
use App\Support\Settings\IdentitySeederRegistry;
use App\Support\SettingsSamSettings;
use Carbon\CarbonImmutable;
use Database\Seeders\IdentitySeeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Ai\Ai;
use Laravel\Ai\Providers\OpenRouterProvider;
use Luinuxscl\LnxOAuth\Contracts\PersonalTokenResolver;
use Luinuxscl\LnxSam\SamSettings;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        config(['app.version' => AppVersion::resolve()]);

        $this->app->singleton(AiApplicationRegistry::class);
        $this->app->singleton(OpenRouterStreamCosts::class);
        $this->app->singleton(StreamCostParser::class);
        $this->app->singleton(HelpRegistry::class);
        $this->app->singleton(ContactRegistry::class);
        $this->app->singleton(McpToolRegistry::class);
        $this->app->singleton(NotificationTypeRegistry::class);
        $this->app->singleton(PackageRegistry::class);
        $this->app->singleton(PermissionRegistry::class);
        $this->app->singleton(RoleTemplateRegistry::class);
        $this->app->singleton(RecordAccessRegistry::class);
        $this->app->singleton(IdentitySeederRegistry::class);
        $this->app->singleton(DashboardRegistry::class);
        $this->app->singleton(DashboardHomeRegistry::class);
        $this->app->singleton(IndicatorRegistry::class);
        $this->app->bind(SamSettings::class, SettingsSamSettings::class);
        $this->app->bind(PersonalTokenResolver::class, McpPersonalTokenResolver::class);

        $this->app->make(DashboardRegistry::class)->register('lnx', [
            AccountWidget::class,
            UsersWidget::class,
        ]);

        $this->app->make(ContactRegistry::class)->register('lnx', [
            'label' => 'Contact support',
            'icon' => 'lifebuoy',
            'event' => 'support-open',
            'component' => 'support.panel',
            'requests_url' => fn (): string => route('support.index', ['mine' => 1]),
        ]);

        // Transiently registered by the kit until the support module is extracted.
        $this->app->make(IndicatorRegistry::class)->register('lnx', [
            'tickets' => [
                'order' => 30,
                'resolve' => static function (): array {
                    $tickets = SupportTicket::query()
                        ->whereNotIn('status', ['resolved', 'closed'])
                        ->selectRaw('COUNT(*) AS open')
                        ->selectRaw(
                            'COALESCE(SUM(CASE WHEN created_at < ? AND NOT EXISTS ('
                            .'SELECT 1 FROM support_messages WHERE support_messages.support_ticket_id = support_tickets.id '
                            .'AND support_messages.internal = ? AND support_messages.user_id <> support_tickets.user_id'
                            .') THEN 1 ELSE 0 END), 0) AS unanswered',
                            [now()->subDay(), false],
                        )
                        ->first();

                    $open = (int) ($tickets?->getAttribute('open') ?? 0);
                    $unanswered = (int) ($tickets?->getAttribute('unanswered') ?? 0);

                    return [
                        'label' => __('Open tickets'),
                        'value' => (string) Number::format($open),
                        'description' => $open === 0
                            ? __('No open tickets.')
                            : __(':count without a reply for over 24 h', ['count' => $unanswered]),
                        'tone' => $open > 0 && $unanswered > 0 ? 'warning' : 'muted',
                        'href' => route('support.index'),
                    ];
                },
            ],
        ]);

        $this->app->make(IdentitySeederRegistry::class)
            ->register('lnx', IdentitySeeder::class, IdentitySeederRegistry::KIT_PRIORITY);

        $this->app->extend('mail.manager', function ($manager, $app) {
            return $manager instanceof RecordingMailManager ? $manager : new RecordingMailManager($app);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->registerCorePermissions();
        $this->configureAuthorization();
        $this->configureAiStreamingCost();
        $this->guardAgainstDevRootCredentials();
        $this->configureSamLimits();
    }

    /**
     * Declare the core permissions owned by the kit.
     */
    protected function registerCorePermissions(): void
    {
        $this->app->make(PermissionRegistry::class)->register('lnx', [
            'lnx.view_users' => [
                'label' => 'View users',
                'description' => 'View the users list, export it, and see the dashboard users widget.',
                'group' => 'Administration',
            ],
            'lnx.manage_users' => [
                'label' => 'Manage users',
                'description' => 'Edit, suspend, reactivate, delete users, and change their role.',
                'group' => 'Administration',
            ],
            'lnx.invite_users' => [
                'label' => 'Invite users',
                'description' => 'Issue, renew, and revoke user invitations.',
                'group' => 'Administration',
            ],
            'lnx.manage_knowledge' => [
                'label' => 'Manage knowledge',
                'description' => 'Create, edit, and delete knowledge bases and manage any knowledge document.',
                'group' => 'Administration',
            ],
            'lnx.configure_chat' => [
                'label' => 'Configure AI chat',
                'description' => 'Set the system prompt and model for AI chat conversations.',
                'group' => 'Administration',
            ],
            'lnx.manage_roles' => [
                'label' => 'Manage roles',
                'description' => 'Create, edit, delete, and restore roles using only permissions you hold.',
                'group' => 'Administration',
            ],
        ]);
    }

    /**
     * Publish the hourly draft allowance kept in the settings.
     *
     * It is read where the modules propose, so it is applied once per request.
     * Before the settings migration has run there is nothing to read.
     */
    protected function configureSamLimits(): void
    {
        try {
            UpdateSamSettings::applyRuntimeLimits();
        } catch (Throwable) {
            // The settings table is not available yet.
        }
    }

    /**
     * Record the cost OpenRouter reports for streamed runs.
     *
     * The SDK exposes the raw response only for non-streamed prompts, so the
     * OpenRouter text gateway is swapped for one that reads the reported
     * `usage.cost` from the streamed body.
     */
    protected function configureAiStreamingCost(): void
    {
        Ai::extend('openrouter', function ($app, array $config): OpenRouterProvider {
            $gateway = new UsageTrackingOpenRouterGateway(
                $app['events'],
                $app->make(OpenRouterStreamCosts::class),
                $app->make(StreamCostParser::class),
            );

            return (new OpenRouterProvider($config, $app['events']))->useTextGateway($gateway);
        });
    }

    /**
     * Log a critical warning when production still uses the development root password.
     *
     * Runs on console commands (deploys, seeders) only, to avoid a per-request
     * database query. The UI banner covers runtime visibility.
     */
    protected function guardAgainstDevRootCredentials(): void
    {
        if (! app()->isProduction() || ! app()->runningInConsole()) {
            return;
        }

        try {
            if (DevRootCredentials::isActive()) {
                Log::critical(
                    'The root user is still using the default development password in production. '
                    .'Change it immediately.'
                );
            }
        } catch (Throwable) {
            // The database may not be migrated yet; the seeder guard remains the hard stop.
        }
    }

    /**
     * Configure role-based authorization.
     *
     * The root role is a superuser: it bypasses every gate and policy check.
     */
    protected function configureAuthorization(): void
    {
        Gate::before(function (User $user): ?bool {
            return $user->isRoot() ? true : null;
        });

        // Extension point for the reusable text assistant. Derived projects
        // define their own ability (a Gate or a policy ability) and pass it to
        // the component; root bypasses this gate via Gate::before.
        Gate::define('use-text-assistant', fn (User $user): bool => $user->isRoot());
        Gate::define('use-support-assistant', fn (User $user): bool => ! $user->isSuspended());
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);
        Number::useLocale('es');

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
