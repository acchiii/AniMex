<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Throwable;

class ReCaptcha implements ValidationRule
{
    protected float $minScore;

    protected string $action;

    public function __construct(float $minScore = 0.5, string $action = '')
    {
        $this->minScore = $minScore;
        $this->action = $action;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! config('services.recaptcha.enabled', false)) {
            return;
        }

        $secret = config('services.recaptcha.secret_key');
        if (! is_string($secret) || $secret === '') {
            $fail('The reCAPTCHA verification failed. Please try again.');

            return;
        }

        try {
            $response = Http::asForm()->timeout(10)->post('https://www.google.com/recaptcha/api/siteverify', [
                'secret' => $secret,
                'response' => $value,
                'remoteip' => request()->ip(),
            ]);
            $result = $response->json();
        } catch (Throwable) {
            $fail('The reCAPTCHA verification failed. Please try again.');

            return;
        }

        if (! $response->successful() || ! is_array($result) || ! ($result['success'] ?? false)) {
            $fail('The reCAPTCHA verification failed. Please try again.');

            return;
        }

        $score = $result['score'] ?? null;
        if ($this->minScore > 0 && (! is_numeric($score) || (float) $score < $this->minScore)) {
            $fail('The reCAPTCHA verification failed. Please try again.');

            return;
        }

        if ($this->action !== '' && ($result['action'] ?? null) !== $this->action) {
            $fail('The reCAPTCHA verification failed. Please try again.');
        }
    }
}
