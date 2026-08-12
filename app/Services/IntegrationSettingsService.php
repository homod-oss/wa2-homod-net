<?php

namespace App\Services;

use App\Models\IntegrationConnection;

class IntegrationSettingsService
{
    public function connection(string $provider, ?string $companyId, bool $activeOnly = true): ?IntegrationConnection
    {
        if (! $companyId) {
            return null;
        }

        return IntegrationConnection::query()
            ->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('provider', $provider)
            ->when($activeOnly, fn ($query) => $query->where('status', 'active'))
            ->latest('updated_at')
            ->first();
    }

    public function openAi(?string $companyId): array
    {
        $saved = $this->connection('openai', $companyId)?->encrypted_config ?? [];

        return [
            'key' => $saved['api_key'] ?? config('services.openai.key'),
            'model' => $saved['model'] ?? config('services.openai.model'),
            'base_url' => $saved['base_url'] ?? config('services.openai.base_url'),
        ];
    }
}
