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
        Schema::table('agencies_companies', function (Blueprint $table): void {
            $table->boolean('whatsapp_group_created')->default(false)->after('phone');
            $table->index('phone');
            $table->index(['created_at', 'whatsapp_group_created'], 'agencies_created_whatsapp_index');
        });

        DB::table('agencies_companies')->whereNotNull('phone')->orderBy('id')->each(function (object $agency): void {
            DB::table('agencies_companies')->where('id', $agency->id)->update([
                'phone' => PhoneNumber::normalize($agency->phone),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('agencies_companies', function (Blueprint $table): void {
            $table->dropIndex(['phone']);
            $table->dropIndex('agencies_created_whatsapp_index');
            $table->dropColumn('whatsapp_group_created');
        });
    }
};
