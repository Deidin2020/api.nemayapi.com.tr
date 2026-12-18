<?php

namespace App\Services;

use App\Models\OutreachCommunication;
use App\Models\OutreachWhatsAppGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class OutreachStatistics
{
    public static function reportTimezone(): string
    {
        return (string) config('app.report_timezone', config('app.timezone', 'UTC'));
    }

    public function forRange(int $projectId, string $from, string $to): array
    {
        return $this->forQuery(OutreachCommunication::query()->where('project_id', $projectId), $projectId, $from, $to);
    }

    public function forQuery(Builder $attempts, int $projectId, ?string $from, ?string $to): array
    {
        $dailyContacts = (clone $attempts)
            ->when($from, fn (Builder $query) => $query->where('outreach_day', '>=', $from))
            ->when($to, fn (Builder $query) => $query->where('outreach_day', '<=', $to))
            ->select(['outreach_day', 'sales_employee_id', 'contact_id'])
            ->selectRaw("MAX(CASE WHEN response = 'responded' THEN 1 ELSE 0 END) AS effective")
            ->groupBy('outreach_day', 'sales_employee_id', 'contact_id');

        $counts = DB::query()->fromSub($dailyContacts, 'daily_contacts')
            ->selectRaw('COUNT(*) AS total, COALESCE(SUM(effective), 0) AS effective')
            ->first();

        $newGroups = OutreachWhatsAppGroup::query()
            ->where('project_id', $projectId)
            ->whereIn('communication_id', (clone $attempts)->select('outreach_communications.id'))
            ->when($from, fn (Builder $query) => $query->where('created_on', '>=', $from))
            ->when($to, fn (Builder $query) => $query->where('created_on', '<=', $to))
            ->count();

        return [
            'totalContacts' => (int) $counts->total,
            'effectiveContacts' => (int) $counts->effective,
            'noResponse' => (int) $counts->total - (int) $counts->effective,
            'newWhatsAppGroups' => $newGroups,
        ];
    }
}
