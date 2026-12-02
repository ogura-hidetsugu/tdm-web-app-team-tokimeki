@extends('layouts.app')

@section('title', '商品を編集 - くらすと')

@section('content')
<style>
    .item-edit { max-width: 900px; margin: 0 auto; color: #263a55; }
    .item-edit-header, .item-edit-form { background: #fff; border: 1px solid #d9e8fa; border-radius: 28px; box-shadow: 0 8px 24px rgba(74, 133, 217, .1); }
    .item-edit-header { padding: 20px 24px; display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 18px; }
    .item-edit-header h1 { font-size: 1.6rem; font-weight: 900; color: #253853; }
    .item-edit-header p, .item-edit-help { color: #63758c; font-size: .84rem; line-height: 1.6; }
    .item-edit-back { color: #3979da; font-weight: 800; font-size: .85rem; white-space: nowrap; }
    .item-edit-form { padding: clamp(18px, 4vw, 36px); display: grid; gap: 16px; }
    .item-edit-section { border: 1px solid #e0ecfa; border-radius: 22px; padding: clamp(16px, 3vw, 22px); background: #fff; min-width: 0; }
    .item-edit-section.tinted { background: #f2f7fe; }
    .item-edit-title { display: block; font-weight: 900; font-size: 1rem; margin-bottom: 12px; color: #293c58; }
    .item-edit-label { display: block; font-size: .9rem; font-weight: 800; margin-bottom: 8px; }
    .item-edit-input { display: block; width: 100%; padding: 12px 15px; border: 1px solid #cbd9e9; border-radius: 14px; background: white; color: #263a55; font-size: 1rem; }
    .item-edit-input:focus-visible, .item-edit button:focus-visible, .item-edit a:focus-visible, .item-edit input[type=file]:focus-visible { outline: 3px solid #77abff; outline-offset: 3px; }
    .item-edit-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px; }
    .item-edit-choices { display: flex; flex-wrap: wrap; gap: 8px; }
    .item-edit-choice { position: relative; display: inline-flex; cursor: pointer; }
    .item-edit-choice input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .item-edit-choice span { display: block; min-height: 42px; padding: 10px 16px; border: 1px solid #cadcf1; border-radius: 13px; background: white; font-size: .86rem; font-weight: 700; text-align: center; }
    .item-edit-choice input:checked + span { background: #397be5; color: white; border-color: #397be5; }
    .item-edit-choice input:focus-visible + span { outline: 3px solid #77abff; outline-offset: 3px; }
    .item-edit-switch { position: relative; display: inline-flex; align-items: center; gap: 10px; cursor: pointer; font-weight: 700; }
    .item-edit-switch input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .item-edit-switch-track { width: 54px; height: 30px; border-radius: 99px; background: #a7b3c1; padding: 3px; transition: background .15s; }
    .item-edit-switch-track::after { content: ''; display: block; width: 24px; height: 24px; border-radius: 50%; background: white; transition: transform .15s; }
    .item-edit-switch input:checked + .item-edit-switch-track { background: #397be5; }
    .item-edit-switch input:checked + .item-edit-switch-track::after { transform: translateX(24px); }
    .item-edit-switch input:focus-visible + .item-edit-switch-track { outline: 3px solid #77abff; outline-offset: 3px; }
    .item-edit-switch .on, .item-edit-switch input:checked ~ .off { display: none; }
    .item-edit-switch input:checked ~ .on { display: inline; }
    .item-edit-stepper { display: flex; align-items: center; gap: 10px; }
    .item-edit-stepper input { max-width: 112px; text-align: center; font-size: 1.35rem; font-weight: 900; }
    .item-edit-stepper button { width: 42px; height: 42px; flex-shrink: 0; border: 1px solid #6ba0f6; border-radius: 50%; color: #397be5; background: white; font-size: 1.5rem; line-height: 1; }
    .item-edit-stepper button[hidden] { display: none; }
    .item-edit-photo-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-top: 14px; }
    .item-edit-photo { display: block; position: relative; cursor: pointer; }
    .item-edit-photo input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .item-edit-photo-card { display: grid; justify-items: center; gap: 8px; padding: 12px; border: 2px solid #dce6f2; border-radius: 18px; background: white; font-weight: 800; }
    .item-edit-photo input:checked + .item-edit-photo-card { border-color: #397be5; color: #397be5; background: #f3f8ff; }
    .item-edit-photo input:focus-visible + .item-edit-photo-card { outline: 3px solid #77abff; outline-offset: 3px; }
    .item-edit-photo-image { width: 100%; height: 120px; display: grid; place-items: center; overflow: hidden; border-radius: 12px; background: #eff5fc; color: #74879d; font-size: .8rem; }
    .item-edit-photo-image img { width: 100%; height: 100%; object-fit: contain; }
    .item-edit-actions { display: grid; gap: 10px; }
    .item-edit-save, .item-edit-cancel { display: block; text-align: center; border-radius: 15px; padding: 14px; font-weight: 900; }
    .item-edit-save { background: linear-gradient(100deg, #6fa5fa, #397be5); color: white; box-shadow: 0 6px 15px rgba(57, 123, 229, .25); }
    .item-edit-cancel { border: 1px solid #72a3ed; color: #397be5; background: white; }
    .item-edit-conflict { padding: 16px; background: #fff5ed; border: 1px solid #f8c99d; border-radius: 16px; }
    @media (max-width: 600px) { .item-edit-header { align-items: flex-start; flex-direction: column; } .item-edit-grid { grid-template-columns: 1fr; } .item-edit-photo-image { height: 100px; } }
</style>
@php
    $originalRef = $item->photo_original_ref ?: $item->photo_cutout_ref;
    $cutoutRef = $item->photo_cutout_ref ?: $item->photo_original_ref;
    $photoUrl = fn ($ref) => $ref ? (\Illuminate\Support\Str::startsWith($ref, ['http://', 'https://', 'data:', '/']) ? $ref : asset($ref)) : null;
@endphp
<div class="item-edit font-rounded">
    <div class="item-edit-header">
        <div>
            <h1>商品を編集 <span aria-hidden="true" class="text-brand-yellow">✦</span></h1>
            <p>商品名を変更しても、紐付いた買い物リストの名前は変わりません。</p>
        </div>
        <a class="item-edit-back" href="{{ route('items.index') }}">在庫一覧に戻る ›</a>
    </div>
    <form action="{{ route('items.update', $item->id) }}" method="POST" enctype="multipart/form-data" class="item-edit-form">
        @csrf
        @method('PUT')
        <input type="hidden" name="version" value="{{ old('version', $item->version) }}">
        @if($errors->has('version'))
            <div class="item-edit-conflict" role="alert">
                <p>別の操作で商品が更新されました。入力内容を確認のうえ、再読み込みしてください。</p>
                <a href="{{ route('items.edit', $item->id) }}" class="item-edit-back">最新の情報を読み込む</a>
            </div>
        @endif
        <section class="item-edit-section">
            <h2 class="item-edit-title">基本情報</h2>
            <label for="item-name" class="item-edit-label">商品名 <span class="text-red-500">必須</span></label>
            <input id="item-name" class="item-edit-input" name="name" maxlength="100" required value="{{ old('name', $item->name) }}">
            <fieldset class="mt-5">
                <legend class="item-edit-label">カテゴリー</legend>
                <div class="item-edit-choices">
                    <label class="item-edit-choice"><input type="radio" name="category_id" value="" @checked((string) old('category_id', $item->category_id) === '')><span>未設定</span></label>
                    @foreach($categories as $category)
                        <label class="item-edit-choice"><input type="radio" name="category_id" value="{{ $category->id }}" @checked((string) old('category_id', $item->category_id) === (string) $category->id)><span>{{ $category->name }}</span></label>
                    @endforeach
                </div>
            </fieldset>
        </section>
        <section class="item-edit-section tinted">
            <h2 class="item-edit-title">在庫</h2>
            <div class="item-edit-grid">
                <div>
                    <label class="item-edit-label" for="stock-quantity">在庫数</label>
                    <div class="item-edit-stepper">
                        <button type="button" data-step="-1" data-target="stock-quantity" aria-label="在庫数を1個減らす" hidden>−</button>
                        <input id="stock-quantity" type="number" class="item-edit-input" name="stock_quantity" min="0" max="9999" required value="{{ old('stock_quantity', $item->stock_quantity) }}">
                        <button type="button" data-step="1" data-target="stock-quantity" aria-label="在庫数を1個増やす" hidden>＋</button><span>個</span>
                    </div>
                    <p class="item-edit-help mt-2">変更した数量は在庫履歴に記録されます。</p>
                </div>
                <div>
                    <label class="item-edit-label" for="reorder-level">低在庫の目安</label>
                    <div class="item-edit-stepper">
                        <button type="button" data-step="-1" data-target="reorder-level" aria-label="低在庫の目安を1個減らす" hidden>−</button>
                        <input id="reorder-level" type="number" class="item-edit-input" name="reorder_level" min="0" max="9999" required value="{{ old('reorder_level', $item->reorder_level ?? 1) }}">
                        <button type="button" data-step="1" data-target="reorder-level" aria-label="低在庫の目安を1個増やす" hidden>＋</button><span>個</span>
                    </div>
                    <p class="item-edit-help mt-2">在庫が目安以下になるとお知らせします。</p>
                </div>
            </div>
        </section>
        <section class="item-edit-section tinted">
            <h2 class="item-edit-title">定期購入</h2>
            <div>
                <input type="hidden" name="is_recurring" value="0">
                <label class="item-edit-switch">
                    <input type="checkbox" name="is_recurring" value="1" @checked(old('is_recurring', $item->is_recurring))>
                    <span class="item-edit-switch-track" aria-hidden="true"></span>
                    <span>定期購入に設定</span><span class="off" aria-hidden="true">いいえ</span><span class="on" aria-hidden="true">はい</span>
                </label>
            </div>
            <div class="mt-4">
                <label class="item-edit-label" for="purchase-cycle">購入周期（日）</label>
                <input id="purchase-cycle" type="number" class="item-edit-input" style="max-width: 160px" name="purchase_cycle_days" min="1" max="365" value="{{ old('purchase_cycle_days', $item->purchase_cycle_days) }}">
                <p class="item-edit-help mt-2">定期購入に設定する場合は、1〜365日の周期を入力してください。</p>
            </div>
        </section>
        <section class="item-edit-section">
            <h2 class="item-edit-title">購入先・商品リンク</h2>
            <fieldset>
                <legend class="item-edit-label">購入先</legend>
                <div class="item-edit-choices">
                    <label class="item-edit-choice"><input type="radio" name="default_store_id" value="" @checked((string) old('default_store_id', $item->default_store_id) === '')><span>未設定</span></label>
                    @foreach($stores as $store)
                        <label class="item-edit-choice"><input type="radio" name="default_store_id" value="{{ $store->id }}" @checked((string) old('default_store_id', $item->default_store_id) === (string) $store->id)><span>{{ $store->name }}</span></label>
                    @endforeach
                </div>
            </fieldset>
            <div class="mt-5">
                <label class="item-edit-label" for="product-url">商品リンク <span class="text-slate-400 font-normal">任意</span></label>
                <input id="product-url" type="url" class="item-edit-input" name="product_url" maxlength="2048" placeholder="https://" value="{{ old('product_url', $item->product_url) }}">
            </div>
        </section>
        <section class="item-edit-section">
            <h2 class="item-edit-title">商品の写真</h2>
            <fieldset>
                <legend class="item-edit-label">写真の変更</legend>
                <div class="item-edit-choices">
                    <label class="item-edit-choice"><input type="radio" name="photo_action" value="keep" @checked(old('photo_action', 'keep') === 'keep')><span>そのまま</span></label>
                    <label class="item-edit-choice"><input type="radio" name="photo_action" value="replace" @checked(old('photo_action') === 'replace')><span>変更</span></label>
                    <label class="item-edit-choice"><input type="radio" name="photo_action" value="remove" @checked(old('photo_action') === 'remove')><span>表示から削除</span></label>
                </div>
            </fieldset>
            <label class="item-edit-label mt-4" for="item-photo">変更する写真を選ぶ</label>
            <input id="item-photo" type="file" name="photo" accept="image/jpeg,image/png,image/gif,image/webp" class="block w-full text-sm">
            <p class="item-edit-help mt-2">変更するときは「変更」を選び、5MB以下の画像を選択してください。表示から削除しても元ファイルは自動削除しません。</p>
            <fieldset class="mt-4">
                <legend class="item-edit-label">棚での見え方</legend>
                <div class="item-edit-photo-grid">
                    @foreach(['cutout' => ['切り抜き', $cutoutRef], 'original' => ['元の写真', $originalRef]] as $display => [$label, $ref])
                        <label class="item-edit-photo">
                            <input type="radio" name="photo_display" value="{{ $display }}" @checked(old('photo_display', $item->photo_display) === $display)>
                            <span class="item-edit-photo-card"><span class="item-edit-photo-image" data-photo-preview>
                                @if($photoUrl($ref))<img src="{{ $photoUrl($ref) }}" alt="">@else<span>写真はありません</span>@endif
                            </span><span>{{ $label }}</span></span>
                        </label>
                    @endforeach
                </div>
            </fieldset>
        </section>
        <section class="item-edit-section">
            <h2 class="item-edit-title">メモ</h2>
            <label for="item-memo" class="item-edit-label">メモ <span class="text-slate-400 font-normal">任意</span></label>
            <textarea id="item-memo" class="item-edit-input" name="memo" maxlength="1000" rows="3" placeholder="例：特売なら2つ、無香料">{{ old('memo', $item->memo) }}</textarea>
        </section>
        <div class="item-edit-actions">
            <button type="submit" class="item-edit-save pressable">変更を保存する</button>
            <a href="{{ route('items.index') }}" class="item-edit-cancel">キャンセル</a>
        </div>
    </form>
</div>
<script>
document.querySelectorAll('.item-edit-stepper button').forEach(function (button) {
    button.hidden = false;
    button.addEventListener('click', function () {
        const input = document.getElementById(button.dataset.target);
        if (!input.value || !input.checkValidity()) input.value = input.min;
        const value = Math.max(Number(input.min), Math.min(Number(input.max), Number(input.value) + Number(button.dataset.step)));
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });
});
const photoInput = document.getElementById('item-photo');
const photoContainers = Array.from(document.querySelectorAll('[data-photo-preview]'));
const originalPreviews = photoContainers.map(function (container) { return Array.from(container.childNodes).map(function (node) { return node.cloneNode(true); }); });
let photoPreviewUrl = null;
function updatePhotoPreview() {
    const action = document.querySelector('input[name="photo_action"]:checked').value;
    photoContainers.forEach(function (container, index) {
        if (action === 'replace' && photoPreviewUrl) {
            const image = document.createElement('img');
            image.alt = '';
            image.src = photoPreviewUrl;
            container.replaceChildren(image);
        } else if (action === 'remove') {
            const message = document.createElement('span');
            message.textContent = '表示から削除';
            container.replaceChildren(message);
        } else {
            container.replaceChildren(...originalPreviews[index].map(function (node) { return node.cloneNode(true); }));
        }
    });
}
photoInput.addEventListener('change', function () {
    if (photoPreviewUrl) URL.revokeObjectURL(photoPreviewUrl);
    photoPreviewUrl = photoInput.files.length ? URL.createObjectURL(photoInput.files[0]) : null;
    if (photoPreviewUrl) document.querySelector('input[name="photo_action"][value="replace"]').checked = true;
    updatePhotoPreview();
});
document.querySelectorAll('input[name="photo_action"]').forEach(function (radio) {
    radio.addEventListener('change', updatePhotoPreview);
});
updatePhotoPreview();
</script>
@endsection
