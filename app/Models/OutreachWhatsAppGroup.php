<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OutreachWhatsAppGroup extends Model
{
    protected $table = 'outreach_whatsapp_groups';

    protected $fillable = ['agency_id', 'project_id', 'communication_id', 'sales_employee_id', 'created_on'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Profile::class, 'sales_employee_id')->withTrashed();
    }
}
