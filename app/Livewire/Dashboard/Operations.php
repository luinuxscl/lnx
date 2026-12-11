<?php

namespace App\Livewire\Dashboard;

use App\Actions\BuildSystemHealth;
use App\Ai\AiConfig;
use App\Enums\Role;
use App\Models\AdministrativeActivity;
use App\Models\AiUsageEvent;
use App\Models\OutboundEmail;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\UserInvitation;
use App\Support\Appearance;
use App\Support\Dashboard\DashboardRegistry;
use App\Support\Dashboard\DashboardSection;
use App\Support\Packages\PackageRegistry;
use App\Support\Packages\PackageVersion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Component;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Root's operations center: installation health, access, services and the
 * widgets packages contribute to the `Operations` section.
 *
 * Every block uses aggregated queries (no per-row lookups) and nothing here
 * reaches the network: package versions come from the cached update check.
 */
class Operations extends Component
{
    public const AI_DAYS = 14;

    public const EMAIL_DAYS = 7;

    public function mount(): void
    {
        $this->authorizeRoot();
    }

    public function render(): View
    {
        $this->authorizeRoot();

        /** @var User $actor */
        $actor = auth()->user();
        $health = app(BuildSystemHealth::class);
        $checks = $health->handle($actor);

        return view('livewire.dashboard.operations', [
            'environment' => app()->environment(),
            'version' => (string) config('app.version'),
            'checks' => $checks,
            'summary' => $health->summarize($checks),
            'indicators' => $this->indicators(),
            'aiSeries' => $this->aiRequestsByDay(),
            'packages' => $this->packages(),
            'activity' => $this->activity($actor),
            'emails' => $this->emails(),
            'widgets' => app(DashboardRegistry::class)->resolvedFor($actor, DashboardSection::Operations),
            'operationsLabel' => DashboardSection::Operations->label(),
        ]);
    }

    /**
     * The four clickable indicators.
     *
     * @return list<array{key: string, label: string, value: string, description: string, tone: string, href: string}>
     */
    private function indicators(): array
    {
        $users = User::query()
            ->selectRaw('COALESCE(SUM(CASE WHEN suspended_at IS NULL THEN 1 ELSE 0 END), 0) AS active')
            ->first();

        $pendingInvitations = UserInvitation::query()
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->count();

        $systemRoles = array_map(static fn (Role $role): string => $role->value, Role::cases());
        $placeholders = implode(',', array_fill(0, count($systemRoles), '?'));
        $roles = SpatieRole::query()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw("COALESCE(SUM(CASE WHEN is_system = ? AND name NOT IN ({$placeholders}) THEN 1 ELSE 0 END), 0) AS custom", [false, ...$systemRoles])
            ->first();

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

        $month = AiUsageEvent::query()
            ->where('recorded_at', '>=', now()->startOfMonth())
            ->selectRaw('COUNT(*) AS requests')
            ->selectRaw('COALESCE(SUM(total_tokens), 0) AS tokens')
            ->selectRaw('COALESCE(SUM(COALESCE(reported_cost, estimated_cost)), 0) AS cost')
            ->first();

        $roleTotal = (int) ($roles?->getAttribute('total') ?? 0);
        $roleCustom = (int) ($roles?->getAttribute('custom') ?? 0);
        $aiRequests = (int) ($month?->getAttribute('requests') ?? 0);
        $aiTokens = (int) ($month?->getAttribute('tokens') ?? 0);
        $aiCost = (float) ($month?->getAttribute('cost') ?? 0);
        $tokensText = __(':tokens tokens', ['tokens' => Number::abbreviate($aiTokens, maxPrecision: 1)]);
        $requestsText = trans_choice('{0} No requests|{1} 1 request|[2,*] :count requests', $aiRequests, ['count' => Number::format($aiRequests)]);

        // The kit has no monthly quota: show the cost when there is one, tokens otherwise.
        if ($aiCost > 0) {
            $aiValue = (string) Number::currency($aiCost, 'USD', locale: app()->getLocale());
            $aiNote = $requestsText.' · '.$tokensText;
        } else {
            $aiValue = $tokensText;
            $aiNote = $this->aiQuotaDescription($aiRequests);
        }

        $open = (int) ($tickets?->getAttribute('open') ?? 0);
        $unanswered = (int) ($tickets?->getAttribute('unanswered') ?? 0);

        return [
            [
                'key' => 'users',
                'label' => __('Active users'),
                'value' => (string) Number::format((int) ($users?->getAttribute('active') ?? 0)),
                'description' => trans_choice('{0} No pending invitations|{1} 1 pending invitation|[2,*] :count pending invitations', $pendingInvitations, ['count' => $pendingInvitations]),
                'tone' => 'muted',
                'href' => route('admin.users.index'),
            ],
            [
                'key' => 'roles',
                'label' => __('Roles'),
                'value' => (string) Number::format($roleTotal),
                'description' => trans_choice('{0} No custom roles|{1} 1 custom role|[2,*] :count custom roles', $roleCustom, ['count' => $roleCustom]),
                'tone' => 'muted',
                'href' => route('admin.roles.index'),
            ],
            [
                'key' => 'tickets',
                'label' => __('Open tickets'),
                'value' => (string) Number::format($open),
                'description' => $open === 0
                    ? __('No open tickets.')
                    : __(':count without a reply for over 24 h', ['count' => $unanswered]),
                'tone' => $open > 0 && $unanswered > 0 ? 'warning' : 'muted',
                'href' => route('support.index'),
            ],
            [
                'key' => 'ai',
                'label' => __('AI usage this month'),
                'value' => $aiValue,
                'description' => $aiNote,
                'tone' => 'muted',
                'href' => route('admin.ai.usage'),
            ],
        ];
    }

