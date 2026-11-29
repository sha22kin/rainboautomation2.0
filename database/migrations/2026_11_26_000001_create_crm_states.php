<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Admin CRMs (designs in "desing new"): Growth CRM (Rainbow_Automation_CRM_Without_Training_Programs.html) and
// Marketing CRM (Rainbow_Automation_Marketing_CRM.html). Each keeps all its records as one JSON document; it is
// saved here (one row per CRM) instead of the browser, so every admin sees the same data.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_states', function (Blueprint $table) {
            $table->id();
            $table->string('name', 30)->unique()->comment('growth or marketing');
            $table->longText('data')->nullable()->comment('CRM records as JSON');
            $table->unsignedBigInteger('updated_by')->nullable()->comment('users.id of the last save');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_states');
    }
};
