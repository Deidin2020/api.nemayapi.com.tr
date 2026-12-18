<?php

namespace App\Models;

use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AgencyContact extends Model
{
    protected $fillable = ['agency_id', 'name', 'identity', 'phone'];

    public static function identity(string $name, ?string $phone): string
    {
        return hash('sha256', json_encode(
            [Str::lower(Str::squish($name)), PhoneNumber::normalize($phone)],
            JSON_THROW_ON_ERROR,
        ));
    }

    public static function findOrCreateForAgency(int $agencyId, string $name, ?string $phone): self
    {
        $name = Str::squish($name);

        return static::query()->firstOrCreate(
            ['agency_id' => $agencyId, 'identity' => static::identity($name, $phone)],
            ['name' => $name, 'phone' => $phone],
        );
    }
}