    /**
     * Requests this month plus the configured per-user quota. The kit has no
     * monthly quota: limits are per window (minute, hour or day).
     */
    private function aiQuotaDescription(int $requests): string
    {
        $limit = app(AiConfig::class)->userLimit();
        $text = trans_choice('{0} No requests|{1} 1 request|[2,*] :count requests', $requests, ['count' => Number::format($requests)]);

        if ($limit['tokens'] <= 0) {
            return $text.' · '.__('no per-user token limit');
        }

        $window = match ($limit['window']) {
            'minute' => __('minute'),
            'day' => __('day'),
            default => __('hour'),
        };

        return $text.' · '.__('limit :tokens tokens per user per :window', [
            'tokens' => Number::abbreviate($limit['tokens'], maxPrecision: 1),
            'window' => $window,
        ]);
    }

    /**
     * AI requests per day for the last 14 days (application timezone).
     *
     * @return array{series: list<int>, labels: list<string>, titles: list<string>, total: int, from: string, to: string}
     */
    private function aiRequestsByDay(): array
    {
        $start = now()->startOfDay()->subDays(self::AI_DAYS - 1);

        $counts = AiUsageEvent::query()
            ->where('recorded_at', '>=', $start)
            ->selectRaw('DATE(recorded_at) AS day, COUNT(*) AS requests')
            ->groupBy(DB::raw('DATE(recorded_at)'))
            ->pluck('requests', 'day');

        $series = [];
        $labels = [];
        $titles = [];

        for ($offset = 0; $offset < self::AI_DAYS; $offset++) {
            $day = $start->copy()->addDays($offset);
            $count = (int) ($counts[$day->toDateString()] ?? 0);
            $series[] = $count;
            $labels[] = $day->format('j');
            $titles[] = rtrim($day->translatedFormat('j M'), '.').': '
                .trans_choice('{0} No requests|{1} 1 request|[2,*] :count requests', $count, ['count' => Number::format($count)]);
        }

        $locale = app()->getLocale();

        return [
            'series' => $series,
            'labels' => $labels,
            'titles' => $titles,
            'total' => array_sum($series),
            'from' => $start->copy()->locale($locale)->isoFormat('LL'),
            'to' => $start->copy()->addDays(self::AI_DAYS - 1)->locale($locale)->isoFormat('LL'),
        ];
    }

    /**
     * Registered packages with their installed version. The update flag only
     * reads the cached check: opening the dashboard never calls GitHub.
     *
     * @return list<array{label: string, version: string, state: string}>
     */
    private function packages(): array
    {
        $packages = [];

        foreach (app(PackageRegistry::class)->all() as $package) {
            $version = new PackageVersion($package['name'], $package['repository']);
            $latest = $version->state()['version'];

            $packages[] = [
                'label' => $package['label'],
                'version' => $version->installedVersion(),
                'state' => match (true) {
                    $latest === null => 'unchecked',
                    $version->isUpdateAvailable($latest) => 'update',
                    default => 'current',
                },
            ];
        }

        return $packages;
    }

    /**
     * Latest administrative activity as table rows.
     *
     * @return list<array{who: string, action: string, object: string, when: string, datetime: string}>
     */
    private function activity(User $actor): array
    {
        $timezone = Appearance::currentTimezone($actor);

        $entries = AdministrativeActivity::query()
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (AdministrativeActivity $activity): array => [
                'who' => (string) ($activity->actor_name ?: ($activity->actor_email ?: __('System'))),
                'action' => (string) __(Str::headline($activity->action->value)),
                'object' => (string) ($activity->resource_name ?: $activity->resource_email ?: ''),
                'when' => $activity->occurred_at->copy()->timezone($timezone)->diffForHumans(),
                'datetime' => $activity->occurred_at->toIso8601String(),
            ])
            ->all();

        return array_values($entries);
    }

    /**
     * Sent emails over the last 7 days: totals plus the latest four.
     *
     * @return array{total: int, failed: int, latest: list<array{to: string, subject: ?string, when: string, failed: bool}>}
     */
    private function emails(): array
    {
        $since = now()->subDays(self::EMAIL_DAYS);

        $counts = OutboundEmail::query()
            ->where('created_at', '>=', $since)
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS failed', [OutboundEmail::STATUS_FAILED])
            ->first();

        $latest = OutboundEmail::query()
            ->where('created_at', '>=', $since)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(4)
            ->get(['id', 'to_email', 'subject', 'status', 'sent_at', 'created_at'])
            ->map(fn (OutboundEmail $email): array => [
                'to' => $email->to_email,
                'subject' => $email->subject,
                'when' => Carbon::parse($email->sent_at ?? $email->created_at)->diffForHumans(),
                'failed' => $email->status === OutboundEmail::STATUS_FAILED,
            ])
            ->all();

        return [
            'total' => (int) ($counts?->getAttribute('total') ?? 0),
            'failed' => (int) ($counts?->getAttribute('failed') ?? 0),
            'latest' => array_values($latest),
        ];
    }

    private function authorizeRoot(): void
    {
        abort_unless(auth()->user()?->isRoot(), 403);
    }
}
