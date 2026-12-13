<?php

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

test('login page displays forgot password link and forgot password page renders', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Lupa kata sandi?')
        ->assertSee(route('password.request'));

    $this->get(route('password.request'))
        ->assertOk()
        ->assertSee('Lupa Kata Sandi?');
});

test('password reset link can be requested and sends custom notification email', function () {
    Notification::fake();

    $user = User::create([
        'nama' => 'Budi Warga',
        'email' => 'budi@example.com',
        'no_hp' => '081234567890',
        'password' => bcrypt('old-password'),
        'role' => 'user',
        'status' => 'aktif',
    ]);

    $response = $this->post(route('password.email'), [
        'email' => 'budi@example.com',
    ]);

    $response->assertSessionHas('success');

    Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user) {
        $mail = $notification->toMail($user);
        $rendered = $mail->render();

        expect($mail->subject)->toBe('Reset Kata Sandi Akun SOSPORA');
        expect($rendered)->toContain('Halo, Budi Warga!');
        expect($rendered)->toContain('Reset Kata Sandi');
        expect($rendered)->toContain(route('password.reset', [
            'token' => $notification->token,
            'email' => 'budi@example.com',
        ]));

        return true;
    });
});

test('forgot password returns error for unregistered email', function () {
    Notification::fake();

    $response = $this->post(route('password.email'), [
        'email' => 'tidakada@example.com',
    ]);

    $response->assertSessionHasErrors('email');
    Notification::assertNothingSent();
});

test('password can be reset with valid token and user can login with new password', function () {
    Notification::fake();

    $user = User::create([
        'nama' => 'Siti Warga',
        'email' => 'siti@example.com',
        'no_hp' => '081298765432',
        'password' => bcrypt('old-password'),
        'role' => 'user',
        'status' => 'aktif',
    ]);

    $this->post(route('password.email'), ['email' => 'siti@example.com'])
        ->assertSessionHas('success');

    $capturedToken = null;

    Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use (&$capturedToken) {
        $capturedToken = $notification->token;

        return true;
    });

    expect($capturedToken)->not->toBeNull();

    $this->get(route('password.reset', ['token' => $capturedToken, 'email' => 'siti@example.com']))
        ->assertOk()
        ->assertSee('Atur Ulang Kata Sandi');

    $resetResponse = $this->post(route('password.update'), [
        'token' => $capturedToken,
        'email' => 'siti@example.com',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ]);

    $resetResponse->assertRedirect(route('login'))
        ->assertSessionHas('success');

    $user->refresh();
    expect(Hash::check('new-password-123', $user->password))->toBeTrue();

    // Token cannot be reused
    $this->post(route('password.update'), [
        'token' => $capturedToken,
        'email' => 'siti@example.com',
        'password' => 'another-password-123',
        'password_confirmation' => 'another-password-123',
    ])->assertSessionHasErrors('email');

    // Login succeeds with the new password
    $this->post(route('login.post'), [
        'email' => 'siti@example.com',
        'password' => 'new-password-123',
    ])->assertRedirect(route('user.dashboard'));
});

test('password reset fails with invalid token', function () {
    $user = User::create([
        'nama' => 'Andi Warga',
        'email' => 'andi@example.com',
        'no_hp' => '081200001111',
        'password' => bcrypt('old-password'),
        'role' => 'user',
        'status' => 'aktif',
    ]);

    $response = $this->post(route('password.update'), [
        'token' => 'invalid-token',
        'email' => 'andi@example.com',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ]);

    $response->assertSessionHasErrors('email');
    expect(Hash::check('old-password', $user->fresh()->password))->toBeTrue();
});
