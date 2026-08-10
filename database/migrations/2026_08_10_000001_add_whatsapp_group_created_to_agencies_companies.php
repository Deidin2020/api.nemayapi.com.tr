<?php

use App\Support\PhoneNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('agencies_companies', 'whatsapp_group_created')) {
            Schema::table('agencies_companies', function (Blueprint $table): void {
                $table->boolean('whatsapp_group_created')->default(false)->after('phone');
            });
        }

        if (! Schema::hasIndex('agencies_companies', 'agencies_companies_phone_index')) {
            Schema::table('agencies_companies', function (Blueprint $table): void {
                $table->index('phone');
            });
        }

        if (! Schema::hasIndex('agencies_companies', 'agencies_created_whatsapp_index')) {
            Schema::table('agencies_companies', function (Blueprint $table): void {
                $table->index(['created_at', 'whatsapp_group_created'], 'agencies_created_whatsapp_index');
            });
        }

        DB::table('agencies_companies')->whereNotNull('phone')->orderBy('id')->each(function (object $agency): void {
            DB::table('agencies_companies')->where('id', $agency->id)->update([
                'phone' => PhoneNumber::normalize($agency->phone),
            ]);
        });
    }

    public function down(): void
    {
        if (Schema::hasIndex('agencies_companies', 'agencies_companies_phone_index')) {
            Schema::table('agencies_companies', function (Blueprint $table): void {
                $table->dropIndex('agencies_companies_phone_index');
            });
        }

        if (Schema::hasIndex('agencies_companies', 'agencies_created_whatsapp_index')) {
            Schema::table('agencies_companies', function (Blueprint $table): void {
                $table->dropIndex('agencies_created_whatsapp_index');
            });
        }

        if (Schema::hasColumn('agencies_companies', 'whatsapp_group_created')) {
            Schema::table('agencies_companies', function (Blueprint $table): void {
                $table->dropColumn('whatsapp_group_created');
            });
        }
    }
};
