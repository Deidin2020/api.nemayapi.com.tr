<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AgencyCompany extends Model
{
    use SoftDeletes;

    protected $table = 'agencies_companies';

    protected $fillable = [
        'name',
        'normalized_name',
        'category',
        'contact_person',
        'phone',
        'whatsapp_group_created',
        'email',
        'address',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'whatsapp_group_created' => 'boolean',
        ];
    }

    public function outreachCommunications(): HasMany
    {
        return $this->hasMany(OutreachCommunication::class, 'agency_id');
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class, 'agency_id');
    }

    public function projectVisits(): HasMany
    {
        return $this->hasMany(ProjectVisit::class, 'agency_id');
    }

    public function companyVisits(): HasMany
    {
        return $this->hasMany(CompanyVisit::class, 'agency_id');
    }
}
