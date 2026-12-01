<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    /**
     * ログイン画面を表示する。
     */
    public function showLogin(): View
    {
        return view('login');
    }

    /**
     * ログイン処理を実行する。
     */
    public function login(Request $request): RedirectResponse
    {
        $request->merge([
            'email' => trim((string) $request->input('email')),
        ]);

        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'メールアドレスを入力してください。',
            'email.email' => '正しいメールアドレスの形式で入力してください。',
            'password.required' => 'パスワードを入力してください。',
        ]);

        $attempted = Auth::attempt([
            'email' => $credentials['email'],
            'password' => $credentials['password'],
            'is_active' => true,
        ], $request->boolean('remember'));

        if (! $attempted) {
            return back()
                ->withErrors(['email' => 'メールアドレスまたはパスワードが正しくありません。'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended(route('home'))->with('success', 'おかえりなさい！ログインしました。');
    }

    /**
     * アカウント登録画面を表示する。
     */
    public function showRegister(): View
    {
        return view('register');
    }

    /**
     * アカウント登録処理を実行する。
     */
    public function register(Request $request): RedirectResponse
    {
        $request->merge([
            'email' => trim((string) $request->input('email')),
            'display_name' => trim((string) $request->input('display_name')),
            'invite_code' => trim((string) $request->input('invite_code')),
        ]);

        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:50'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'family_choice' => ['required', 'in:create,join'],
            'invite_code' => ['nullable', 'string', 'max:32', 'required_if:family_choice,join', 'prohibited_if:family_choice,create'],
        ], [
            'display_name.required' => '表示名を入力してください。',
            'display_name.max' => '表示名は50文字以内で入力してください。',
            'email.required' => 'メールアドレスを入力してください。',
            'email.email' => '正しいメールアドレスの形式で入力してください。',
            'email.max' => 'メールアドレスは255文字以内で入力してください。',
            'email.unique' => 'このメールアドレスはすでに登録されています。',
            'password.required' => 'パスワードを入力してください。',
            'password.min' => 'パスワードは8文字以上で入力してください。',
            'password.confirmed' => 'パスワード（確認）と一致しません。',
            'family_choice.required' => '家族の作成または招待コードでの参加を選んでください。',
            'invite_code.required_if' => '招待コードを入力してください。',
            'invite_code.prohibited_if' => '新しい家族を作る場合は招待コードを空欄にしてください。',
        ]);

        $user = DB::transaction(function () use ($validated) {
            $group = null;
            if ($validated['family_choice'] === 'join') {
                $group = Group::where('invite_code', $validated['invite_code'])->lockForUpdate()->first();
                if (! $group) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'invite_code' => '招待コードが正しくありません。家族に確認してください。',
                    ]);
                }
            }

            $user = User::create([
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'display_name' => $validated['display_name'],
                'is_active' => true,
            ]);

            if (! $group) {
                $group = Group::create([
                    'name' => Str::limit($validated['display_name'] . 'のおうち', 50, ''),
                ]);
                $group->seedDefaults();
            }

            Membership::create([
                'user_id' => $user->id,
                'group_id' => $group->id,
                'role' => $validated['family_choice'] === 'join' ? 'member' : 'admin',
                'is_active' => true,
            ]);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('home')->with('success', 'アカウント登録が完了しました！ようこそ「くらすと」へ♪');
    }

    /**
     * ログアウト処理を実行する。
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'ログアウトしました。');
    }
}
