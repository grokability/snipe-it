<?php

namespace Tests\Feature\Users\Ui;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminFlagCannotEditSuperuserTest extends TestCase
{
    public function test_admin_actor_cannot_reset_superuser_password_via_web_update(): void
    {
        $superuser = User::factory()->superuser()->create([
            'username' => 'admin-target-'.uniqid(),
            'email' => 'admin@example.test',
        ]);
        $originalHash = $superuser->password;

        $actor = User::factory()->create([
            'permissions' => json_encode(['admin' => '1']),
        ]);

        $this->actingAs($actor)
            ->put(route('users.update', ['user' => $superuser->id]), [
                'first_name' => 'Admin',
                'last_name' => 'User',
                'username' => $superuser->username,
                'email' => $superuser->email,
                'password' => 'XvTakeover789!NewPassword',
                'password_confirmation' => 'XvTakeover789!NewPassword',
            ]);

        $superuser->refresh();

        $this->assertSame(
            $originalHash,
            $superuser->password,
            'An admin actor must not be able to change a superuser password through /users/{id} PUT',
        );
        $this->assertFalse(
            Hash::check('XvTakeover789!NewPassword', $superuser->password),
            'The reporter-claimed new password must not have been persisted',
        );
    }

    public function test_admin_actor_cannot_change_superuser_username_or_email(): void
    {
        $superuser = User::factory()->superuser()->create([
            'username' => 'admin-target-'.uniqid(),
            'email' => 'admin@example.test',
        ]);
        $originalUsername = $superuser->username;
        $originalEmail = $superuser->email;

        $actor = User::factory()->create([
            'permissions' => json_encode(['admin' => '1']),
        ]);

        $this->actingAs($actor)
            ->put(route('users.update', ['user' => $superuser->id]), [
                'first_name' => 'Admin',
                'last_name' => 'User',
                'username' => 'attacker-takeover',
                'email' => 'attacker@example.test',
            ]);

        $superuser->refresh();

        $this->assertSame($originalUsername, $superuser->username);
        $this->assertSame($originalEmail, $superuser->email);
    }
}
