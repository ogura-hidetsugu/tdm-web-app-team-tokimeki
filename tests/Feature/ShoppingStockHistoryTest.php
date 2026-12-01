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

    public function test_unlinked_entries_only_change_status_and_require_explicit_target(): void
    {
        [$user, $group] = $this->setupFamily();
        $entry = ShoppingEntry::create(['group_id' => $group->id, 'name' => 'テスト未紐付', 'status' => '未購入', 'added_by_user_id' => $user->id]);
        $url = '/shopping/' . $entry->id . '/toggle';
        $this->from('/shopping')->post($url, [])->assertSessionHasErrors('status');
        $this->assertSame('未購入', $entry->fresh()->status);
        $this->post($url, ['status' => '購入済'])->assertSessionHas('success', fn ($message) => str_contains($message, '在庫は変更していません'));
        $this->assertSame('購入済', $entry->fresh()->status);
        $this->assertSame(0, StockMovement::count());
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

    public function test_initial_stock_is_recorded(): void
    {
        [$user, $group] = $this->setupFamily();
        $this->post('/items', ['name' => '初期商品', 'stock_quantity' => 3, 'is_recurring' => 0])->assertRedirect();
        $this->assertDatabaseHas('stock_movements', ['group_id' => $group->id, 'user_id' => $user->id, 'operation' => 'initial', 'quantity_change' => 3]);
    }
}
