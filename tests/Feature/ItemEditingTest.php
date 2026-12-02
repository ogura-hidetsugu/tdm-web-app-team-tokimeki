<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Group;
use App\Models\Item;
use App\Models\Membership;
use App\Models\ShoppingEntry;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ItemEditingTest extends TestCase
{
    use RefreshDatabase;

    private function family(): array
    {
        $user = User::factory()->create();
        $group = Group::create(['name' => 'テスト家族']);
        Membership::create(['group_id' => $group->id, 'user_id' => $user->id, 'role' => 'admin', 'is_active' => true]);
        $this->actingAs($user);
        $item = Item::create(['group_id' => $group->id, 'name' => '変更前', 'stock_quantity' => 2, 'reorder_level' => 1, 'created_by_user_id' => $user->id]);

        return [$user, $group, $item->fresh()];
    }

    private function payload(Item $item): array
    {
        return ['name' => '変更後', 'category_id' => null, 'default_store_id' => null, 'memo' => 'メモ', 'product_url' => 'https://example.com/product', 'photo_action' => 'keep', 'photo_display' => 'original', 'is_recurring' => '0', 'purchase_cycle_days' => null, 'stock_quantity' => 4, 'reorder_level' => 2, 'version' => $item->version];
    }

    public function test_edit_records_stock_difference_and_keeps_shopping_name_and_link(): void
    {
        [$user, $group, $item] = $this->family();
        $entry = ShoppingEntry::create(['group_id' => $group->id, 'item_id' => $item->id, 'name' => '変更前', 'status' => '未購入', 'added_by_user_id' => $user->id]);
        $this->get('/items')->assertSee('編集')->assertSee('/items/' . $item->id . '/edit');
        $this->get('/items/' . $item->id . '/edit')->assertOk()->assertSee('変更前');
        $this->put('/items/' . $item->id, $this->payload($item))->assertRedirect('/items');
        $this->assertSame('変更後', $item->fresh()->name);
        $this->assertSame(4, $item->fresh()->stock_quantity);
        $this->assertSame(2, $item->fresh()->version);
        $this->assertSame('変更前', $entry->fresh()->name);
        $this->assertSame($item->id, $entry->fresh()->item_id);
        $this->assertDatabaseHas('stock_movements', ['item_id' => $item->id, 'operation' => 'manual', 'quantity_change' => 2]);
        $payload = $this->payload($item->fresh());
        $this->put('/items/' . $item->id, $payload)->assertRedirect('/items');
        $this->assertSame(1, StockMovement::count());
    }

    public function test_stale_edits_after_manual_change_and_purchase_are_rejected(): void
    {
        [$user, $group, $item] = $this->family();
        $payload = $this->payload($item);
        $this->post('/items/' . $item->id . '/stock', ['change' => 1])->assertRedirect();
        $this->from('/items/' . $item->id . '/edit')->put('/items/' . $item->id, $payload)->assertSessionHasErrors('version');
        $this->assertSame(3, $item->fresh()->stock_quantity);
        $payload = $this->payload($item->fresh());
        $entry = ShoppingEntry::create(['group_id' => $group->id, 'item_id' => $item->id, 'name' => '変更前', 'status' => '未購入', 'added_by_user_id' => $user->id]);
        $this->post('/shopping/' . $entry->id . '/toggle', ['status' => '購入済'])->assertRedirect();
        $this->put('/items/' . $item->id, $payload)->assertSessionHasErrors('version');
        $this->assertSame(4, $item->fresh()->stock_quantity);
        $this->assertSame('変更前', $item->fresh()->name);
    }

    public function test_foreign_item_category_and_store_are_rejected(): void
    {
        [$user, $group, $item] = $this->family();
        $other = Group::create(['name' => '別家族']);
        $foreign = Item::create(['group_id' => $other->id, 'name' => '別商品', 'created_by_user_id' => $user->id]);
        $category = Category::create(['group_id' => $other->id, 'name' => '別カテゴリー']);
        $store = Store::create(['group_id' => $other->id, 'name' => '別店舗']);
        $this->get('/items/' . $foreign->id . '/edit')->assertNotFound();
        $this->put('/items/' . $foreign->id, $this->payload($foreign->fresh()))->assertNotFound();
        $payload = array_merge($this->payload($item), ['category_id' => $category->id, 'default_store_id' => $store->id]);
        $this->put('/items/' . $item->id, $payload)->assertSessionHasErrors(['category_id', 'default_store_id']);
    }

    public function test_photo_keep_replace_and_remove(): void
    {
        [$user, $group, $item] = $this->family();
        $item->update(['photo_original_ref' => 'old.png', 'photo_cutout_ref' => 'old-cutout.png']);
        $this->put('/items/' . $item->id, $this->payload($item->fresh()))->assertRedirect('/items');
        $this->assertSame('old.png', $item->fresh()->photo_original_ref);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $payload = array_merge($this->payload($item->fresh()), ['photo_action' => 'replace', 'photo' => UploadedFile::fake()->createWithContent('test.png', $png)]);
        $this->put('/items/' . $item->id, $payload)->assertRedirect('/items');
        $path = $item->fresh()->photo_original_ref;
        $this->assertFileExists(public_path($path));
        $this->put('/items/' . $item->id, array_merge($this->payload($item->fresh()), ['photo_action' => 'remove']))->assertRedirect('/items');
        $this->assertNull($item->fresh()->photo_original_ref);
        $this->assertFileExists(public_path($path));
    }

    public function test_edit_form_shows_accessible_controls_and_conflict_reload_only_when_needed(): void
    {
        [$user, $group, $item] = $this->family();
        $category = Category::create(['group_id' => $group->id, 'name' => '食品']);
        $store = Store::create(['group_id' => $group->id, 'name' => 'スーパー']);
        $item->update(['category_id' => $category->id, 'default_store_id' => $store->id]);
        $url = '/items/' . $item->id . '/edit';
        $this->get($url)->assertOk()->assertSee('基本情報')->assertSee('在庫数を1個増やす')
            ->assertSee('name="category_id" value="' . $category->id . '" checked', false)
            ->assertSee('name="default_store_id" value="' . $store->id . '" checked', false)
            ->assertSee('name="photo_action" value="keep" checked', false)
            ->assertDontSee('最新の情報を読み込む');
        $payload = $this->payload($item->fresh());
        $this->post('/items/' . $item->id . '/stock', ['change' => 1])->assertRedirect();
        $this->from($url)->put('/items/' . $item->id, $payload)->assertSessionHasErrors('version');
        $this->get($url)->assertOk()->assertSee('最新の情報を読み込む')->assertSee('value="変更後"', false);
    }

    public function test_home_renders_both_targets_and_requests_are_idempotent(): void
    {
        [$user, $group, $item] = $this->family();
        $entry = ShoppingEntry::create(['group_id' => $group->id, 'item_id' => $item->id, 'name' => '変更前', 'status' => '未購入', 'added_by_user_id' => $user->id]);
        $this->get('/')->assertOk()->assertSee('name="status" value="購入済"', false)->assertSee('disabled = true');
        $this->from('/')->post('/shopping/' . $entry->id . '/toggle', ['status' => '購入済'])->assertRedirect('/');
        $this->get('/')->assertSee('name="status" value="未購入"', false);
        $this->post('/shopping/' . $entry->id . '/toggle', ['status' => '購入済'])->assertRedirect();
        $this->assertSame(3, $item->fresh()->stock_quantity);
        $this->post('/shopping/' . $entry->id . '/toggle', ['status' => '未購入'])->assertRedirect();
        $this->assertSame(2, $item->fresh()->stock_quantity);
    }
}
