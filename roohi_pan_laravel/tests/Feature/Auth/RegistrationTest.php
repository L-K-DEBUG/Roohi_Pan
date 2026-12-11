<?php

test('registration screen can be rendered', function () {
    $response = $this->get('/register');

    $response->assertStatus(200);
});

test('new users can register', function () {
    $response = $this->post('/register', [
        'username' => 'test-user',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('pos.index', absolute: false));
    $this->assertDatabaseHas('users', ['username' => 'test-user', 'role' => 'owner']);
});

test('public registration cannot grant owner privileges after the first account', function () {
    \App\Models\User::factory()->create(['role' => 'owner']);

    $this->post('/register', [
        'username' => 'new-employee',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => 'owner',
    ])->assertRedirect(route('pos.index', absolute: false));

    $this->assertDatabaseHas('users', ['username' => 'new-employee', 'role' => 'employee']);
});

test('owner account can be provisioned from the console without exposing its password', function () {
    $this->artisan('app:create-owner')
        ->expectsQuestion('Owner username', 'admin')
        ->expectsQuestion('Email address (optional)', '')
        ->expectsQuestion('Password', 'a-long-test-password')
        ->expectsQuestion('Confirm password', 'a-long-test-password')
        ->expectsOutput("Owner account 'admin' created.")
        ->assertExitCode(0);

    $owner = \App\Models\User::query()->where('username', 'admin')->firstOrFail();

    expect($owner->role)->toBe('owner')
        ->and(\Illuminate\Support\Facades\Hash::check('a-long-test-password', $owner->password))->toBeTrue();
});
