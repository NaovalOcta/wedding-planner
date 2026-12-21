<?php

namespace App\Actions\Weddings;

use App\Actions\Appointments\BuildAppointmentReadQuery;
use App\Actions\Appointments\CalculateAppointmentPeriod;
use App\Actions\Appointments\DetermineAppointmentEffectiveStatus;
use App\Models\Event;
use App\Models\Wedding;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ListWeddingDashboardActivities
{
    public function __construct(private BuildAppointmentReadQuery $read, private CalculateAppointmentPeriod $period, private DetermineAppointmentEffectiveStatus $status) {}

    /** @return list<array<string, mixed>> */
    public function handle(Wedding $wedding, CarbonImmutable $now, bool $canViewEvents, bool $canViewAppointments): array
    {
        $items = [];
        if ($canViewEvents) {
            $utc = $now->utc();
            $events = Event::query()->where('wedding_id', $wedding->id)->where('status', 'Scheduled')
                ->whereNotNull('start_at')->whereNotNull('end_at')->whereColumn('end_at', '>', 'start_at')
                ->where('end_at', '>', $utc)->orderByRaw('CASE WHEN start_at <= ? THEN 0 ELSE 1 END', [$utc])
                ->orderBy('start_at')->orderBy('id')->limit(4)->get(['id', 'title', 'start_at', 'end_at', 'location']);
            foreach ($events as $event) {
                $start = $event->start_at->setTimezone('Asia/Jakarta');
                $end = $event->end_at->setTimezone('Asia/Jakarta');
                $items[] = ['key' => (string) $event->getRawOriginal('id'), 'kind' => 'event', 'timing' => $start <= $now ? 'ongoing' : 'upcoming',
                    'title' => $event->title, 'dateLabel' => $this->dateLabel($start, $end),
                    'timeLabel' => $start->format('H:i').'–'.$end->format('H:i').' WIB', 'location' => $event->location,
                    '_start' => $start->getTimestamp()];
            }
        }
        if ($canViewAppointments) {
            $base = $this->read->handle($wedding, $now)->where('priority', '<', 2)
                ->whereRaw("appointment_date >= '1000-01-01' AND DAY(appointment_date) BETWEEN 1 AND DAY(LAST_DAY(appointment_date))")
                ->whereRaw('(start_time IS NULL OR TIME_TO_SEC(start_time) BETWEEN 0 AND 86399)')
                ->whereRaw('(duration IS NULL OR (start_time IS NOT NULL AND duration BETWEEN 1 AND 1440))');
            $ranked = $this->read->rankRepresentatives($base);
            $rows = DB::query()->fromSub($ranked, 'cards')->where('row_rank', 1)
                ->orderBy('priority')->orderBy('effective_start')->orderBy('id')->limit(4)
                ->get(['id', 'title', 'location', 'appointment_date', 'start_time', 'duration', 'is_cancelled', 'priority']);
            foreach ($rows as $row) {
                $period = $this->period->handle($row->appointment_date, $row->start_time, $row->duration === null ? null : (int) $row->duration);
                $status = $this->status->handle($period, (bool) $row->is_cancelled, $now)->value;
                if (! in_array($status, ['ongoing', 'upcoming'], true) || ((int) $row->priority === 0) !== ($status === 'ongoing')) {
                    throw new \UnexpectedValueException('Appointment dashboard period does not match its SQL priority.');
                }
                $time = $row->start_time === null ? null : $period['start']->format('H:i').($row->duration === null ? '' : '–'.$period['end']->format('H:i')).' WIB';
                $items[] = ['key' => (string) $row->id, 'kind' => 'appointment', 'timing' => $status,
                    'title' => $row->title, 'dateLabel' => $this->dateLabel($period['start'], $row->duration === null ? $period['start'] : $period['end']),
                    'timeLabel' => $time, 'location' => $row->location, '_start' => $period['start']->getTimestamp()];
            }
        }
        usort($items, $this->compare(...));

        return array_map(static function (array $item): array {
            unset($item['_start']);

            return $item;
        }, array_slice($items, 0, 4));
    }

    /** @param array{timing: string, _start: int, kind: string, key: string} $a
     * @param  array{timing: string, _start: int, kind: string, key: string}  $b
     */
    private function compare(array $a, array $b): int
    {
        return ($a['timing'] === 'ongoing' ? 0 : 1) <=> ($b['timing'] === 'ongoing' ? 0 : 1)
            ?: $a['_start'] <=> $b['_start']
            ?: ($a['kind'] === 'event' ? 0 : 1) <=> ($b['kind'] === 'event' ? 0 : 1)
            ?: strlen($a['key']) <=> strlen($b['key']) ?: strcmp($a['key'], $b['key']);
    }

    private function dateLabel(CarbonImmutable $start, CarbonImmutable $end): string
    {
        $label = $start->locale('id')->translatedFormat('j F Y');

        return $start->isSameDay($end) ? $label : $label.' – '.$end->locale('id')->translatedFormat('j F Y');
    }
}
