<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReactionMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_reaction_messages_describe_the_selection_only(): void
    {
        $this->actingAs(User::factory()->create());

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
