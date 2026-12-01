<?php

namespace App\Http\Controllers;

use App\Models\AppNotification;
use App\Models\Category;
use App\Models\Group;
use App\Models\Item;
use App\Models\ShoppingEntry;
use App\Models\StockMovement;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class ItemController extends Controller
{
    public function index(Request $request)
    {
        $group = $this->ensureCurrentGroup();
        $selectedCategory = $request->query('category', 'all');

        $categories = Category::where('group_id', $group->id)->orderBy('sort_order')->get();

        $query = Item::where('group_id', $group->id)
            ->whereNull('archived_at')
            ->with(['category', 'defaultStore']);

        if ($selectedCategory !== 'all') {
            abort_unless(is_string($selectedCategory) && ctype_digit($selectedCategory), 404);
            $category = Category::where('group_id', $group->id)->findOrFail($selectedCategory);
            $selectedCategory = (string) $category->id;
            $query->where('category_id', $category->id);
        }

        $items = $query->orderBy('id', 'desc')->get();

        return view('items.index', compact('items', 'categories', 'selectedCategory', 'group'));
    }

    public function create()
    {
        $group = $this->ensureCurrentGroup();

        $categories = Category::where('group_id', $group->id)->orderBy('sort_order')->get();
        $stores = Store::where('group_id', $group->id)->orderBy('sort_order')->get();

        return view('items.create', compact('categories', 'stores', 'group'));
    }

    public function store(Request $request)
    {
        Validator::make($request->all(), [
            'name' => 'required|string|max:100',
            'category_id' => 'nullable|exists:categories,id',
            'default_store_id' => 'nullable|exists:stores,id',
            'memo' => 'nullable|string|max:1000',
            'photo_display' => 'nullable|string|in:cutout,original',
            'photo_captured' => 'nullable|string',
            'product_url' => 'nullable|url|max:2048',
            'is_recurring' => 'nullable|boolean',
            'purchase_cycle_days' => 'nullable|integer|min:1|max:365',
            'stock_quantity' => 'nullable|integer|min:0|max:9999',
        ], [
            'name.required' => '商品名を入力してください。',
            'name.max' => '商品名は100文字以内で入力してください。',
            'product_url.url' => '商品リンクは有効なURL（https://...）で入力してください。',
            'purchase_cycle_days.min' => '購入周期は1日以上で入力してください。',
            'purchase_cycle_days.max' => '購入周期は365日以内で入力してください。',
        ])->validate();

        $group = $this->ensureCurrentGroup();
        $user = $this->currentUser();

        // グループ所有のカテゴリー・店舗であることを保証
        $categoryId = $request->input('category_id');
        if ($categoryId && ! Category::where('group_id', $group->id)->where('id', $categoryId)->exists()) {
            $categoryId = null;
        }

        $defaultStoreId = $request->input('default_store_id');
        if ($defaultStoreId && ! Store::where('group_id', $group->id)->where('id', $defaultStoreId)->exists()) {
            $defaultStoreId = null;
        }

        $isRecurring = $request->boolean('is_recurring', true);
        $cycleDays = $request->input('purchase_cycle_days', 30);
        $photoPath = $this->storeCapturedPhoto($request->input('photo_captured'));

        $item = DB::transaction(function () use ($group, $request, $categoryId, $defaultStoreId, $photoPath, $isRecurring, $cycleDays, $user) {
            Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            if ($categoryId && ! Category::where('group_id', $group->id)->whereKey($categoryId)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['category_id' => 'カテゴリーが変更されました。再選択してください。']);
            }
            $item = Item::create([
                'group_id' => $group->id,
                'name' => $request->input('name'),
                'category_id' => $categoryId,
                'default_store_id' => $defaultStoreId,
                'memo' => $request->input('memo'),
                'photo_original_ref' => $photoPath,
                'photo_cutout_ref' => $photoPath,
                'photo_display' => $request->input('photo_display', 'cutout'),
                'product_url' => $request->input('product_url'),
                'is_recurring' => $isRecurring,
                'purchase_cycle_days' => $isRecurring ? $cycleDays : null,
                'stock_quantity' => $request->input('stock_quantity', 1),
                'reorder_level' => 1,
                'created_by_user_id' => $user->id,
            ]);

            if ($item->stock_quantity > 0) {
                StockMovement::create([
                    'group_id' => $group->id,
                    'item_id' => $item->id,
                    'user_id' => $user->id,
                    'operation' => 'initial',
                    'quantity_change' => $item->stock_quantity,
                    'note' => $item->name,
                    'operated_at' => now(),
                ]);
            }

            if ($request->boolean('add_to_shopping_list', false)) {
                ShoppingEntry::create([
                    'group_id' => $group->id,
                    'item_id' => $item->id,
                    'name' => $item->name,
                    'store_id' => $item->default_store_id,
                    'memo' => $item->memo,
                    'status' => '未購入',
                    'added_by_user_id' => $user->id,
                ]);
            }

            return $item;
        }, 3);

        return redirect()->route('items.index')->with('success', '「' . $item->name . '」をおうちの在庫に登録しました！');
    }

    public function edit($id)
    {
        $group = $this->ensureCurrentGroup();
        $item = Item::where('group_id', $group->id)->whereNull('archived_at')->findOrFail($id);
        $categories = Category::where('group_id', $group->id)->orderBy('sort_order')->get();
        $stores = Store::where('group_id', $group->id)->orderBy('sort_order')->get();

        return view('items.edit', compact('item', 'categories', 'stores', 'group'));
    }

    public function update(Request $request, $id)
    {
        $group = $this->ensureCurrentGroup();
        $user = $this->currentUser();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'category_id' => ['nullable', \Illuminate\Validation\Rule::exists('categories', 'id')->where('group_id', $group->id)],
            'default_store_id' => ['nullable', \Illuminate\Validation\Rule::exists('stores', 'id')->where('group_id', $group->id)],
            'memo' => ['nullable', 'string', 'max:1000'],
            'product_url' => ['nullable', 'url', 'max:2048'],
            'photo_action' => ['required', 'in:keep,replace,remove'],
            'photo' => ['required_if:photo_action,replace', 'nullable', 'image', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
            'photo_display' => ['required', 'in:cutout,original'],
            'is_recurring' => ['required', 'boolean'],
            'purchase_cycle_days' => ['nullable', 'integer', 'between:1,365', 'required_if:is_recurring,1'],
            'stock_quantity' => ['required', 'integer', 'between:0,9999'],
            'reorder_level' => ['required', 'integer', 'between:0,9999'],
            'version' => ['required', 'integer', 'min:1'],
        ]);
        $newPhoto = null;
        try {
            $saved = DB::transaction(function () use ($id, $group, $user, $validated, $request, &$newPhoto) {
                Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
                if (! empty($validated['category_id']) && ! Category::where('group_id', $group->id)->whereKey($validated['category_id'])->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['category_id' => 'カテゴリーが変更されました。再選択してください。']);
                }
                $item = Item::where('group_id', $group->id)->whereNull('archived_at')->lockForUpdate()->findOrFail($id);
                if ((int) $item->version !== (int) $validated['version']) {
                    return false;
                }
                $change = (int) $validated['stock_quantity'] - $item->stock_quantity;
                $item->fill([
                    'name' => $validated['name'],
                    'category_id' => $validated['category_id'] ?? null,
                    'default_store_id' => $validated['default_store_id'] ?? null,
                    'memo' => $validated['memo'] ?? null,
                    'product_url' => $validated['product_url'] ?? null,
                    'photo_display' => $validated['photo_display'],
                    'is_recurring' => (bool) $validated['is_recurring'],
                    'purchase_cycle_days' => $validated['is_recurring'] ? $validated['purchase_cycle_days'] : null,
                    'stock_quantity' => $validated['stock_quantity'],
                    'reorder_level' => $validated['reorder_level'],
                ]);
                if ($validated['photo_action'] === 'remove') {
                    $item->photo_original_ref = null;
                    $item->photo_cutout_ref = null;
                } elseif ($validated['photo_action'] === 'replace') {
                    $directory = public_path('uploads/items');
                    File::ensureDirectoryExists($directory);
                    $filename = Str::uuid()->toString() . '.' . $request->file('photo')->extension();
                    $request->file('photo')->move($directory, $filename);
                    $newPhoto = 'uploads/items/' . $filename;
                    $item->photo_original_ref = $newPhoto;
                    $item->photo_cutout_ref = $newPhoto;
                }
                $item->version++;
                $item->save();
                if ($change !== 0) {
                    StockMovement::create([
                        'group_id' => $group->id,
                        'item_id' => $item->id,
                        'user_id' => $user->id,
                        'operation' => 'manual',
                        'quantity_change' => $change,
                        'note' => $item->name,
                        'operated_at' => now(),
                    ]);
                }

                return true;
            });
        } catch (\Throwable $exception) {
            if ($newPhoto) {
                File::delete(public_path($newPhoto));
            }
            throw $exception;
        }
        if (! $saved) {
            return back()->withInput()->withErrors(['version' => '別の操作で商品が更新されました。再読み込みして内容を確認してください。']);
        }

        return redirect()->route('items.index')->with('success', '商品を更新しました。');
    }

    public function updateStock(Request $request, $id)
    {
        $validated = $request->validate(['change' => ['required', 'integer', 'between:-9999,9999']]);
        $group = $this->ensureCurrentGroup();
        $user = $this->currentUser();
        [$name, $newStock] = DB::transaction(function () use ($id, $group, $user, $validated) {
            $item = Item::where('group_id', $group->id)->lockForUpdate()->findOrFail($id);
            $newStock = max(0, $item->stock_quantity + (int) $validated['change']);
            $actualChange = $newStock - $item->stock_quantity;
            if ($actualChange !== 0) {
                $item->stock_quantity = $newStock;
                $item->version++;
                $item->save();
                StockMovement::create([
                    'group_id' => $group->id,
                    'item_id' => $item->id,
                    'user_id' => $user->id,
                    'operation' => 'manual',
                    'quantity_change' => $actualChange,
                    'note' => $item->name,
                    'operated_at' => now(),
                ]);
            }

            return [$item->name, $newStock];
        }, 3);

        return back()->with('success', "「{$name}」の在庫を {$newStock} 個に更新しました。");
    }

    public function history()
    {
        $group = $this->ensureCurrentGroup();
        $movements = StockMovement::where('group_id', $group->id)
            ->with(['item', 'user'])
            ->orderByDesc('operated_at')
            ->orderByDesc('id')
            ->paginate(30);

        return view('items.history', compact('group', 'movements'));
    }

    public function destroy($id)
    {
        $group = $this->ensureCurrentGroup();
        $item = Item::where('group_id', $group->id)->findOrFail($id);
        $name = $item->name;
        $photoRef = $item->photo_original_ref;

        DB::transaction(function () use ($item, $group) {
            Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            ShoppingEntry::where('item_id', $item->id)->update(['item_id' => null]);
            AppNotification::where('item_id', $item->id)->delete();
            DB::table('stock_movements')->where('item_id', $item->id)->update(['item_id' => null]);
            $item->delete();
        });

        if ($photoRef && Str::startsWith($photoRef, 'uploads/items/')) {
            $fullPath = public_path($photoRef);
            if (File::exists($fullPath)) {
                File::delete($fullPath);
            }
        }

        return back()->with('success', "「{$name}」を削除しました。");
    }

    /**
     * Base64 DataURL で送信された画像を public/uploads/items 配下へ保存し、DB格納用の相対パスを返す。
     */
    private function storeCapturedPhoto(?string $photoInput): ?string
    {
        if (! $photoInput) {
            return null;
        }

        if (preg_match('/^data:image\/(png|jpe?g|webp|gif);base64,(.+)$/i', $photoInput, $matches)) {
            $ext = strtolower($matches[1]) === 'jpeg' ? 'jpg' : strtolower($matches[1]);
            $binary = base64_decode($matches[2], true);

            if ($binary === false || strlen($binary) > 5 * 1024 * 1024) {
                return null;
            }

            $relativeDir = 'uploads/items';
            $targetDir = public_path($relativeDir);
            File::ensureDirectoryExists($targetDir);

            $filename = Str::uuid()->toString() . '.' . $ext;
            File::put($targetDir . DIRECTORY_SEPARATOR . $filename, $binary);

            return $relativeDir . '/' . $filename;
        }

        return Str::limit($photoInput, 255, '');
    }
}
