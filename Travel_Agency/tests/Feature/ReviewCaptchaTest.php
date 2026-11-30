<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ReviewCaptchaTest extends TestCase
{
    use RefreshDatabase;

    public function test_reviews_page_displays_turnstile_widget_when_configured(): void
    {
        config([
            'services.turnstile.site_key' => 'test-site-key',
            'services.turnstile.secret_key' => 'test-secret-key',
        ]);

        $this->get('/reviews')
            ->assertOk()
            ->assertSee('class="cf-turnstile"', false)
            ->assertSee('data-appearance="always"', false)
            ->assertSee('data-sitekey="test-site-key"', false);
    }

    public function test_review_is_created_after_turnstile_verification(): void
    {
        config([
            'services.turnstile.site_key' => 'test-site-key',
            'services.turnstile.secret_key' => 'test-secret-key',
        ]);

        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true]),
        ]);

        $response = $this->from('/reviews')->post('/reviews', [
            'reviewer_name' => 'Taylor Traveler',
            'reviewer_email' => 'taylor@example.com',
            'rating' => 5,
            'review_text' => 'A wonderful trip with unforgettable experiences.',
            'cf-turnstile-response' => 'valid-turnstile-token',
        ]);

        $response->assertRedirect('/reviews');
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('reviews', [
            'reviewer_name' => 'Taylor Traveler',
            'status' => 'pending',
        ]);

        Http::assertSent(fn ($request) => $request['secret'] === 'test-secret-key'
            && $request['response'] === 'valid-turnstile-token');
    }

    public function test_review_is_rejected_when_turnstile_verification_fails(): void
    {
        config([
            'services.turnstile.site_key' => 'test-site-key',
            'services.turnstile.secret_key' => 'test-secret-key',
        ]);

        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => false,
                'error-codes' => ['invalid-input-response'],
            ]),
        ]);

        $response = $this->from('/reviews')->post('/reviews', [
            'reviewer_name' => 'Taylor Traveler',
            'rating' => 5,
            'review_text' => 'A wonderful trip with unforgettable experiences.',
            'cf-turnstile-response' => 'invalid-turnstile-token',
        ]);

        $response->assertRedirect('/reviews');
        $response->assertSessionHasErrors('captcha');
        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_review_is_rejected_when_turnstile_is_not_configured(): void
    {
        config([
            'services.turnstile.site_key' => null,
            'services.turnstile.secret_key' => null,
        ]);

        $response = $this->from('/reviews')->post('/reviews', []);

        $response->assertRedirect('/reviews');
        $response->assertSessionHasErrors('captcha');
        $this->assertDatabaseCount('reviews', 0);
    }
}
