<?php

namespace App\Services;

use App\Models\AgencyCompany;
use App\Models\AgencyContact;
use App\Models\OutreachCommunication;
use App\Models\OutreachWhatsAppGroup;
use App\Models\User;
use App\Support\ApiError;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OutreachCommunicationWriter
{
    public function save(
        int $projectId,
        User $user,
        bool $manager,
        array $input,
        ?OutreachCommunication $record = null,
    ): OutreachCommunication {
        return DB::transaction(function () use ($projectId, $user, $manager, $input, $record): OutreachCommunication {
            if ($record) {
                $agencyId = (int) $record->agency_id;
            } else {
                $agencyId = (int) Validator::make($input, ['agencyId' => ['required', 'integer', 'min:1']])
                    ->validate()['agencyId'];
            }

            $agency = AgencyCompany::query()->lockForUpdate()->find($agencyId);
            if (! $agency) {
                throw ValidationException::withMessages(['agencyId' => 'Select an active agency.']);
            }

            $group = OutreachWhatsAppGroup::query()->where('agency_id', $agencyId)->lockForUpdate()->first();
            $record = $record
                ? OutreachCommunication::query()->where('project_id', $projectId)->lockForUpdate()->findOrFail($record->id)
                : new OutreachCommunication;

            $data = $this->validateInput($record, $group, $input);
            $contact = AgencyContact::query()->where('agency_id', $agencyId)->find($data['contactId']);
            if (! $contact) {
                throw ValidationException::withMessages(['contactId' => 'Select a contact belonging to the agency.']);
            }

            if (! $record->exists) {
                $employee = $user->profile()->where('is_active', true)->first();
                if (! $employee) {
                    throw ValidationException::withMessages(['salesEmployeeId' => 'An active staff profile is required.']);
                }

                $record->fill([
                    'project_id' => $projectId,
                    'agency_id' => $agencyId,
                    'contact_id' => $contact->id,
                    'sales_employee_id' => $employee->id,
                    'created_by' => $user->id,
                    'completed_follow_up_id' => $data['completedFollowUpId'] ?? null,
                ]);
            } else {
                $record->updated_by = $user->id;
            }

            $occurred = CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $data['dateTime'], OutreachStatistics::reportTimezone());
            $groupStatus = $data['whatsappGroup'];
            $hasOwnGroup = $group && $group->communication_id === $record->id;
            if ($groupStatus === 'new' && $group && ! $hasOwnGroup) {
                $groupStatus = 'existing';
            }

            $openFollowUp = OutreachCommunication::query()
                ->where('project_id', $projectId)
                ->where('contact_id', $contact->id)
                ->where('is_follow_up_open', true)
                ->lockForUpdate()
                ->first();

            $completedId = ($record->exists ? null : ($data['completedFollowUpId'] ?? null));
            if ($completedId !== null) {
                $this->authorizeCompletion($openFollowUp, (int) $completedId, $user, $manager);
            }

            $occurredAt = $occurred->utc()->format('Y-m-d H:i:s');
            $nextFollowUp = $data['nextFollowUp'] ?? null;
            $isCurrentFollowUp = $openFollowUp && $openFollowUp->id === $record->id;
            $scheduleChanged = ! $record->exists || $record->next_follow_up !== $nextFollowUp;
            $canReplace = $scheduleChanged && (
                ! $openFollowUp || $completedId !== null || $occurredAt >= $openFollowUp->occurred_at
            );
            $isFollowUpOpen = $nextFollowUp !== null && ($isCurrentFollowUp || $canReplace);
            $canModifyCurrent = $openFollowUp && ($manager || $openFollowUp->created_by === $user->id);
            $closesCurrent = $canModifyCurrent && ! $record->exists && $nextFollowUp === null
                && $occurredAt >= $openFollowUp->occurred_at;
            if ($openFollowUp && ! $isCurrentFollowUp && ($isFollowUpOpen || $completedId !== null || $closesCurrent)) {
                if (! $canModifyCurrent) {
                    throw new HttpResponseException(ApiError::forbidden('You cannot reschedule this follow-up.'));
                }
                $openFollowUp->update(['is_follow_up_open' => false]);
            }

            $record->fill([
                'occurred_at' => $occurredAt,
                'outreach_day' => $occurred->format('Y-m-d'),
                'channel' => $data['channel'],
                'response' => $data['response'],
                'whatsapp_group' => $groupStatus,
                'group_follow_up' => $groupStatus === 'none' ? null : $data['groupFollowUp'],
                'visited_project' => $data['visitedProject'],
                'photographed_project' => $data['visitedProject'] === 'yes' ? ($data['photographedProject'] ?? 'unknown') : null,
                'notes' => $data['notes'] ?? null,
                'next_follow_up' => $nextFollowUp,
                'is_follow_up_open' => $isFollowUpOpen,
            ])->save();

            if ($groupStatus === 'new') {
                OutreachWhatsAppGroup::query()->updateOrCreate(['agency_id' => $agencyId], [
                    'project_id' => $projectId,
                    'communication_id' => $record->id,
                    'sales_employee_id' => $record->sales_employee_id,
                    'created_on' => $data['groupCreatedDate'],
                ]);
            } elseif ($hasOwnGroup) {
                $group->delete();
            }

            return $record;
        }, attempts: 3);
    }

    private function validateInput(OutreachCommunication $record, ?OutreachWhatsAppGroup $group, array $input): array
    {
        if ($record->exists) {
            $input = array_replace([
                'dateTime' => CarbonImmutable::parse($record->occurred_at, 'UTC')
                    ->setTimezone(OutreachStatistics::reportTimezone())->format('Y-m-d\TH:i'),
                'channel' => $record->channel,
                'response' => $record->response,
                'whatsappGroup' => $record->whatsapp_group,
                'groupCreatedDate' => $group?->created_on,
                'groupFollowUp' => $record->group_follow_up,
                'visitedProject' => $record->visited_project,
                'photographedProject' => $record->photographed_project,
                'notes' => $record->notes,
                'nextFollowUp' => $record->next_follow_up,
            ], $input, [
                'agencyId' => $record->agency_id,
                'contactId' => $record->contact_id,
                'completedFollowUpId' => null,
            ]);
        }

        return Validator::make($input, [
            'agencyId' => ['required', 'integer', 'min:1'],
            'contactId' => ['required', 'integer', 'min:1'],
            'dateTime' => ['required', 'date_format:Y-m-d\TH:i'],
            'channel' => ['required', Rule::in(['phone', 'whatsapp'])],
            'response' => ['required', Rule::in(['responded', 'no_response'])],
            'whatsappGroup' => ['required', Rule::in(['none', 'existing', 'new'])],
            'groupCreatedDate' => ['required_if:whatsappGroup,new', 'nullable', 'date_format:Y-m-d'],
            'groupFollowUp' => ['required_if:whatsappGroup,existing,new', 'nullable', Rule::in(['yes', 'no'])],
            'visitedProject' => ['required', Rule::in(['yes', 'no', 'unknown'])],
            'photographedProject' => ['nullable', Rule::in(['yes', 'no', 'unknown'])],
            'notes' => ['required_if:response,responded', 'nullable', 'string', 'max:10000'],
            'nextFollowUp' => ['nullable', 'date_format:Y-m-d'],
            'completedFollowUpId' => ['nullable', 'integer', 'min:1'],
        ])->validate();
    }

    private function authorizeCompletion(?OutreachCommunication $openFollowUp, int $completedId, User $user, bool $manager): void
    {
        if (! $openFollowUp || $openFollowUp->id !== $completedId) {
            throw ValidationException::withMessages(['completedFollowUpId' => 'Select the current open follow-up for this contact.']);
        }

        if (! $manager && $openFollowUp->created_by !== $user->id) {
            throw new HttpResponseException(ApiError::forbidden('You cannot complete this follow-up.'));
        }
    }
}
