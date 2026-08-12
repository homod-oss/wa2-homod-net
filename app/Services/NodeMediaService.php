<?php

namespace App\Services;

use App\Models\WhatsappAccount;
use Illuminate\Support\Facades\Http;

class NodeMediaService
{
    public function configured(): bool
    {
        return (bool) config('services.media_node.enabled')
            && mb_strlen((string) config('services.media_node.token')) >= 32
            && mb_strlen((string) config('services.media_node.signing_key')) >= 32;
    }

    /** @return array{type:string,path:string,mime:string,name:string,size:int,location?:array}|null */
    public function persistWasender(array $message, WhatsappAccount $account): ?array
    {
        if (! $this->configured()) {
            return null;
        }
        $apiKey = (string) ($account->api_key ?: config('services.wasender.api_key'));
        if ($apiKey === '') {
            throw new \RuntimeException('WasenderAPI key is missing while processing media');
        }
        $response = Http::timeout(55)
            ->retry(2, 250)
            ->withToken((string) config('services.media_node.token'))
            ->acceptJson()
            ->post(rtrim((string) config('services.media_node.internal_url'), '/').'/v1/wasender/decrypt', [
                'apiKey' => $apiKey,
                'companyId' => $account->company_id,
                'message' => $message,
            ])->throw()->json('media');

        return is_array($response) && filled($response['type'] ?? null) ? $response : null;
    }

    public function signedUrl(string $relativePath): ?string
    {
        if (! $this->configured() || blank(config('services.media_node.public_url')) || str_starts_with($relativePath, 'geo:')) {
            return null;
        }
        $path = $this->safePath($relativePath);
        $expires = now()->timestamp + max(60, (int) config('services.media_node.url_ttl', 3600));
        $signature = hash_hmac('sha256', $path.'|'.$expires, (string) config('services.media_node.signing_key'));
        $encoded = collect(explode('/', $path))->map(fn (string $part) => rawurlencode($part))->implode('/');

        return rtrim((string) config('services.media_node.public_url'), '/').'/v1/media/'.$encoded.'?expires='.$expires.'&signature='.$signature;
    }

    /** @return array{latitude:float,longitude:float,mapUrl:string}|null */
    public function locationFromPath(?string $path): ?array
    {
        if (! is_string($path) || ! preg_match('/^geo:(-?\d+(?:\.\d+)?),(-?\d+(?:\.\d+)?)$/', $path, $match)) {
            return null;
        }
        $latitude = (float) $match[1];
        $longitude = (float) $match[2];
        if (abs($latitude) > 90 || abs($longitude) > 180) {
            return null;
        }

        return ['latitude' => $latitude, 'longitude' => $longitude, 'mapUrl' => 'https://www.google.com/maps?q='.$latitude.','.$longitude];
    }

    private function safePath(string $value): string
    {
        $path = ltrim(str_replace('\\', '/', $value), '/');
        if ($path === '' || str_contains($path, "\0") || in_array('..', explode('/', $path), true)) {
            throw new \InvalidArgumentException('Invalid media path');
        }

        return $path;
    }
}
