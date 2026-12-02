<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Group;
use App\Models\Item;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    private function family(): array
    {
        $user = User::factory()->create();
        $group = Group::create(['name' => '家族']);
        Membership::create(['group_id' => $group->id, 'user_id' => $user->id, 'role' => 'admin', 'is_active' => true]);
        $group->seedDefaults();
        $this->actingAs($user);

        return [$user, $group];
    }

    public function test_add_rename_reorder_and_delete_categories(): void
    {
        [$user, $group] = $this->family();
        $this->post('/categories', ['name' => '　ペット　', 'icon' => 'box'])->assertRedirect('/categories');
        $category = Category::where('group_id', $group->id)->where('name', 'ペット')->firstOrFail();
        $this->get('/')->assertSee('ペット')->assertSee('/items?category=' . $category->id, false);
        $this->put('/categories/' . $category->id, ['name' => 'ペット用品', 'icon' => 'bottle'])->assertRedirect('/categories');
        $this->assertSame('ペット用品', $category->fresh()->name);
        $this->post('/categories/' . $category->id . '/move', ['direction' => 'up'])->assertRedirect('/categories');
        $this->assertLessThan(Category::where('group_id', $group->id)->where('name', 'その他')->firstOrFail()->sort_order, $category->fresh()->sort_order);
        $this->delete('/categories/' . $category->id)->assertRedirect('/categories');
        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_in_use_including_archived_items_cannot_be_deleted_and_filter_uses_id(): void
    {
        [$user, $group] = $this->family();
        $category = Category::where('group_id', $group->id)->where('name', '食品')->firstOrFail();
        Item::create(['group_id' => $group->id, 'category_id' => $category->id, 'name' => '対象商品', 'created_by_user_id' => $user->id]);
        Item::create(['group_id' => $group->id, 'category_id' => $category->id, 'name' => '保管済商品', 'created_by_user_id' => $user->id, 'archived_at' => now()]);
        Item::create(['group_id' => $group->id, 'name' => '未分類商品', 'created_by_user_id' => $user->id]);
        $this->get('/categories')->assertSee('2件の商品で使用中');
        $this->delete('/categories/' . $category->id)->assertSessionHasErrors('category');
        $this->assertDatabaseHas('categories', ['id' => $category->id]);
        $this->put('/categories/' . $category->id, ['name' => '食材', 'icon' => 'canned'])->assertRedirect('/categories');
        $this->get('/items?category=' . $category->id)->assertOk()->assertSee('対象商品')->assertViewHas('items', fn ($items) => $items->count() === 1 && $items->first()->name === '対象商品');
        $this->get('/items')->assertSee('すべて')->assertSee('未設定');
        $this->get('/')->assertSee('食材')->assertDontSee('食品</span>', false);
    }

    public function test_validation_and_other_families_are_enforced(): void
    {
        [$user, $group] = $this->family();
        $other = Group::create(['name' => '別家族']);
        $foreign = Category::create(['group_id' => $other->id, 'name' => '別カテゴリー', 'icon' => 'box']);
        $this->post('/categories', ['name' => '食品', 'icon' => 'box'])->assertSessionHasErrors('name');
        $this->post('/categories', ['name' => 'すべて', 'icon' => 'box'])->assertSessionHasErrors('name');
        $this->post('/categories', ['name' => '新しい', 'icon' => '<script>'])->assertSessionHasErrors('icon');
        $this->put('/categories/' . $foreign->id, ['name' => '変更', 'icon' => 'box'])->assertNotFound();
        $this->delete('/categories/' . $foreign->id)->assertNotFound();
        $this->post('/categories/' . $foreign->id . '/move', ['direction' => 'up'])->assertNotFound();
        $this->get('/items?category=' . $foreign->id)->assertNotFound();
        $this->get('/items?category[]=1')->assertNotFound();
        $this->assertSame('別カテゴリー', $foreign->fresh()->name);
    }
}
