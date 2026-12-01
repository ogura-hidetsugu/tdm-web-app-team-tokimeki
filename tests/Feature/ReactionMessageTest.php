<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReactionMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_reaction_messages_describe_the_selection_only(): void
    {
        $user = User::factory()->create();
        $group = Group::create(['name' => 'テスト家族']);
        Membership::create(['group_id' => $group->id, 'user_id' => $user->id, 'role' => 'admin', 'is_active' => true]);
        $this->actingAs($user);

        foreach ([
            'bought' => '「買ったよ！」を選びました。',
            'used' => '「使ったよ！」を選びました。',
            'thanks' => '「ありがとう！」を選びました。',
            'unknown' => 'リアクションを選びました。',
        ] as $reaction => $message) {
            $this->post('/family/reaction', ['reaction' => $reaction])
                ->assertRedirect()
                ->assertSessionHas('success', $message);
        }
    }
}
