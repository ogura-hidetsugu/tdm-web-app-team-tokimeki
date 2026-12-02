<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Group;
use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    private const ICONS = ['canned', 'bottle', 'pump', 'tissue', 'cosme', 'pill', 'box'];

    public function index()
    {
        $group = $this->ensureCurrentGroup();
        $categories = Category::where('group_id', $group->id)->withCount('items')->orderBy('sort_order')->orderBy('id')->get();
        $icons = self::ICONS;

        return view('categories.index', compact('group', 'categories', 'icons'));
    }

    private function validateInput(Request $request): array
    {
        $request->merge(['name' => preg_replace('/^[\s　]+|[\s　]+$/u', '', (string) $request->input('name'))]);

        return $request->validate([
            'name' => ['required', 'string', 'max:30', Rule::notIn(['すべて'])],
            'icon' => ['required', Rule::in(self::ICONS)],
        ]);
    }

    private function checkDuplicate(int $groupId, string $name, ?int $except = null): void
    {
        $query = Category::where('group_id', $groupId)->where('name', $name);
        if ($except !== null) {
            $query->where('id', '!=', $except);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages(['name' => '同じ名前のカテゴリーがあります。']);
        }
    }

    public function store(Request $request)
    {
        $group = $this->ensureCurrentGroup();
        $validated = $this->validateInput($request);
        DB::transaction(function () use ($group, $validated) {
            Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            $this->checkDuplicate($group->id, $validated['name']);
            Category::create(['group_id' => $group->id, 'name' => $validated['name'], 'icon' => $validated['icon'], 'sort_order' => (Category::where('group_id', $group->id)->max('sort_order') ?? 0) + 1]);
        });

        return redirect()->route('categories.index')->with('success', 'カテゴリーを追加しました。');
    }

    public function update(Request $request, $id)
    {
        $group = $this->ensureCurrentGroup();
        $validated = $this->validateInput($request);
        DB::transaction(function () use ($group, $validated, $id) {
            Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            $category = Category::where('group_id', $group->id)->lockForUpdate()->findOrFail($id);
            $this->checkDuplicate($group->id, $validated['name'], $category->id);
            $category->update($validated);
        });

        return redirect()->route('categories.index')->with('success', 'カテゴリーを変更しました。');
    }

    public function destroy($id)
    {
        $group = $this->ensureCurrentGroup();
        $count = DB::transaction(function () use ($group, $id) {
            Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            $category = Category::where('group_id', $group->id)->lockForUpdate()->findOrFail($id);
            $count = Item::where('category_id', $category->id)->count();
            if ($count === 0) {
                $category->delete();
            }

            return $count;
        });
        if ($count > 0) {
            return back()->withErrors(['category' => 'このカテゴリーは' . $count . '件の商品で使用中です。先に商品を移動してください。']);
        }

        return redirect()->route('categories.index')->with('success', 'カテゴリーを削除しました。');
    }

    public function move(Request $request, $id)
    {
        $validated = $request->validate(['direction' => ['required', 'in:up,down']]);
        $group = $this->ensureCurrentGroup();
        DB::transaction(function () use ($group, $id, $validated) {
            Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            $categories = Category::where('group_id', $group->id)->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get();
            $position = $categories->search(fn ($category) => (string) $category->id === (string) $id);
            abort_if($position === false, 404);
            $other = $position + ($validated['direction'] === 'up' ? -1 : 1);
            if ($other < 0 || $other >= $categories->count()) {
                return;
            }
            $ordered = $categories->all();
            [$ordered[$position], $ordered[$other]] = [$ordered[$other], $ordered[$position]];
            foreach ($ordered as $index => $category) {
                $category->update(['sort_order' => $index + 1]);
            }
        });

        return redirect()->route('categories.index')->with('success', '並び順を変更しました。');
    }
}
