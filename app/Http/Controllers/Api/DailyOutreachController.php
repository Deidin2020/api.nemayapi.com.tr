<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgencyCompany;
use App\Models\AgencyContact;
use App\Models\OutreachCommunication;
use App\Models\OutreachWhatsAppGroup;
use App\Models\Profile;
use App\Models\Project;
use App\Models\User;
use App\Services\OutreachCommunicationWriter;
use App\Services\OutreachStatistics;
use App\Support\ApiError;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DailyOutreachController extends Controller
{
    private const MANAGERS = ['admin', 'project_manager', 'sales_manager'];

    public function index(Request $request, OutreachStatistics $statistics): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
            'search' => ['nullable', 'string', 'max:255'],
            'tab' => ['nullable', Rule::in(['all', 'today', 'overdue'])],
            'agency_id' => ['nullable', 'integer', 'min:1'],
            'employee_id' => ['nullable', 'integer', 'min:1'],
            'response' => ['nullable', Rule::in(['responded', 'no_response'])],
            'channel' => ['nullable', Rule::in(['phone', 'whatsapp'])],
            'group' => ['nullable', Rule::in(['none', 'existing', 'new'])],
            'visit' => ['nullable', Rule::in(['yes', 'no', 'unknown'])],
            'photo' => ['nullable', Rule::in(['yes', 'no', 'unknown', 'na'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $projectId = Project::resolveDefault()->id;
        $timezone = OutreachStatistics::reportTimezone();
        $today = now($timezone)->format('Y-m-d');
        $tab = $filters['tab'] ?? 'all';
        $from = $tab === 'all' ? ($filters['from'] ?? null) : null;
        $to = $tab === 'all' ? ($filters['to'] ?? null) : null;
        $scope = OutreachCommunication::query()->where('project_id', $projectId);
        $query = $this->applyFilters(clone $scope, $filters);

        if ($tab !== 'all') {
            $query->where('is_follow_up_open', true)->where('next_follow_up', $tab === 'today' ? '=' : '<', $today);
        }

        $stats = $statistics->forQuery($query, $projectId, $from, $to);
        $query
            ->when($from, fn (Builder $query) => $query->where('outreach_day', '>=', $from))
            ->when($to, fn (Builder $query) => $query->where('outreach_day', '<=', $to));
        $total = $query->count();
        $perPage = (int) ($filters['per_page'] ?? 10);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min((int) ($filters['page'] ?? 1), $lastPage);
        $rows = $query
            ->with(['agency', 'contact', 'employee', 'groupOrigin'])
            ->when($tab !== 'all', fn (Builder $query) => $query->orderBy('next_follow_up'))
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->forPage($page, $perPage)->get();
        $employees = Profile::withTrashed()
            ->whereIn('id', $scope->select('sales_employee_id'))
            ->orderBy('full_name')->orderBy('id')
            ->get()->map(fn (Profile $profile) => ['id' => (string) $profile->id, 'name' => $this->employeeName($profile)]);

        /** @var User $user */
        $user = $request->user();
        $roles = $user->roles()->pluck('name')->all();
        $manager = $this->isManager($roles);
        $canWrite = $manager || in_array('salesperson', $roles, true);

        return response()->json([
            'data' => $rows->map(fn (OutreachCommunication $row) => $this->communicationData($row, $user, $manager, $canWrite)),
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'total' => $total,
                'employees' => $employees,
                'time_zone' => $timezone,
            ],
            'stats' => $stats,
        ]);
    }

    public function store(Request $request, OutreachCommunicationWriter $writer): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $manager = $this->isManager($user->roles()->pluck('name')->all());
        $row = $writer->save(Project::resolveDefault()->id, $user, $manager, $request->all());

        return response()->json($this->communicationData($row->load(['agency', 'contact', 'employee', 'groupOrigin']), $user, $manager, true), 201);
    }

    public function update(Request $request, OutreachCommunication $communication, OutreachCommunicationWriter $writer): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $manager = $this->isManager($user->roles()->pluck('name')->all());
        $projectId = Project::resolveDefault()->id;
        if ($communication->project_id !== $projectId) {
            return ApiError::notFound();
        }
        if (! $manager && $communication->created_by !== $user->id) {
            return ApiError::forbidden('You cannot edit this communication.');
        }

        $row = $writer->save($projectId, $user, $manager, $request->all(), $communication);

        return response()->json($this->communicationData($row->load(['agency', 'contact', 'employee', 'groupOrigin']), $user, $manager, true));
    }

    public function context(AgencyCompany $agency): JsonResponse
    {
        $projectId = Project::resolveDefault()->id;
        $legacyName = Str::squish($agency->contact_person ?? '');
        if ($legacyName !== '') {
            AgencyContact::findOrCreateForAgency($agency->id, $legacyName, $agency->phone);
        }

        $contacts = AgencyContact::query()->where('agency_id', $agency->id)->orderBy('name')->orderBy('id')->get();
        $group = OutreachWhatsAppGroup::query()->with('employee')->where('agency_id', $agency->id)->first();
        $lastVisitStatus = OutreachCommunication::query()
            ->where('project_id', $projectId)->where('agency_id', $agency->id)
            ->where('visited_project', '!=', 'unknown')
            ->orderByDesc('occurred_at')->orderByDesc('id')->first();
        $visited = $agency->projectVisits()->where('project_id', $projectId)->exists()
            ? 'yes'
            : ($lastVisitStatus?->visited_project ?? 'unknown');
        $photographed = $visited === 'yes' ? ($lastVisitStatus?->photographed_project ?? 'unknown') : null;

        return response()->json([
            'id' => (string) $agency->id,
            'name' => $agency->name,
            'contacts' => $contacts->map($this->contactData(...)),
            'whatsappGroup' => $group || $agency->whatsapp_group_created ? 'existing' : 'none',
            ...($group ? ['groupCreatedDate' => $group->created_on, 'groupCreatedBy' => $this->employeeName($group->employee)] : []),
            'visitedProject' => $visited,
            'photographedProject' => $photographed,
        ]);
    }

    public function storeContact(Request $request, AgencyCompany $agency): JsonResponse
    {
        $input = $request->validate(['name' => ['required', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:50']]);
        $phone = PhoneNumber::normalize($input['phone'] ?? null);
        if (isset($input['phone']) && (! $phone || ! preg_match('/^\+[1-9]\d{3,14}$/', $phone))) {
            return ApiError::validation('The given data was invalid.', ['phone' => ['Enter a valid international phone number.']]);
        }
        if (Str::squish($input['name']) === '') {
            return ApiError::validation('The given data was invalid.', ['name' => ['The name field is required.']]);
        }

        $contact = AgencyContact::findOrCreateForAgency($agency->id, $input['name'], $phone);

        return response()->json($this->contactData($contact), $contact->wasRecentlyCreated ? 201 : 200);
    }

    private function applyFilters(Builder $query, array $filters): Builder
    {
        foreach ([
            'agency_id' => 'agency_id', 'employee_id' => 'sales_employee_id',
            'response' => 'response', 'channel' => 'channel', 'group' => 'whatsapp_group',
            'visit' => 'visited_project',
        ] as $filter => $column) {
            if (isset($filters[$filter])) {
                $query->where($column, $filters[$filter]);
            }
        }

        if (isset($filters['photo'])) {
            $filters['photo'] === 'na'
                ? $query->whereNull('photographed_project')
                : $query->where('photographed_project', $filters['photo']);
        }
        if (isset($filters['search'])) {
            $search = '%'.Str::lower($filters['search']).'%';
            $query->where(fn (Builder $builder) => $builder
                ->whereHas('agency', fn (Builder $agency) => $agency->whereRaw('LOWER(name) LIKE ?', [$search]))
                ->orWhereHas('contact', fn (Builder $contact) => $contact->whereRaw('LOWER(name) LIKE ?', [$search])));
        }

        return $query;
    }

    private function communicationData(OutreachCommunication $row, User $user, bool $manager, bool $canWrite): array
    {
        return [
            'id' => (string) $row->id,
            'agencyId' => (string) $row->agency_id,
            'agencyName' => $row->agency->name,
            'contactId' => (string) $row->contact_id,
            'contactName' => $row->contact->name,
            'salesEmployeeId' => (string) $row->sales_employee_id,
            'salesEmployee' => $this->employeeName($row->employee),
            'canEdit' => $canWrite && ($manager || $row->created_by === $user->id),
            'dateTime' => CarbonImmutable::parse($row->occurred_at, 'UTC')
                ->setTimezone(OutreachStatistics::reportTimezone())->format('Y-m-d\TH:i'),
            'channel' => $row->channel,
            'response' => $row->response,
            'whatsappGroup' => $row->whatsapp_group,
            'groupFollowUp' => $row->group_follow_up,
            'visitedProject' => $row->visited_project,
            'photographedProject' => $row->photographed_project,
            'notes' => $row->notes ?? '',
            ...($row->groupOrigin ? ['groupCreatedDate' => $row->groupOrigin->created_on] : []),
            ...($row->next_follow_up ? ['nextFollowUp' => $row->next_follow_up] : []),
            ...($row->completed_follow_up_id ? ['completedFollowUpId' => (string) $row->completed_follow_up_id] : []),
        ];
    }

    private function contactData(AgencyContact $contact): array
    {
        return [
            'id' => (string) $contact->id,
            'name' => $contact->name,
            ...($contact->phone ? ['phone' => $contact->phone] : []),
        ];
    }

    private function employeeName(Profile $profile): string
    {
        return $profile->full_name ?: ($profile->email ?: 'Staff');
    }

    private function isManager(array $roles): bool
    {
        return array_intersect(self::MANAGERS, $roles) !== [];
    }
}
