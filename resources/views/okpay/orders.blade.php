@extends('okpay.layout')

@section('title', 'Orders')

@section('content')
    @php($days = \App\Models\OkpayOrder::HIDE_AFTER_DAYS)
    <div class="page-head">
        <div>
            <h1>Orders</h1>
            <p>
                @if ($showHidden)
                    All orders, also the ones older than {{ $days }} days. <a href="{{ request()->fullUrlWithoutQuery(['hidden', 'page']) }}">Hide them</a>
                @else
                    The last {{ $days }} days. Older orders are hidden.
                    @if ($hiddenCount)<a href="{{ request()->fullUrlWithQuery(['hidden' => 1, 'page' => null]) }}">Show {{ $hiddenCount }} hidden</a>@endif
                @endif
            </p>
        </div>
        @if ($history && $history['count'])
            <details class="ask">
                <summary class="btn-danger"><x-icon name="trash"/> Delete history</summary>
                <form class="ask-box" method="post" action="{{ $workspace->url('orders.delete') }}">
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="last" value="{{ $history['last'] }}">
                    <h2>Delete {{ $history['count'] }} {{ Str::plural('order', $history['count']) }} of {{ $workspace->name() }}?</h2>
                    <p>This deletes the whole history of this account, hidden orders too. It can't be undone.</p>
                    @if ($history['pending'])<p>{{ $history['pending'] }} pending {{ $history['pending'] === 1 ? 'order stays' : 'orders stay' }}, because money may still move.</p>@endif
                    <button class="btn-danger solid full" data-busy="Deleting…">Delete for good</button>
                </form>
            </details>
        @endif
    </div>

    <form class="filters" method="get" action="{{ $workspace->url('orders') }}" role="search">
        @if ($showHidden)<input type="hidden" name="hidden" value="1">@endif
        <div class="filter-q">
            <input name="q" type="search" value="{{ $filters['q'] }}" maxlength="64"
                   placeholder="Order number, transaction ID, name or account" aria-label="Search orders">
            <button class="btn" type="submit"><x-icon name="search"/> Search</button>
        </div>
        <select name="type" aria-label="Type" data-submit>
            <option value="">In and out</option>
            <option value="payin" @selected($filters['type'] === 'payin')>Pay in</option>
            <option value="payout" @selected($filters['type'] === 'payout')>Pay out</option>
        </select>
        <select name="status" aria-label="Status" data-submit>
            <option value="">Every status</option>
            @foreach (['pending' => 'Pending', 'success' => 'Success', 'failed' => 'Failed'] as $value => $label)
                <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @if ($gateways->count() > 1)
            <select name="gateway" aria-label="Gateway" data-submit>
                <option value="">Both gateways</option>
                @foreach ($gateways as $name => $gw)
                    <option value="{{ $name }}" @selected($filters['gateway'] === $name)>{{ $gw['label'] }}</option>
                @endforeach
            </select>
        @endif
    </form>

    <section class="card">
        @if ($orders->isEmpty())
            <div class="empty">
                @if (array_filter($filters))
                    <p>No order matches this search.</p>
                    <a class="btn btn-line" href="{{ $workspace->url('orders') }}">Show all orders</a>
                @else
                    <p>{{ $showHidden ? 'No orders yet.' : "No orders in the last {$days} days." }} Start with a pay in or a pay out.</p>
                @endif
            </div>
        @else
            @include('okpay.partials.order-list')
            @if ($orders->hasPages())
                <nav class="pager" aria-label="More orders">
                    @if ($orders->onFirstPage())<span></span>@else<a class="btn btn-line" href="{{ $orders->previousPageUrl() }}" rel="prev">Newer</a>@endif
                    <span>{{ $orders->firstItem() }} to {{ $orders->lastItem() }} of {{ $orders->total() }}</span>
                    @if ($orders->hasMorePages())<a class="btn btn-line" href="{{ $orders->nextPageUrl() }}" rel="next">Older</a>@else<span></span>@endif
                </nav>
            @endif
        @endif
    </section>
@endsection
