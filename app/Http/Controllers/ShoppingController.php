<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\Item;
use App\Models\ShoppingEntry;
use App\Models\StockMovement;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ShoppingController extends Controller
{
    public function index(Request $request)
    {
        $group = $this->ensureCurrentGroup();

        $selectedStore = $request->query('store', 'all');
        $sortByStore = $request->boolean('sort_by_store', false);

        $stores = Store::where('group_id', $group->id)->orderBy('sort_order')->get();

        $query = ShoppingEntry::where('shopping_entries.group_id', $group->id)
            ->where('shopping_entries.status', '未購入')
            ->with(['store', 'addedBy']);

        if ($selectedStore !== 'all') {
            $query->whereHas('store', function ($q) use ($selectedStore) {
                $q->where('name', $selectedStore);
            });
        }

        if ($sortByStore) {
            $query->leftJoin('stores', 'shopping_entries.store_id', '=', 'stores.id')
                  ->orderByRaw('COALESCE(stores.sort_order, 999999) asc')
                  ->orderBy('shopping_entries.id', 'desc')
                  ->select('shopping_entries.*');
        } else {
            $query->orderBy('shopping_entries.sort_order')->orderBy('shopping_entries.id', 'asc');
        }

        $items = $query->get();

        // 購入済みのアイテム
        $purchasedItems = ShoppingEntry::where('group_id', $group->id)
            ->where('status', '購入済')
            ->with(['store', 'purchasedBy'])
            ->orderBy('purchased_at', 'desc')
            ->take(10)
            ->get();

        // 店舗ごとの件数
        $counts = [
            'all' => ShoppingEntry::where('group_id', $group->id)->where('status', '未購入')->count(),
        ];
        foreach ($stores as $s) {
            $counts[$s->name] = ShoppingEntry::where('group_id', $group->id)
                ->where('status', '未購入')
                ->where('store_id', $s->id)
                ->count();
        }

        return view('shopping.index', compact('items', 'purchasedItems', 'stores', 'selectedStore', 'sortByStore', 'counts', 'group'));
    }

    public function create()
    {
        $group = $this->ensureCurrentGroup();

        $stores = Store::where('group_id', $group->id)->orderBy('sort_order')->get();

        $entries = ShoppingEntry::where('group_id', $group->id)
            ->where('status', '未購入')
            ->with('store')
            ->orderBy('id', 'desc')
            ->get();

        $addedCount = $entries->count();

        return view('shopping.create', compact('entries', 'stores', 'addedCount', 'group'));
    }

    public function store(Request $request)
    {
        Validator::make($request->all(), [
            'name' => 'required|string|max:100',
            'store_id' => 'nullable|exists:stores,id',
            'memo' => 'nullable|string|max:255',
        ], [
            'name.required' => '品名を入力してください。',
            'name.max' => '品名は100文字以内で入力してください。',
        ])->validate();

        $group = $this->ensureCurrentGroup();
        $user = $this->currentUser();

        // 自グループの店舗であることを保証（未指定・他グループなら「未設定」店舗）
        $storeId = $request->input('store_id');
        if ($storeId && ! Store::where('group_id', $group->id)->where('id', $storeId)->exists()) {
            $storeId = null;
        }
        if (!$storeId) {
            $defaultStore = Store::where('group_id', $group->id)->where('name', '未設定')->first();
            $storeId = $defaultStore ? $defaultStore->id : null;
        }

        ShoppingEntry::create([
            'group_id' => $group->id,
            'name' => $request->input('name'),
            'store_id' => $storeId,
            'memo' => $request->input('memo'),
            'status' => '未購入',
            'added_by_user_id' => $user->id,
        ]);

        $redirect = $request->input('redirect_to', 'create');
        if ($redirect === 'home') {
            return redirect()->route('home')->with('success', '買い物リストに「' . $request->input('name') . '」を追加しました！');
        }
        if ($redirect === 'index') {
            return redirect()->route('shopping.index')->with('success', '買い物リストに「' . $request->input('name') . '」を追加しました！');
        }

        return redirect()->route('shopping.create')->with('success', '「' . $request->input('name') . '」を追加しました！');
    }

    public function toggle(Request $request, $id)
    {
        $validated = $request->validate([
            'status' => ['required', 'in:購入済,未購入'],
            'stock_choice' => ['nullable', 'string', 'max:30'],
        ]);
        $group = $this->ensureCurrentGroup();
        $user = $this->currentUser();

        $result = DB::transaction(function () use ($id, $group, $user, $validated) {
            Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            $entry = ShoppingEntry::where('group_id', $group->id)->lockForUpdate()->findOrFail($id);
            $targetStatus = $validated['status'];
            if ($entry->status === $targetStatus) {
                return ['success', 'すでに指定の状態です。在庫は変更していません。'];
            }

            $item = null;
            $created = false;
            if ($entry->item_id !== null) {
                $item = Item::where('group_id', $group->id)->lockForUpdate()->findOrFail($entry->item_id);
                if ($item->archived_at !== null) {
                    return ['error', '紐付いた商品はアーカイブされています。在庫を確認してください。'];
                }
                if ($targetStatus === '未購入' && $item->stock_quantity < 1) {
                    return ['error', '在庫が0個のため未購入に戻せません。在庫を確認してください。'];
                }
            } elseif ($targetStatus === '購入済') {
                if (! class_exists(\Normalizer::class)) {
                    return ['error', '商品名を照合できません。管理者にPHPのintl拡張について相談してください。'];
                }
                $name = $this->normalizedItemName($entry->name);
                if ($name === '') {
                    return ['error', '商品名が空のため在庫に登録できません。買い物項目を確認してください。'];
                }
                $candidates = Item::where('group_id', $group->id)->whereNull('archived_at')
                    ->with(['category', 'defaultStore'])->orderBy('id')->get()
                    ->filter(fn ($candidate) => $this->normalizedItemName($candidate->name) === $name)->values();
                $choice = $validated['stock_choice'] ?? null;
                if ($candidates->count() > 1 && $choice === null) {
                    return ['choose', $entry, $candidates];
                }
                if ($choice !== null && $candidates->count() <= 1) {
                    return ['error', '候補が変更されました。もう一度購入操作を行ってください。'];
                }
                if ($choice !== null && $choice !== 'new') {
                    $item = $candidates->first(fn ($candidate) => (string) $candidate->id === $choice);
                    if (! $item) {
                        return ['error', '選択した商品は利用できません。もう一度購入操作を行ってください。'];
                    }
                } elseif ($choice === null && $candidates->count() === 1) {
                    $item = $candidates->first();
                }
                if ($item) {
                    $item = Item::where('group_id', $group->id)->whereNull('archived_at')->lockForUpdate()->findOrFail($item->id);
                } else {
                    $storeId = Store::where('group_id', $group->id)->whereKey($entry->store_id)->value('id');
                    $item = Item::create([
                        'group_id' => $group->id,
                        'name' => $name,
                        'default_store_id' => $storeId,
                        'stock_quantity' => 0,
                        'reorder_level' => 1,
                        'is_recurring' => false,
                        'created_by_user_id' => $user->id,
                    ]);
                    $created = true;
                }
                $entry->item_id = $item->id;
            }

            if ($item) {
                $change = $targetStatus === '購入済' ? 1 : -1;
                $item->stock_quantity += $change;
                $item->version++;
                $item->save();
                StockMovement::create([
                    'group_id' => $group->id,
                    'item_id' => $item->id,
                    'shopping_entry_id' => $entry->id,
                    'user_id' => $user->id,
                    'operation' => $change > 0 ? 'purchase' : 'cancel',
                    'quantity_change' => $change,
                    'note' => $item->name,
                    'operated_at' => now(),
                ]);
            }

            $entry->status = $targetStatus;
            $entry->purchased_by_user_id = $targetStatus === '購入済' ? $user->id : null;
            $entry->purchased_at = $targetStatus === '購入済' ? now() : null;
            $entry->save();

            if ($targetStatus === '購入済' && $created) {
                $message = '購入済みにし、おうちの在庫に「' . $item->name . '」を1個登録しました。';
            } elseif ($targetStatus === '購入済' && $item) {
                $message = '購入済みにし、「' . $item->name . '」の在庫を1個増やしました。';
            } elseif ($item) {
                $message = '「' . $entry->name . '」を未購入に戻し、在庫を1個減らしました。';
            } else {
                $message = '「' . $entry->name . '」を未購入に戻しました。在庫は変更していません。';
            }

            return ['success', $message];
        }, 3);

        if ($result[0] === 'choose') {
            return response()->view('shopping.choose-stock', ['entry' => $result[1], 'candidates' => $result[2]]);
        }

        $redirect = $request->filled('stock_choice') ? redirect()->route('shopping.index') : back();

        return $redirect->with($result[0], $result[1]);
    }

    private function normalizedItemName(string $name): string
    {
        $trimmed = preg_replace('/^[ \x{3000}]+|[ \x{3000}]+$/u', '', $name);

        return \Normalizer::normalize($trimmed, \Normalizer::FORM_C);
    }

    public function destroy($id)
    {
        $group = $this->ensureCurrentGroup();
        $name = DB::transaction(function () use ($id, $group) {
            $entry = ShoppingEntry::where('group_id', $group->id)->lockForUpdate()->findOrFail($id);
            StockMovement::where('shopping_entry_id', $entry->id)->update(['shopping_entry_id' => null]);
            $name = $entry->name;
            $entry->delete();

            return $name;
        }, 3);

        return back()->with('success', '「' . $name . '」を取り消しました。');
    }
}
