@extends('layouts.app')

@section('title', 'カテゴリー管理 - くらすと')

@section('content')
@php($iconNames = ['canned' => '食品', 'bottle' => '飲み物', 'pump' => '日用品', 'tissue' => '消耗品', 'cosme' => 'コスメ', 'pill' => '薬・サプリ', 'box' => 'その他'])
<div class="max-w-4xl mx-auto space-y-6">
    <div><h1 class="text-2xl font-black text-brand-blue font-rounded">カテゴリー管理</h1><p class="text-sm text-slate-600">「すべて」は固定です。使用中のカテゴリーは、先に商品を移動してください。</p></div>
    <form action="{{ route('categories.store') }}" method="POST" class="bg-white rounded-3xl p-5 border border-blue-100 flex flex-wrap gap-3 items-end">
        @csrf
        <label class="font-bold">名前 <input name="name" maxlength="30" required value="{{ old('name') }}" class="block rounded-xl border-blue-200"></label>
        <label class="font-bold">アイコン <select name="icon" class="block rounded-xl border-blue-200">@foreach($icons as $icon)<option value="{{ $icon }}" @selected(old('icon', 'box') === $icon)>{{ $iconNames[$icon] }}</option>@endforeach</select></label>
        <button class="pressable rounded-xl bg-brand-blue text-white font-bold px-5 py-2">追加</button>
    </form>
    <div class="space-y-3">
        @forelse($categories as $category)
            <div class="bg-white rounded-3xl p-5 border border-blue-100 space-y-3">
                <div class="flex items-center gap-3">@include('categories.icon', ['icon' => $category->icon])<span class="font-bold">{{ $category->items_count }}件の商品で使用中</span></div>
                <form action="{{ route('categories.update', $category->id) }}" method="POST" class="flex flex-wrap gap-3 items-end">
                    @csrf @method('PUT')
                    <label class="font-bold">名前 <input name="name" maxlength="30" required value="{{ $category->name }}" class="block rounded-xl border-blue-200"></label>
                    <label class="font-bold">アイコン <select name="icon" class="block rounded-xl border-blue-200">@foreach($icons as $icon)<option value="{{ $icon }}" @selected($category->icon === $icon)>{{ $iconNames[$icon] }}</option>@endforeach</select></label>
                    <button class="rounded-xl bg-brand-blue text-white font-bold px-4 py-2">変更</button>
                </form>
                <div class="flex flex-wrap gap-3">
                    <form action="{{ route('categories.move', $category->id) }}" method="POST">@csrf<input type="hidden" name="direction" value="up"><button class="text-brand-blue font-bold" @disabled($loop->first)>上へ</button></form>
                    <form action="{{ route('categories.move', $category->id) }}" method="POST">@csrf<input type="hidden" name="direction" value="down"><button class="text-brand-blue font-bold" @disabled($loop->last)>下へ</button></form>
                    <form action="{{ route('categories.destroy', $category->id) }}" method="POST" onsubmit="return confirm('このカテゴリーを削除しますか？')">@csrf @method('DELETE')<button class="text-red-600 font-bold">削除</button></form>
                </div>
            </div>
        @empty
            <p class="text-slate-500">カテゴリーがありません。上のフォームから追加できます。</p>
        @endforelse
    </div>
    <a href="{{ route('items.index') }}" class="text-brand-blue font-bold">在庫一覧へ戻る</a>
</div>
@endsection
