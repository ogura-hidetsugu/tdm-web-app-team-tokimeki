<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Item;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FamilyMembershipTest extends TestCase
{
    use RefreshDatabase;

    private function membership(Group $group, User $user, string $role = 'member', bool $active = true): Membership
    {
        return Membership::create(['group_id' => $group->id, 'user_id' => $user->id, 'role' => $role, 'is_active' => $active]);
    }

    public function test_names_permissions_and_placeholder_creation(): void
    {
        $group = Group::create(['name' => '家族']);
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $adminMembership = $this->membership($group, $admin, 'admin');
        $memberMembership = $this->membership($group, $member);
        $this->actingAs($admin)->post('/family/members', ['display_name' => '表示だけ', 'role' => 'admin'])->assertRedirect();
        $placeholder = User::where('display_name', '表示だけ')->firstOrFail();
        $placeholderMembership = Membership::where('user_id', $placeholder->id)->firstOrFail();
        $this->assertTrue((bool) $placeholder->is_placeholder);
        $this->assertFalse((bool) $placeholder->is_active);
        $this->assertSame('member', $placeholderMembership->role);
        $this->put('/family/members/' . $placeholderMembership->id . '/name', ['display_name' => '変更'])->assertRedirect();
        $this->put('/family/members/' . $memberMembership->id . '/name', ['display_name' => '不可'])->assertForbidden();
        $this->put('/family/members/' . $adminMembership->id . '/name', ['display_name' => '自分'])->assertRedirect();
        $this->post('/family/members/' . $placeholderMembership->id . '/promote')->assertForbidden();
        $this->actingAs($member)->post('/family/members', ['display_name' => '不可'])->assertForbidden();
        $this->delete('/family/members/' . $placeholderMembership->id)->assertForbidden();
        $this->put('/family/members/' . $placeholderMembership->id . '/name', ['display_name' => '不可'])->assertForbidden();
        $this->assertSame('変更', $placeholder->fresh()->display_name);
    }

    public function test_removal_requires_admin_protects_last_admin_and_preserves_user_and_history(): void
    {
        $group = Group::create(['name' => '家族']);
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $adminMembership = $this->membership($group, $admin, 'admin');
        $memberMembership = $this->membership($group, $member);
        $item = Item::create(['group_id' => $group->id, 'name' => '記録商品', 'created_by_user_id' => $member->id]);
        $this->actingAs($admin)->delete('/family/members/' . $adminMembership->id)->assertSessionHasErrors('member');
        $this->post('/family/members/' . $memberMembership->id . '/promote')->assertRedirect();
        $this->delete('/family/members/' . $adminMembership->id)->assertRedirect('/groups');
        $this->assertFalse((bool) $adminMembership->fresh()->is_active);
        $this->actingAs($member)->delete('/family/members/' . $memberMembership->id)->assertSessionHasErrors('member');
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
        $this->assertSame($member->id, $item->fresh()->created_by_user_id);
    }

    public function test_removed_user_cannot_see_old_family_or_automatically_switch_and_can_rejoin(): void
    {
        $old = Group::create(['name' => '元の家族']);
        $other = Group::create(['name' => '別の家族']);
        $user = User::factory()->create();
        $membership = $this->membership($old, $user);
        $this->membership($other, $user);
        Item::create(['group_id' => $old->id, 'name' => '非公開商品', 'created_by_user_id' => $user->id]);
        $this->actingAs($user)->post('/groups/' . $old->id . '/select')->assertRedirect('/');
        $this->get('/items')->assertOk()->assertSee('非公開商品');
        $membership->update(['is_active' => false]);
        $this->get('/items')->assertRedirect('/groups');
        $this->get('/groups')->assertOk()->assertDontSee('元の家族')->assertDontSee('非公開商品')->assertSee('別の家族');
        session()->forget('current_group.' . $user->id);
        $this->get('/')->assertRedirect('/groups');
        $this->post('/groups/join', ['invite_code' => 'invalid'])->assertSessionHasErrors('invite_code');
        $this->post('/groups/join', ['invite_code' => $old->invite_code])->assertRedirect('/');
        $this->assertTrue((bool) $membership->fresh()->is_active);
        $this->assertSame('member', $membership->fresh()->role);
        $this->get('/items')->assertOk()->assertSee('非公開商品');
    }

    public function test_inactive_and_foreign_memberships_cannot_leak_or_be_managed(): void
    {
        $group = Group::create(['name' => '家族']);
        $foreign = Group::create(['name' => '別家族']);
        $admin = User::factory()->create();
        $other = User::factory()->create();
        $inactive = User::factory()->create();
        $this->membership($group, $admin, 'admin');
        $foreignMembership = $this->membership($foreign, $other, 'admin');
        $this->membership($foreign, $inactive, 'member', false);
        Item::create(['group_id' => $foreign->id, 'name' => '秘密商品', 'created_by_user_id' => $other->id]);
        $this->actingAs($inactive)->get('/')->assertRedirect('/groups');
        $this->get('/groups')->assertDontSee('秘密商品')->assertDontSee('別家族');
        $this->post('/groups/' . $foreign->id . '/select')->assertNotFound();
        $this->actingAs($admin)->delete('/family/members/' . $foreignMembership->id)->assertNotFound();
        $this->post('/family/members/' . $foreignMembership->id . '/promote')->assertNotFound();
        $this->put('/family/members/' . $foreignMembership->id . '/name', ['display_name' => '不可'])->assertNotFound();
    }
}
