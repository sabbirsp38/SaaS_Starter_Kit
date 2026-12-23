<?php

it('exposes a health endpoint', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('data.status', 'ok')
        ->assertHeader('X-Request-ID');
});

it('sends security headers', function () {
    $this->getJson('/api/v1/plans')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY');
});

it('returns errors in the standard format', function () {
    $this->getJson('/api/v1/does-not-exist')
        ->assertStatus(404)
        ->assertJsonStructure(['error' => ['code', 'message', 'fields']]);

    $this->getJson('/api/v1/me')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('publishes an OpenAPI document', function () {
    $this->artisan('scramble:export', ['--path' => storage_path('app/openapi-test.json')])->assertSuccessful();

    $document = json_decode((string) file_get_contents(storage_path('app/openapi-test.json')), true);
    @unlink(storage_path('app/openapi-test.json'));

    expect($document['openapi'])->toStartWith('3.');
    expect($document['paths'])->toHaveKeys(['/v1/auth/login', '/v1/organizations/{org}/projects']);
    expect($document['servers'][0]['url'])->toEndWith('/api');
});
