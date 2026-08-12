<?php

use App\Support\FunctionalAssistantSchema;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        FunctionalAssistantSchema::repair();
    }

    public function down(): void
    {
        // Repair migration is intentionally irreversible to protect data.
    }
};
