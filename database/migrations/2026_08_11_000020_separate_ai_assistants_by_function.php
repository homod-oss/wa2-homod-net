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
        // Preserve assistants, knowledge links, and WhatsApp group mappings.
    }
};
