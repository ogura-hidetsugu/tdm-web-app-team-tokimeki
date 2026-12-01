@extends('layouts.app')

@section('title', '商品を編集 - くらすと')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <h1 class="text-2xl font-black text-brand-blue font-rounded">商品を編集</h1>
    <p class="text-sm text-slate-600">商品名を変更しても、紐付いた買い物リストの名前は変わりません。</p>
    <form action="{{ route('items.update', $item->id) }}" method="POST" enctype="multipart/form-data" class="bg-white rounded-3xl p-6 space-y-5 border border-blue-100">
        @csrf
        @method('PUT')
        <input type="hidden" name="version" value="{{ old('version', $item->version) }}">
        <label class="block font-bold">商品名 <input class="block w-full rounded-xl border-blue-200" name="name" maxlength="100" required value="{{ old('name', $item->name) }}"></label>
        <label class="block font-bold">カテゴリー
            <select name="category_id" class="block w-full rounded-xl border-blue-200">
                <option value="">未設定</option>
                @foreach($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('category_id', $item->category_id) === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="block font-bold">購入先
            <select name="default_store_id" class="block w-full rounded-xl border-blue-200">
                <option value="">未設定</option>
                @foreach($stores as $store)
                    <option value="{{ $store->id }}" @selected((string) old('default_store_id', $item->default_store_id) === (string) $store->id)>{{ $store->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="block font-bold">在庫数 <input type="number" class="block w-full rounded-xl border-blue-200" name="stock_quantity" min="0" max="9999" required value="{{ old('stock_quantity', $item->stock_quantity) }}"></label>
        <label class="block font-bold">低在庫の目安 <input type="number" class="block w-full rounded-xl border-blue-200" name="reorder_level" min="0" max="9999" required value="{{ old('reorder_level', $item->reorder_level ?? 1) }}"></label>
        <label class="block font-bold">定期購入
            <select name="is_recurring" class="block w-full rounded-xl border-blue-200">
                <option value="0" @selected(!old('is_recurring', $item->is_recurring))>いいえ</option>
                <option value="1" @selected(old('is_recurring', $item->is_recurring))>はい</option>
            </select>
        </label>
        <label class="block font-bold">購入周期（日） <input type="number" class="block w-full rounded-xl border-blue-200" name="purchase_cycle_days" min="1" max="365" value="{{ old('purchase_cycle_days', $item->purchase_cycle_days) }}"></label>
        <label class="block font-bold">商品リンク <input type="url" class="block w-full rounded-xl border-blue-200" name="product_url" maxlength="2048" value="{{ old('product_url', $item->product_url) }}"></label>
        <label class="block font-bold">メモ <textarea class="block w-full rounded-xl border-blue-200" name="memo" maxlength="1000">{{ old('memo', $item->memo) }}</textarea></label>
        <fieldset class="space-y-2">
            <legend class="font-bold">写真</legend>
            <label><input type="radio" name="photo_action" value="keep" @checked(old('photo_action', 'keep') === 'keep')> そのまま</label>
            <label><input type="radio" name="photo_action" value="replace" @checked(old('photo_action') === 'replace')> 変更</label>
            <label><input type="radio" name="photo_action" value="remove" @checked(old('photo_action') === 'remove')> 表示から削除</label>
            <input type="file" name="photo" accept="image/jpeg,image/png,image/gif,image/webp" class="block w-full">
            <p class="text-xs text-slate-500">写真は5MB以下。表示から削除しても元ファイルは自動削除しません。</p>
        </fieldset>
        <label class="block font-bold">写真の表示
            <select name="photo_display" class="block w-full rounded-xl border-blue-200">
                <option value="original" @selected(old('photo_display', $item->photo_display) === 'original')>元の写真</option>
                <option value="cutout" @selected(old('photo_display', $item->photo_display) === 'cutout')>切り抜き</option>
            </select>
        </label>
        <div class="flex gap-4"><button type="submit" class="pressable px-6 py-3 rounded-xl bg-brand-blue text-white font-bold">保存する</button><a href="{{ route('items.edit', $item->id) }}" class="text-brand-blue font-bold">再読み込み</a><a href="{{ route('items.index') }}" class="text-brand-blue font-bold">戻る</a></div>
    </form>
</div>
@endsection
