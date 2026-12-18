<?php

use App\Models\AgencyContact;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('agency_contacts')) {
            Schema::create('agency_contacts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('agency_id')->constrained('agencies_companies')->restrictOnDelete();
                $table->string('name');
                $table->char('identity', 64);
                $table->string('phone', 50)->nullable();
                $table->timestamps();
                $table->unique(['agency_id', 'identity']);
            });
        }

        $now = now();
        DB::table('agencies_companies')
            ->select(['id', 'contact_person', 'phone'])
            ->whereNotNull('contact_person')
            ->chunkById(500, function ($agencies) use ($now): void {
                $contacts = $agencies->map(function ($agency) use ($now): array {
                    $name = Str::squish($agency->contact_person);

                    return [
                        'agency_id' => $agency->id,
                        'name' => $name,
                        'identity' => AgencyContact::identity($name, $agency->phone),
                        'phone' => $agency->phone,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                })->filter(fn (array $contact) => $contact['name'] !== '')->values()->all();

                if ($contacts !== []) {
                    DB::table('agency_contacts')->insertOrIgnore($contacts);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_contacts');
    }
};
