<?php

namespace App\Actions\Weddings;

use App\Actions\Budgets\GetWeddingBudgetSummary;
use App\Actions\Guests\BuildWeddingGuestQuery;
use App\Models\Appointment;
use App\Models\Budget;
use App\Models\Checklist;
use App\Models\Event;
use App\Models\Task;
use App\Models\User;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;

class BuildWeddingDashboardData
{
    public function __construct(
        private DetermineWeddingLifecycleStatus $lifecycle,
        private GetWeddingBudgetSummary $budgets,
        private BuildWeddingGuestQuery $guests,
        private ListWeddingDashboardActivities $activities,
    ) {}

    /** @return array<string, array<string, mixed>> */
    public static function unavailable(): array
    {
        return array_fill_keys(['wedding', 'planning', 'budget', 'activities', 'guests'], ['state' => 'unavailable']);
    }

    /** @return array<string, bool> */
    public function capabilities(User $actor, Wedding $wedding): array
    {
        if (! $actor->isEligibleForWeddingInvitation() || $wedding->onboarding_status !== 'completed' || ! self::hasExactKey($wedding)) {
            return array_fill_keys(['planning', 'budget', 'event', 'appointment', 'guest'], false);
        }

        $gate = Gate::forUser($actor);

        return [
            'planning' => $gate->allows('viewAny', [Task::class, $wedding]) && $gate->allows('viewAny', [Checklist::class, $wedding]),
            'budget' => $gate->allows('viewAny', [Budget::class, $wedding]),
            'event' => $gate->allows('viewAny', [Event::class, $wedding]),
            'appointment' => $gate->allows('viewAny', [Appointment::class, $wedding]),
            'guest' => $gate->allows('view', $wedding),
        ];
    }

    public static function hasExactKey(Wedding $wedding): bool
    {
        $id = (string) $wedding->getRawOriginal('id');
        $max = (string) PHP_INT_MAX;

        return preg_match('/\A[1-9][0-9]*\z/', $id) === 1 && (strlen($id) < strlen($max) || (strlen($id) === strlen($max) && strcmp($id, $max) <= 0)) && (string) $wedding->getKey() === $id;
    }

