@extends('layouts.app')

@section('title', '家族を選択・参加 - くらすと')

@section('content')
<div class="max-w-xl mx-auto bg-white rounded-[36px] p-6 sm:p-8 shadow-soft border border-blue-100 space-y-6">
    <h1 class="text-xl font-black text-brand-blue font-rounded">家族を選択・参加する</h1>
    <p class="text-sm text-slate-600">参加中の家族を選ぶか、招待コードを入力してください。外れた家族の情報は表示されません。</p>
    @if($groups->isNotEmpty())
        <div class="space-y-2">
            <h2 class="font-bold">参加中の家族</h2>
            @foreach($groups as $group)
                <form method="POST" action="{{ route('groups.select', $group->id) }}" class="flex items-center justify-between gap-3">
                    @csrf
                    <span>{{ $group->name }}</span>
                    <button class="px-4 py-2 rounded-xl bg-brand-blue text-white font-bold" type="submit">選択</button>
                </form>
            @endforeach
        </div>
    @else
        <p class="text-sm text-slate-500">現在参加中の家族はありません。</p>
    @endif
    <form method="POST" action="{{ route('groups.join') }}" class="space-y-3">
        @csrf
        <label for="invite_code" class="block font-bold">招待コードで参加・再参加</label>
        <input id="invite_code" name="invite_code" type="text" required maxlength="32" autocomplete="off" class="w-full px-4 py-3 rounded-xl border border-blue-200">
        <button class="px-4 py-2 rounded-xl bg-brand-blue text-white font-bold" type="submit">参加する</button>
    </form>
</div>
@endsection
