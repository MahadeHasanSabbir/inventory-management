<?php

use App\Http\Middleware\SecurityHeaders;

it('sends hardening headers and a content security policy on pages', function () {
    $response = $this->get('/');

    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeaderMissing('Strict-Transport-Security');

    $csp = (string) $response->headers->get('Content-Security-Policy');

    expect($csp)->toContain("default-src 'self'")
        ->toContain("object-src 'none'")
        ->toContain("frame-ancestors 'self'")
        ->not->toContain('cdn.jsdelivr.net');
});

it('lets the API docs load their CDN assets', function () {
    $request = request()->create('/docs/api');
    $response = app(SecurityHeaders::class)->handle($request, fn () => response('docs'));

    expect((string) $response->headers->get('Content-Security-Policy'))->toContain('https://cdn.jsdelivr.net');
});

it('sends the policy report-only when asked', function () {
    config(['security.headers.csp_report_only' => true]);

    $this->get('/')
        ->assertHeaderMissing('Content-Security-Policy')
        ->assertHeader('Content-Security-Policy-Report-Only');
});

it('sends HSTS only over HTTPS in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $secure = request()->create('https://example.test/');
    $plain = request()->create('http://example.test/');
    $middleware = app(SecurityHeaders::class);

    expect($middleware->handle($secure, fn () => response('ok'))->headers->has('Strict-Transport-Security'))->toBeTrue()
        ->and($middleware->handle($plain, fn () => response('ok'))->headers->has('Strict-Transport-Security'))->toBeFalse();
});

it('adds the headers to API responses too', function () {
    $this->getJson('/api/v1/products')->assertHeader('X-Content-Type-Options', 'nosniff');
});
