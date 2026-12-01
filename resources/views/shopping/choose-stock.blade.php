@extends('layouts.app')

@section('title', '在庫の追加先を選ぶ - くらすと')

@section('content')
<div class="max-w-2xl mx-auto bg-white rounded-3xl p-6 sm:p-8 shadow-soft space-y-5">
    <h1 class="text-xl font-black text-brand-blue">在庫の追加先を選んでください</h1>
    <p class="text-sm text-slate-600">「{{ $entry->name }}」と同じ名前の商品が複数あります。名前が同じでも別の商品かもしれません。内容を確認し、追加先を選んでください。</p>
    <form action="{{ route('shopping.toggle', $entry->id) }}" method="POST" class="shopping-status-form space-y-4">
        @csrf
        <input type="hidden" name="status" value="購入済">
        <fieldset class="space-y-3">
            <legend class="font-bold text-slate-700">追加先</legend>
            @foreach($candidates as $candidate)
                <label class="flex items-start gap-3 rounded-2xl border border-blue-100 p-4">
                    <input type="radio" name="stock_choice" value="{{ $candidate->id }}" required>
                    <span class="text-sm text-slate-700">
                        <strong>{{ $candidate->name }}</strong>（商品番号 {{ $candidate->id }}、在庫 {{ $candidate->stock_quantity }} 個）<br>
                        分類：{{ $candidate->category->name ?? '未設定' }} ／ 購入先：{{ $candidate->defaultStore->name ?? '未設定' }}
                        @if($candidate->memo)<br>メモ：{{ $candidate->memo }}@endif
                    </span>
                </label>
            @endforeach
            <label class="flex items-center gap-3 rounded-2xl border border-blue-100 p-4 text-sm font-bold text-slate-700">
                <input type="radio" name="stock_choice" value="new" required>
                新しい商品として在庫に登録する
            </label>
        </fieldset>
        <div class="flex flex-wrap gap-4">
            <button type="submit" class="px-5 py-3 rounded-2xl bg-brand-blue text-white font-bold">選んで購入済みにする</button>
            <a href="{{ route('shopping.index') }}" class="px-5 py-3 rounded-2xl border border-blue-200 text-brand-blue font-bold">戻る</a>
        </div>
    </form>
</div>
<script>
    document.querySelector('.shopping-status-form').addEventListener('submit', function (event) {
        if (this.dataset.submitting === 'true') {
            event.preventDefault();
            return;
        }
        this.dataset.submitting = 'true';
        this.querySelector('button[type="submit"]').disabled = true;
    });
</script>
@endsection
