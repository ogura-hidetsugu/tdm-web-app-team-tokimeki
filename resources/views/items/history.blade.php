@extends('layouts.app')

@section('title', '在庫履歴 - くらすと')

@section('content')
<div class="space-y-6">
    <div class="bg-white rounded-3xl p-6 shadow-soft border border-blue-100 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-black text-brand-blue font-rounded">在庫履歴</h1>
            <p class="text-xs font-bold text-slate-400 mt-2">この家族の在庫変更を新しい順に表示します。</p>
        </div>
        <a href="{{ route('items.index') }}" class="px-5 py-3 rounded-2xl border border-blue-200 text-brand-blue font-bold hover:bg-blue-50">在庫一覧へ戻る</a>
    </div>
    <div class="bg-white rounded-3xl p-6 shadow-soft border border-blue-100">
        @forelse($movements as $movement)
            <div class="py-4 border-b border-slate-100 flex flex-wrap justify-between gap-3">
                <div>
                    <p class="font-bold text-brand-textDark">{{ $movement->item?->name ?? $movement->note ?? '削除された商品' }}</p>
                    <p class="text-xs text-slate-500 mt-1">{{ ['initial' => '登録時の在庫', 'manual' => '手動変更', 'purchase' => '購入', 'cancel' => '購入の取消'][$movement->operation] ?? '在庫変更' }} · {{ $movement->user?->display_name ?? '不明' }}</p>
                </div>
                <div class="text-right">
                    <p class="font-black text-brand-blue">{{ $movement->quantity_change > 0 ? '+' : '' }}{{ $movement->quantity_change }} 個</p>
                    <p class="text-xs text-slate-400 mt-1">{{ $movement->operated_at?->format('Y/m/d H:i') }}</p>
                </div>
            </div>
        @empty
            <p class="py-8 text-center text-slate-500">在庫履歴はまだありません。</p>
        @endforelse
        <div class="mt-5">{{ $movements->links() }}</div>
    </div>
</div>
@endsection
