<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Item;
use App\Models\Membership;
use App\Models\ShoppingEntry;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShoppingStockHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function setupFamily(): array
    {
        $user = User::factory()->create();
        $group = Group::create(['name' => 'テスト家族']);
        Membership::create(['group_id' => $group->id, 'user_id' => $user->id, 'role' => 'admin', 'is_active' => true]);
        $this->actingAs($user);
        return [$user, $group];
    }

    private function itemAndEntry(User $user, Group $group, int $quantity = 2): array
    {
        $item = Item::create(['group_id' => $group->id, 'name' => 'テスト商品', 'stock_quantity' => $quantity, 'created_by_user_id' => $user->id]);
        $entry = ShoppingEntry::create(['group_id' => $group->id, 'item_id' => $item->id, 'name' => $item->name, 'status' => '未購入', 'added_by_user_id' => $user->id]);
        return [$item, $entry];
    }

    public function test_purchase_and_cancel_are_idempotent_and_record_history(): void
    {
        [$user, $group] = $this->setupFamily();
        [$item, $entry] = $this->itemAndEntry($user, $group);
        $url = '/shopping/' . $entry->id . '/toggle';
        $this->post($url, ['status' => '購入済'])->assertRedirect();
        $this->post($url, ['status' => '購入済'])->assertRedirect();
        $this->assertSame(3, $item->fresh()->stock_quantity);
        $this->assertSame('購入済', $entry->fresh()->status);
        $this->assertDatabaseHas('stock_movements', ['shopping_entry_id' => $entry->id, 'quantity_change' => 1, 'operation' => 'purchase']);
        $this->assertSame(1, StockMovement::count());

        $this->post($url, ['status' => '未購入'])->assertRedirect();
        $this->post($url, ['status' => '未購入'])->assertRedirect();
        $this->assertSame(2, $item->fresh()->stock_quantity);
        $this->assertSame('未購入', $entry->fresh()->status);
        $this->assertDatabaseHas('stock_movements', ['shopping_entry_id' => $entry->id, 'quantity_change' => -1, 'operation' => 'cancel']);
        $this->assertSame(2, StockMovement::count());
        $this->get('/items/history')->assertOk()->assertSee('テスト商品')->assertSee('購入の取消');
        $this->delete('/shopping/' . $entry->id)->assertRedirect();
        $this->assertDatabaseHas('stock_movements', ['shopping_entry_id' => null, 'operation' => 'purchase']);
    }

    public function test_cancellation_at_zero_is_refused_without_mutation(): void
    {
        [$user, $group] = $this->setupFamily();
        [$item, $entry] = $this->itemAndEntry($user, $group, 0);
        $entry->update(['status' => '購入済']);
        $this->post('/shopping/' . $entry->id . '/toggle', ['status' => '未購入'])
            ->assertSessionHas('error');
        $this->assertSame(0, $item->fresh()->stock_quantity);
        $this->assertSame('購入済', $entry->fresh()->status);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_unlinked_purchase_creates_stock_and_requires_explicit_target(): void
    {
        [$user, $group] = $this->setupFamily();
        $entry = ShoppingEntry::create(['group_id' => $group->id, 'name' => 'テスト未紐付', 'status' => '未購入', 'added_by_user_id' => $user->id]);
        $url = '/shopping/' . $entry->id . '/toggle';
        $this->from('/shopping')->post($url, [])->assertSessionHasErrors('status');
        $this->assertSame('未購入', $entry->fresh()->status);
        $this->post($url, ['status' => '購入済'])->assertSessionHas('success', fn ($message) => str_contains($message, '1個登録しました'));
        $entry->refresh();
        $this->assertSame('購入済', $entry->status);
        $this->assertNotNull($entry->item_id);
        $this->assertDatabaseHas('items', ['id' => $entry->item_id, 'group_id' => $group->id, 'stock_quantity' => 1, 'category_id' => null, 'reorder_level' => 1, 'is_recurring' => false, 'memo' => null]);
        $this->assertDatabaseHas('stock_movements', ['item_id' => $entry->item_id, 'shopping_entry_id' => $entry->id, 'operation' => 'purchase', 'quantity_change' => 1]);
        $this->assertSame(1, StockMovement::count());
    }

    public function test_other_family_item_is_never_changed_and_history_is_scoped(): void
    {
        [$user, $group] = $this->setupFamily();
        $other = Group::create(['name' => '別家族']);
        [$otherItem, $otherEntry] = $this->itemAndEntry($user, $other);
        StockMovement::create(['group_id' => $other->id, 'item_id' => $otherItem->id, 'user_id' => $user->id, 'operation' => 'manual', 'quantity_change' => 1, 'note' => '秘密の別家族商品', 'operated_at' => now()]);
        $badEntry = ShoppingEntry::create(['group_id' => $group->id, 'item_id' => $otherItem->id, 'name' => '不正な紐付け', 'status' => '未購入', 'added_by_user_id' => $user->id]);
        $this->post('/shopping/' . $otherEntry->id . '/toggle', ['status' => '購入済'])->assertNotFound();
        $this->post('/shopping/' . $badEntry->id . '/toggle', ['status' => '購入済'])->assertNotFound();
        $this->assertSame(2, $otherItem->fresh()->stock_quantity);
        $this->assertSame('未購入', $badEntry->fresh()->status);
        $this->get('/items/history')->assertOk()->assertDontSee('秘密の別家族商品');
    }

    public function test_manual_adjustments_record_actual_change_and_survive_item_deletion(): void
    {
        [$user, $group] = $this->setupFamily();
        [$item] = $this->itemAndEntry($user, $group);
        $this->post('/items/' . $item->id . '/stock', ['change' => -5])->assertRedirect();
        $this->assertSame(0, $item->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_movements', ['item_id' => $item->id, 'quantity_change' => -2, 'operation' => 'manual']);
        $this->post('/items/' . $item->id . '/stock', ['change' => -1])->assertRedirect();
        $this->assertSame(1, StockMovement::count());
        $this->delete('/items/' . $item->id)->assertRedirect();
        $this->assertDatabaseHas('stock_movements', ['item_id' => null, 'quantity_change' => -2]);
        $this->get('/items/history')->assertSee('テスト商品');
    }

    public function test_normalized_single_match_is_reused_but_width_and_other_names_are_distinct(): void
    {
        [$user, $group] = $this->setupFamily();
        $item = Item::create(['group_id' => $group->id, 'name' => 'ガム', 'stock_quantity' => 2, 'created_by_user_id' => $user->id]);
        $different = Item::create(['group_id' => $group->id, 'name' => 'ｶﾞﾑ', 'stock_quantity' => 4, 'created_by_user_id' => $user->id]);
        $entry = ShoppingEntry::create(['group_id' => $group->id, 'name' => '　 ガム　', 'status' => '未購入', 'added_by_user_id' => $user->id]);
        $this->post('/shopping/' . $entry->id . '/toggle', ['status' => '購入済'])->assertSessionHas('success');
        $this->assertSame($item->id, $entry->fresh()->item_id);
        $this->assertSame(3, $item->fresh()->stock_quantity);
        $this->assertSame(4, $different->fresh()->stock_quantity);
        $this->assertSame(2, Item::count());
    }

    public function test_multiple_candidates_require_selection_and_allow_existing_or_new(): void
    {
        [$user, $group] = $this->setupFamily();
        $first = Item::create(['group_id' => $group->id, 'name' => '牛乳', 'stock_quantity' => 2, 'created_by_user_id' => $user->id]);
        $second = Item::create(['group_id' => $group->id, 'name' => ' 牛乳 ', 'stock_quantity' => 4, 'created_by_user_id' => $user->id]);
        $entry = ShoppingEntry::create(['group_id' => $group->id, 'name' => '牛乳', 'status' => '未購入', 'added_by_user_id' => $user->id]);
        $url = '/shopping/' . $entry->id . '/toggle';
        $this->post($url, ['status' => '購入済'])->assertOk()->assertSee('在庫の追加先を選んでください')->assertSee('新しい商品として在庫に登録する');
        $this->assertSame('未購入', $entry->fresh()->status);
        $this->assertSame(0, StockMovement::count());
        $this->post($url, ['status' => '購入済', 'stock_choice' => (string) $second->id])->assertRedirect('/shopping')->assertSessionHas('success');
        $this->assertSame($second->id, $entry->fresh()->item_id);
        $this->assertSame(2, $first->fresh()->stock_quantity);
        $this->assertSame(5, $second->fresh()->stock_quantity);
        $another = ShoppingEntry::create(['group_id' => $group->id, 'name' => '牛乳', 'status' => '未購入', 'added_by_user_id' => $user->id]);
        $this->post('/shopping/' . $another->id . '/toggle', ['status' => '購入済', 'stock_choice' => 'new'])->assertSessionHas('success');
        $this->assertSame(3, Item::count());
        $this->assertNotEquals($first->id, $another->fresh()->item_id);
        $this->assertNotEquals($second->id, $another->fresh()->item_id);
        $this->assertSame(1, Item::findOrFail($another->fresh()->item_id)->stock_quantity);
    }

    public function test_foreign_invalid_and_stale_choices_are_rejected(): void
    {
        [$user, $group] = $this->setupFamily();
        $other = Group::create(['name' => '別家族']);
        $foreign = Item::create(['group_id' => $other->id, 'name' => '水', 'stock_quantity' => 7, 'created_by_user_id' => $user->id]);
        $first = Item::create(['group_id' => $group->id, 'name' => '水', 'stock_quantity' => 1, 'created_by_user_id' => $user->id]);
        $second = Item::create(['group_id' => $group->id, 'name' => '水', 'stock_quantity' => 3, 'created_by_user_id' => $user->id]);
        $entry = ShoppingEntry::create(['group_id' => $group->id, 'name' => '水', 'status' => '未購入', 'added_by_user_id' => $user->id]);
        $url = '/shopping/' . $entry->id . '/toggle';
        $this->post($url, ['status' => '購入済', 'stock_choice' => (string) $foreign->id])->assertSessionHas('error');
        $this->post($url, ['status' => '購入済', 'stock_choice' => '999999'])->assertSessionHas('error');
        $second->update(['archived_at' => now()]);
        $this->post($url, ['status' => '購入済', 'stock_choice' => (string) $first->id])->assertSessionHas('error');
        $this->assertSame('未購入', $entry->fresh()->status);
        $this->assertSame(7, $foreign->fresh()->stock_quantity);
        $this->assertSame(1, $first->fresh()->stock_quantity);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_archived_and_other_family_matches_are_excluded_and_store_is_scoped(): void
    {
        [$user, $group] = $this->setupFamily();
        $other = Group::create(['name' => '別家族']);
        $foreign = Item::create(['group_id' => $other->id, 'name' => '茶', 'stock_quantity' => 9, 'created_by_user_id' => $user->id]);
        $archived = Item::create(['group_id' => $group->id, 'name' => '茶', 'stock_quantity' => 5, 'archived_at' => now(), 'created_by_user_id' => $user->id]);
        $foreignStore = \App\Models\Store::create(['group_id' => $other->id, 'name' => '他家族店舗']);
        $entry = ShoppingEntry::create(['group_id' => $group->id, 'name' => '茶', 'store_id' => $foreignStore->id, 'memo' => '転載しない', 'status' => '未購入', 'added_by_user_id' => $user->id]);
        $this->post('/shopping/' . $entry->id . '/toggle', ['status' => '購入済'])->assertSessionHas('success');
        $created = Item::findOrFail($entry->fresh()->item_id);
        $this->assertSame($group->id, $created->group_id);
        $this->assertNull($created->default_store_id);
        $this->assertNull($created->memo);
        $this->assertSame(5, $archived->fresh()->stock_quantity);
        $this->assertSame(9, $foreign->fresh()->stock_quantity);
        $ownStore = \App\Models\Store::create(['group_id' => $group->id, 'name' => '自家族店舗']);
        $another = ShoppingEntry::create(['group_id' => $group->id, 'name' => '別の品', 'store_id' => $ownStore->id, 'status' => '未購入', 'added_by_user_id' => $user->id]);
        $this->post('/shopping/' . $another->id . '/toggle', ['status' => '購入済'])->assertSessionHas('success');
        $this->assertSame($ownStore->id, Item::findOrFail($another->fresh()->item_id)->default_store_id);
    }

    public function test_new_stock_purchase_cancel_repurchase_and_duplicate_requests(): void
    {
        [$user, $group] = $this->setupFamily();
        $entry = ShoppingEntry::create(['group_id' => $group->id, 'name' => '米', 'status' => '未購入', 'added_by_user_id' => $user->id]);
        $url = '/shopping/' . $entry->id . '/toggle';
        $this->post($url, ['status' => '購入済'])->assertSessionHas('success');
        $itemId = $entry->fresh()->item_id;
        $this->post($url, ['status' => '購入済'])->assertSessionHas('success');
        $this->assertSame(1, Item::findOrFail($itemId)->stock_quantity);
        $this->post($url, ['status' => '未購入'])->assertSessionHas('success');
        $this->post($url, ['status' => '未購入'])->assertSessionHas('success');
        $this->assertSame(0, Item::findOrFail($itemId)->stock_quantity);
        $this->post($url, ['status' => '購入済'])->assertSessionHas('success');
        $this->assertSame($itemId, $entry->fresh()->item_id);
        $this->assertSame(1, Item::count());
        $this->assertSame(1, Item::findOrFail($itemId)->stock_quantity);
        $this->assertSame(2, StockMovement::where('operation', 'purchase')->count());
        $this->assertSame(1, StockMovement::where('operation', 'cancel')->count());
        $this->post('/items/' . $itemId . '/stock', ['change' => -1])->assertRedirect();
        $this->post($url, ['status' => '未購入'])->assertSessionHas('error');
        $this->assertSame('購入済', $entry->fresh()->status);
    }

    public function test_legacy_purchased_entry_is_not_backfilled_and_deleted_item_can_be_recreated(): void
    {
        [$user, $group] = $this->setupFamily();
        $entry = ShoppingEntry::create(['group_id' => $group->id, 'name' => '古い購入', 'status' => '購入済', 'added_by_user_id' => $user->id]);
        $url = '/shopping/' . $entry->id . '/toggle';
        $this->post($url, ['status' => '購入済'])->assertSessionHas('success');
        $this->assertNull($entry->fresh()->item_id);
        $this->assertSame(0, Item::count());
        $this->post($url, ['status' => '未購入'])->assertSessionHas('success');
        $this->assertSame(0, StockMovement::count());
        $this->post($url, ['status' => '購入済'])->assertSessionHas('success');
        $oldItem = $entry->fresh()->item_id;
        $this->delete('/items/' . $oldItem)->assertRedirect();
        $this->assertNull($entry->fresh()->item_id);
        $this->post($url, ['status' => '未購入'])->assertSessionHas('success');
        $this->post($url, ['status' => '購入済'])->assertSessionHas('success');
        $this->assertNotEquals($oldItem, $entry->fresh()->item_id);
        $this->assertSame(1, Item::count());
    }

    public function test_archived_linked_item_is_not_changed(): void
    {
        [$user, $group] = $this->setupFamily();
        [$item, $entry] = $this->itemAndEntry($user, $group);
        $item->update(['archived_at' => now()]);
        $this->post('/shopping/' . $entry->id . '/toggle', ['status' => '購入済'])->assertSessionHas('error');
        $this->assertSame('未購入', $entry->fresh()->status);
        $this->assertSame(2, $item->fresh()->stock_quantity);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_initial_stock_is_recorded(): void
    {
        [$user, $group] = $this->setupFamily();
        $this->post('/items', ['name' => '初期商品', 'stock_quantity' => 3, 'is_recurring' => 0])->assertRedirect();
        $this->assertDatabaseHas('stock_movements', ['group_id' => $group->id, 'user_id' => $user->id, 'operation' => 'initial', 'quantity_change' => 3]);
    }
}
