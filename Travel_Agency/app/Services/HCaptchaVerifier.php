<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class HCaptchaVerifier
{
    public function isConfigured(): bool
    {
        return filled(config('services.hcaptcha.site_key'))
            && filled(config('services.hcaptcha.secret_key'));
    }

    public function verify(string $token): bool
    {
        try {
            $response = Http::asForm()
                ->timeout(10)
                ->post('https://api.hcaptcha.com/siteverify', [
                    'secret' => config('services.hcaptcha.secret_key'),
                    'response' => $token,
                    'sitekey' => config('services.hcaptcha.site_key'),
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('hCaptcha verification request failed.', [
                'exception' => $exception->getMessage(),
            ]);

            return false;
        }

        if (! $response->successful() || ! $response->json('success')) {
            Log::notice('hCaptcha rejected a form submission.', [
                'status' => $response->status(),
                'error_codes' => $response->json('error-codes', []),
            ]);

            return false;
        }

        return true;
    }
}
