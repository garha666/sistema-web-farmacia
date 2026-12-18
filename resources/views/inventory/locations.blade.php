@extends('layouts.admin')
@section('title', __('locations.title'))
@section('content')
<div class="space-y-5">
    <h1 class="text-2xl font-bold text-slate-900">{{ __('locations.title') }}</h1>
    @if(session('locationStatus'))<p role="status" class="font-medium text-emerald-700">{{ session('locationStatus') }}</p>@endif
    @if($errors->any())<p role="alert" class="text-red-700">{{ $errors->first() }}</p>@endif
    <form class="flex flex-wrap gap-3" method="get">
        <input class="rounded-lg border p-2" type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('locations.search') }}" aria-label="{{ __('locations.search') }}">
        <select class="max-w-full rounded-lg border p-2" name="category" aria-label="{{ __('locations.category') }}">
            <option value="">{{ __('locations.all') }}</option>
            @foreach($categories as $name)<option @selected(request('category') === $name)>{{ $name }}</option>@endforeach
        </select>
        <button class="rounded-lg bg-slate-900 px-4 py-2 text-white">{{ __('locations.filter') }}</button>
    </form>
    <datalist id="categories">@foreach($categories as $name)<option value="{{ $name }}"></option>@endforeach</datalist>
    @forelse($products as $product)
        <article class="space-y-3 rounded-xl border bg-white p-4 text-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="font-bold text-slate-900">{{ $product->name }}</h2>
                    <p class="text-slate-600">{{ $product->barcode }} · {{ $product->category ?? __('locations.none') }}</p></div>
                @if(auth()->user()->role === 'admin')
                    <form class="flex flex-wrap gap-2" method="post" action="{{ route('inventory.classify', $product) }}">
                        @csrf
                        <input list="categories" class="rounded-lg border p-2" name="category" maxlength="60" value="{{ $product->category }}" placeholder="{{ __('locations.category') }}" aria-label="{{ __('locations.category') }}">
                        <button class="font-semibold text-emerald-700">{{ __('locations.save') }}</button>
                    </form>
                @endif
            </div>
            @php($batches = $lots->get($product->id, collect()))
            @foreach([...$batches, null] as $batch)
                @php($units = $batch?->remaining_quantity ?? ($product->stock - $batches->sum('remaining_quantity')))
                @php($stored = $batch?->warehouse_quantity ?? $product->unlotted_warehouse)
                @continue(!$units && $batch === null && $batches->isNotEmpty())
                <div class="flex flex-wrap items-center justify-between gap-3 border-t pt-3">
                    <div class="flex flex-wrap gap-3 tabular-nums">
                        <strong>{{ $batch ? $batch->lot.' · '.$batch->expires_on->format('d/m/Y') : __('locations.legacy') }}</strong>
                        <span>{{ __('locations.warehouse') }}: {{ $stored }}</span>
                        <span>{{ __('locations.display') }}: {{ $units - $stored }}</span>
                    </div>
                    @php($loss = auth()->user()->role === 'quimico')
                    @if(($loss || auth()->user()->role === 'bodeguero') && $units > 0)
                        <form class="flex flex-wrap gap-2" action="{{ route($loss ? 'inventory.loss' : 'inventory.transfer', $product) }}" method="post">
                            @csrf
                            <input type="hidden" name="operation" value="{{ Str::uuid() }}">
                            <input type="hidden" name="receipt_id" value="{{ $batch?->id }}">
                            <select name="origin" aria-label="{{ __('locations.origin') }}" class="rounded-lg border p-2">
                                @if($stored)<option value="warehouse">{{ __('locations.warehouse') }} → {{ __('locations.'.($loss ? 'loss' : 'display')) }}</option>@endif
                                @if($units > $stored)<option value="display">{{ __('locations.display') }} → {{ __('locations.'.($loss ? 'loss' : 'warehouse')) }}</option>@endif
                            </select>
                            <input class="w-24 rounded-lg border p-2" type="number" required min="1" name="quantity" placeholder="{{ __('locations.quantity') }}" aria-label="{{ __('locations.quantity') }}">
                            @if($loss)<input required name="reason" maxlength="150" class="rounded-lg border p-2" placeholder="{{ __('locations.reason') }}" aria-label="{{ __('locations.reason') }}">@endif
                            <button class="rounded-lg bg-slate-900 px-4 py-2 text-white">{{ __('locations.'.($loss ? 'authorize' : 'transfer')) }}</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </article>
    @empty
        <p>{{ __('locations.empty') }}</p>
    @endforelse
    {{ $products->links() }}
    @if($events->isNotEmpty())
        <h2 class="font-bold">{{ __('locations.history') }}</h2>
        @foreach($events as $event)
            <p class="break-words border-t pt-2 text-sm">{{ $event->created_at }} · {{ $event->actor }} · {{ $event->product }} · {{ $event->lot ?? __('locations.legacy') }} ·
                <strong>{{ $event->quantity }} · {{ __('locations.'.$event->origin) }} → {{ __('locations.'.$event->destination) }}</strong> {{ $event->reason }}</p>
        @endforeach
    @endif
</div>
@endsection
