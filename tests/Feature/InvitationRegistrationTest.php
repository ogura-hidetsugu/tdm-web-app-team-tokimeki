<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvitationRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function registration(array $overrides = []): array
    {
        return array_merge([
            'display_name' => 'テスト名',
            'email' => 'invitation@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'family_choice' => 'join',
        ], $overrides);
    }

    public function test_valid_invitation_joins_existing_family_as_member(): void
    {
        $group = Group::create(['name' => '家族']);
        $other = Group::create(['name' => '別家族']);
        $this->assertTrue($group->invite_code !== $other->invite_code);
        $this->assertSame(32, strlen($group->invite_code));

        $this->post('/register', $this->registration(['invite_code' => $group->invite_code]))
            ->assertRedirect(route('home'));

        $user = User::where('email', 'invitation@example.test')->firstOrFail();
        $this->assertSame('テスト名', $user->display_name);
        $this->assertDatabaseHas('memberships', [
            'user_id' => $user->id,
            'group_id' => $group->id,
            'role' => 'member',
            'is_active' => true,
        ]);
        $this->assertSame(2, Group::count());
    }

    public function test_invalid_or_missing_invitation_never_creates_user_or_membership(): void
    {
        $group = Group::create(['name' => '家族']);
        foreach ([null, 'invalid', 'TOKI-' . strtoupper(substr(md5($group->id . 'tokimeki'), 0, 6))] as $code) {
            $this->from('/register')->post('/register', $this->registration(['invite_code' => $code]))
                ->assertSessionHasErrors('invite_code');
            $this->assertSame(0, User::count());
            $this->assertSame(0, Membership::count());
            $this->assertSame(1, Group::count());
        }
    }

    public function test_new_family_and_display_name_are_required(): void
    {
        $this->from('/register')->post('/register', $this->registration([
            'display_name' => ' ',
            'family_choice' => 'create',
        ]))->assertSessionHasErrors('display_name');
        $this->assertSame(0, User::count());
        $this->assertSame(0, Group::count());

        $this->post('/register', $this->registration(['family_choice' => 'create']))
            ->assertRedirect(route('home'));
        $user = User::where('email', 'invitation@example.test')->firstOrFail();
        $this->assertDatabaseHas('memberships', ['user_id' => $user->id, 'role' => 'admin']);
    }

    public function test_registration_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/register', [])->assertRedirect();
        }
        $this->post('/register', [])->assertStatus(429);
    }
}