    /**
     * @return array{
     *     wedding: array{state: 'unavailable'|'empty'}|array{state: 'ready', data: array{name: string, statusLabel: string, description: ?string, dateLabel: ?string, venueLabel: ?string, estimateLabel: ?string, countdownLabel: ?string}},
     *     planning: array{state: 'unavailable'|'empty'}|array{state: 'ready', data: array{eligibleTasks: int, completedTasks: int, progressPercent: int}},
     *     budget: array{state: 'unavailable'|'empty'}|array{state: 'ready', data: array{estimate: string, actualExpense: string, remainingBudget: string, knownPaid: string, totalPaid: ?string, remainingPayment: ?string, paymentPercent: ?string, paymentDataComplete: bool, unknownPaymentExpenses: int, overBudget: bool, categories: list<array{key: string, name: string, estimate: string}>}},
     *     activities: array{state: 'unavailable'}|array{state: 'empty', sources: non-empty-list<'event'|'appointment'>}|array{state: 'ready', sources: non-empty-list<'event'|'appointment'>, data: list<array{key: string, kind: 'event'|'appointment', timing: 'ongoing'|'upcoming', title: string, dateLabel: string, timeLabel: ?string, location: ?string}>},
     *     guests: array{state: 'unavailable'|'empty'}|array{state: 'ready', data: array{totalGroups: int, attendingGroups: int, decliningGroups: int, pendingGroups: int, attendingPeople: int, confirmationPercent: int, requiresReview: bool}}
     * }
     */
    public function handle(User $actor, Wedding $wedding, CarbonImmutable $now): array
    {
        $data = self::unavailable();
        if (! self::hasExactKey($wedding)) {
            return $data;
        }
        $actor = User::query()->findOrFail($actor->getRawOriginal('id'));
        $wedding = Wedding::query()->findOrFail($wedding->getRawOriginal('id'));
        if (! self::hasExactKey($wedding)) {
            return $data;
        }
        Gate::forUser($actor)->authorize('view', $wedding);
        if (! $actor->isEligibleForWeddingInvitation() || $wedding->onboarding_status !== 'completed') {
            return $data;
        }
        $capabilities = $this->capabilities($actor, $wedding);
        $data['wedding'] = ['state' => 'ready', 'data' => $this->weddingSummary($wedding, $now)];
        if ($capabilities['planning']) {
            $counts = $wedding->tasks()->whereIn('status', ['todo', 'in_progress', 'completed'])
                ->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status');
            $completed = (int) ($counts['completed'] ?? 0);
            $total = $completed + (int) ($counts['todo'] ?? 0) + (int) ($counts['in_progress'] ?? 0);
            if ($total <= 9007199254740991) {
                $data['planning'] = $total === 0 ? ['state' => 'empty'] : ['state' => 'ready', 'data' => [
                    'eligibleTasks' => $total, 'completedTasks' => $completed, 'progressPercent' => intdiv($completed * 100 + intdiv($total, 2), $total),
                ]];
            }
        }
        if ($capabilities['budget']) {
            $budget = $this->budgets->forDashboard($actor, $wedding);
            $f = $budget['financials'];
            if ($f['unknown_payment_expenses_count'] <= 9007199254740991) {
                $data['budget'] = $budget['count'] === 0 ? ['state' => 'empty'] : ['state' => 'ready', 'data' => [
                    'estimate' => $f['total_estimated_budget'], 'actualExpense' => $f['total_expense'], 'remainingBudget' => $f['remaining_budget'],
                    'knownPaid' => $f['known_paid_amount'], 'totalPaid' => $f['total_paid_amount'], 'remainingPayment' => $f['remaining_payment'],
                    'paymentPercent' => $f['payment_progress_percentage'], 'paymentDataComplete' => $f['payment_data_complete'],
                    'unknownPaymentExpenses' => $f['unknown_payment_expenses_count'], 'overBudget' => $f['is_over_budget'], 'categories' => $budget['categories'],
                ]];
            }
        }
        $sources = array_keys(array_filter(['event' => $capabilities['event'], 'appointment' => $capabilities['appointment']]));
        if ($sources !== []) {
            $items = $this->activities->handle($wedding, $now, $capabilities['event'], $capabilities['appointment']);
            $data['activities'] = $items === [] ? ['state' => 'empty', 'sources' => $sources] : ['state' => 'ready', 'sources' => $sources, 'data' => $items];
        }
        if ($capabilities['guest']) {
            $g = $this->guests->dashboardStatistics($wedding);
            $total = $g['registered_groups'] - $g['removed_groups'];
            $pending = $g['without_rsvp'] + $g['pending_reconfirmation'];
            if ($total >= 0 && $total <= 9007199254740991 && $g['attending_people'] <= 9007199254740991 && $total === $g['attending_groups'] + $g['declining_groups'] + $pending + $g['review_groups']) {
                $data['guests'] = $total === 0 ? ['state' => 'empty'] : ['state' => 'ready', 'data' => [
                    'totalGroups' => $total, 'attendingGroups' => $g['attending_groups'], 'decliningGroups' => $g['declining_groups'],
                    'pendingGroups' => $pending, 'attendingPeople' => $g['attending_people'],
                    'confirmationPercent' => intdiv($g['attending_groups'] * 100 + intdiv($total, 2), $total), 'requiresReview' => $g['review_groups'] > 0,
                ]];
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function weddingSummary(Wedding $wedding, CarbonImmutable $now): array
    {
        $start = $this->date($wedding->getRawOriginal('wedding_date'));
        $end = $this->date($wedding->getRawOriginal('wedding_end_date'));
        $valid = $start !== null && $end !== null && $end >= $start;
        $cancelled = $wedding->status === 'Cancelled';
        $recognized = in_array($wedding->status, ['Planning', 'In Progress', 'Completed'], true);
        $status = $cancelled ? 'Cancelled' : ($valid && $recognized ? $this->lifecycle->handle($start, $end, $now) : 'Status belum tersedia');
        $countdown = null;
        if ($valid && $recognized && ! $cancelled) {
            $today = $now->startOfDay();
            $countdown = $today < $start ? 'H-'.$today->diffInDays($start) : ($today->isSameDay($start) ? 'Hari H' : ($today <= $end ? 'Sedang berlangsung' : 'Selesai'));
        }
        $dateLabel = $valid ? $start->locale('id')->translatedFormat('j F Y').($start->isSameDay($end) ? '' : ' – '.$end->locale('id')->translatedFormat('j F Y')) : null;
        $venue = array_filter([trim((string) $wedding->venue), trim((string) $wedding->city)], static fn (string $value): bool => $value !== '');

        return ['name' => $wedding->wedding_name, 'statusLabel' => $status, 'description' => $wedding->description,
            'dateLabel' => $dateLabel, 'venueLabel' => $venue === [] ? null : implode(', ', $venue),
            'estimateLabel' => $wedding->initial_guest_count === null ? null : 'Perkiraan awal: '.$wedding->initial_guest_count.' orang', 'countdownLabel' => $countdown];
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
            return null;
        }
        $parts = date_parse_from_format('Y-m-d', $value);
        if ($parts['warning_count'] || $parts['error_count'] || $parts['year'] < 1000) {
            return null;
        }

        return CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Asia/Jakarta');
    }
}
