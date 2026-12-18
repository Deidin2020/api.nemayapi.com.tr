<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outreach_communications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('agency_id')->constrained('agencies_companies')->restrictOnDelete();
            $table->foreignId('contact_id')->constrained('agency_contacts')->restrictOnDelete();
            $table->foreignId('sales_employee_id')->constrained('profiles')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('occurred_at');
            $table->date('outreach_day');
            $table->string('channel', 20);
            $table->string('response', 20);
            $table->string('whatsapp_group', 20);
            $table->string('group_follow_up', 10)->nullable();
            $table->string('visited_project', 10);
            $table->string('photographed_project', 10)->nullable();
            $table->text('notes')->nullable();
            $table->date('next_follow_up')->nullable();
            $table->boolean('is_follow_up_open')->default(false);
            $table->foreignId('completed_follow_up_id')->nullable()->unique()
                ->constrained('outreach_communications')->restrictOnDelete();
            $table->timestamps();

            $table->index(['project_id', 'outreach_day', 'sales_employee_id', 'contact_id'], 'outreach_project_day_employee_contact');
            $table->index(['project_id', 'agency_id', 'occurred_at'], 'outreach_project_agency_time');
            $table->index(['project_id', 'is_follow_up_open', 'next_follow_up'], 'outreach_project_open_follow_up');
            $table->index(['project_id', 'contact_id', 'is_follow_up_open'], 'outreach_project_contact_open');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outreach_communications');
    }
};
