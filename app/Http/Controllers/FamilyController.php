<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\Membership;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Models\ShoppingEntry;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class FamilyController extends Controller
{
    public function index()
    {
        $group = $this->ensureCurrentGroup();

        $members = Membership::where('group_id', $group->id)->where('is_active', true)->with('user')->get();
        $isAdmin = $members->contains(fn ($member) => $member->user_id === auth()->id() && $member->role === 'admin');

        // 共有買い物リスト（最新の動き）
        $entries = ShoppingEntry::where('group_id', $group->id)
            ->with(['store', 'addedBy', 'purchasedBy'])
            ->orderBy('updated_at', 'desc')
            ->take(8)
            ->get();

        // 共有アクティビティ履歴（タイムライン）
        $activities = [];
        foreach ($entries as $e) {
            if ($e->status === '購入済') {
                $activities[] = [
                    'user' => $e->purchasedBy ? $e->purchasedBy->display_name : '家族',
                    'action' => '購入しました',
                    'item' => $e->name,
                    'time' => $e->purchased_at ? $e->purchased_at->diffForHumans() : 'たった今',
                    'type' => 'purchased',
                ];
            } else {
                $activities[] = [
                    'user' => $e->addedBy ? $e->addedBy->display_name : '家族',
                    'action' => '買い物リストに追加しました',
                    'item' => $e->name,
                    'time' => $e->created_at ? $e->created_at->diffForHumans() : '最近',
                    'type' => 'added',
                ];
            }
        }

        $inviteCode = $group->invite_code;

        return view('family.index', compact('group', 'members', 'entries', 'activities', 'inviteCode', 'isAdmin'));
    }

    public function addMember(Request $request)
    {
        $request->merge(['display_name' => trim((string) $request->input('display_name'))]);
        $validated = $request->validate(['display_name' => ['required', 'string', 'max:50']]);
        $group = $this->ensureCurrentGroup();

        DB::transaction(function () use ($group, $validated) {
            Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            $this->requireAdmin($group->id);
            $user = User::create([
                'display_name' => $validated['display_name'],
                'email' => 'family_' . Str::lower(Str::random(10)) . '@tokimeki.local',
                'password' => Hash::make(Str::random(24)),
                'is_active' => false,
                'is_placeholder' => true,
            ]);
            Membership::create(['user_id' => $user->id, 'group_id' => $group->id, 'role' => 'member', 'is_active' => true]);
        });

        return back()->with('success', 'ログインしないメンバーを追加しました。');
    }

    private function requireAdmin(int $groupId): void
    {
        abort_unless(Membership::where('group_id', $groupId)->where('user_id', auth()->id())
            ->where('is_active', true)->where('role', 'admin')->exists(), 403);
    }

    public function updateName(Request $request, $id)
    {
        $request->merge(['display_name' => trim((string) $request->input('display_name'))]);
        $validated = $request->validate(['display_name' => ['required', 'string', 'max:50']]);
        $group = $this->ensureCurrentGroup();
        DB::transaction(function () use ($group, $id, $validated) {
            Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            $actor = Membership::where('group_id', $group->id)->where('user_id', auth()->id())->where('is_active', true)->firstOrFail();
            $target = Membership::where('group_id', $group->id)->where('is_active', true)->with('user')->findOrFail($id);
            abort_unless($target->user_id === auth()->id() || ($actor->role === 'admin' && $target->user && $target->user->is_placeholder), 403);
            $target->user->update(['display_name' => $validated['display_name']]);
        });

        return back()->with('success', '表示名を変更しました。過去の表示にも反映されます。');
    }

    public function promote($id)
    {
        $group = $this->ensureCurrentGroup();
        DB::transaction(function () use ($group, $id) {
            Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            $this->requireAdmin($group->id);
            $target = Membership::where('group_id', $group->id)->where('is_active', true)->with('user')->findOrFail($id);
            abort_if(! $target->user || $target->user->is_placeholder || ! $target->user->is_active, 403);
            $target->update(['role' => 'admin']);
        });

        return back()->with('success', '管理者を追加しました。');
    }

    public function removeMember($id)
    {
        $group = $this->ensureCurrentGroup();
        DB::transaction(function () use ($group, $id) {
            Group::whereKey($group->id)->lockForUpdate()->firstOrFail();
            $actor = Membership::where('group_id', $group->id)->where('user_id', auth()->id())->where('is_active', true)->firstOrFail();
            $target = Membership::where('group_id', $group->id)->where('is_active', true)->findOrFail($id);
            abort_unless($actor->role === 'admin' || $target->user_id === auth()->id(), 403);
            $active = Membership::where('group_id', $group->id)->where('is_active', true);
            if ((clone $active)->where('user_id', $target->user_id)->count() !== 1) {
                throw ValidationException::withMessages(['member' => '所属情報が重複しています。管理者に確認してください。']);
            }
            if ((clone $active)->count() <= 1 || ($target->role === 'admin' && (clone $active)->where('role', 'admin')->count() <= 1)) {
                throw ValidationException::withMessages(['member' => '最後のメンバーまたは最後の管理者は外せません。']);
            }
            $target->update(['is_active' => false]);
        });

        return redirect()->route('groups.index')->with('success', '家族の所属を解除しました。アカウントと履歴は残ります。');
    }

    public function postReaction(Request $request)
    {
        $reaction = $request->input('reaction', 'bought');
        $this->ensureCurrentGroup();

        $messages = [
            'bought' => '「買ったよ！」を選びました。',
            'used' => '「使ったよ！」を選びました。',
            'thanks' => '「ありがとう！」を選びました。',
        ];

        return back()->with('success', $messages[$reaction] ?? 'リアクションを選びました。');
    }
}
