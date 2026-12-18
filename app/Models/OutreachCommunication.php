<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OutreachCommunication extends Model
{
    protected $fillable = [
        'project_id', 'agency_id', 'contact_id', 'sales_employee_id', 'created_by', 'updated_by',
        'occurred_at', 'outreach_day', 'channel', 'response', 'whatsapp_group',
        'group_follow_up', 'visited_project', 'photographed_project', 'notes',
        'next_follow_up', 'is_follow_up_open', 'completed_follow_up_id',
    ];

    protected function casts(): array
    {
        return ['is_follow_up_open' => 'boolean'];
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(AgencyCompany::class)->withTrashed();
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(AgencyContact::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'sales_employee_id')->withTrashed();
    }

    public function groupOrigin(): HasOne
    {
        return $this->hasOne(OutreachWhatsAppGroup::class, 'communication_id');
    }
}
