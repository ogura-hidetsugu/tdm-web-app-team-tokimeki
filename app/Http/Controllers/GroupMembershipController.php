<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\Membership;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GroupMembershipController extends Controller
{
    public function index(Request $request)
    {
        $groups = $request->user()->groups()->wherePivot('is_active', true)->orderBy('groups.name')->get();

        return view('groups.index', compact('groups'));
    }

    public function select(Request $request, $id)
    {
        $group = $request->user()->groups()->wherePivot('is_active', true)->where('groups.id', $id)->firstOrFail();
        $request->session()->put('current_group.' . $request->user()->id, $group->id);

        return redirect()->route('home');
    }

    public function join(Request $request)
    {
        $request->merge(['invite_code' => trim((string) $request->input('invite_code'))]);
        $validated = $request->validate(['invite_code' => ['required', 'string', 'max:32']], [
            'invite_code.required' => '招待コードを入力してください。',
        ]);

        $group = DB::transaction(function () use ($request, $validated) {
            $group = Group::where('invite_code', $validated['invite_code'])->lockForUpdate()->first();
            if (! $group) {
                throw ValidationException::withMessages(['invite_code' => '招待コードが正しくありません。家族に確認してください。']);
            }

            $memberships = Membership::where('group_id', $group->id)->where('user_id', $request->user()->id)->lockForUpdate()->get();
            if ($memberships->count() > 1) {
                throw ValidationException::withMessages(['invite_code' => '所属情報が重複しています。管理者に確認してください。']);
            }
            $membership = $memberships->first();
            if (! $membership) {
                Membership::create(['group_id' => $group->id, 'user_id' => $request->user()->id, 'role' => 'member', 'is_active' => true]);
            } elseif (! $membership->is_active) {
                $membership->update(['role' => 'member', 'is_active' => true]);
            }

            return $group;
        });

        $request->session()->put('current_group.' . $request->user()->id, $group->id);

        return redirect()->route('home')->with('success', '家族に参加しました。');
    }
}
