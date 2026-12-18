<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outreach_whatsapp_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agency_id')->unique()->constrained('agencies_companies')->restrictOnDelete();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('communication_id')->unique()->constrained('outreach_communications')->restrictOnDelete();
            $table->foreignId('sales_employee_id')->constrained('profiles')->restrictOnDelete();
            $table->date('created_on');
            $table->timestamps();

            $table->index(['project_id', 'created_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outreach_whatsapp_groups');
    }
};
