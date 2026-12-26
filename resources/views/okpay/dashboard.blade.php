@extends('okpay.layout')

@section('title', 'Overview')

@section('content')
    <div class="page-head">
        <h1>Overview</h1>
        <div class="head-actions">
            <a class="btn" href="{{ $workspace->url('payin.form') }}"><x-icon name="in"/> Pay in</a>
            <a class="btn btn-line" href="{{ $workspace->url('payout.form') }}"><x-icon name="out"/> Pay out</a>
        </div>
    </div>

    @if ($gateways->isEmpty())
        <div class="card empty">
            <p>This account has no gateway credentials yet.</p>
            @if ($workspace->visiting)
                <a class="btn" href="{{ route('okpay.web.accounts.edit', $workspace->account) }}">Add credentials</a>
            @endif
        </div>
    @else
        @include('okpay.partials.balances')
    @endif

    <dl class="stats">
        @foreach (['payin' => 'Received, last 24 hours', 'payout' => 'Sent, last 24 hours'] as $type => $label)
            <div class="stat {{ $type }}">
                <dt>{{ $label }}</dt>
                <dd>
                    @forelse ($stats[$type]['sums'] as $currency => $sum)
                        <span class="sum">{{ $sum }} <small>{{ $currency }}</small></span>
                    @empty
                        <span class="sum">0.00</span>
                    @endforelse
                </dd>
                <dd class="note">{{ $stats[$type]['count'] }} {{ Str::plural('order', $stats[$type]['count']) }}</dd>
            </div>
        @endforeach
        <div class="stat">
            <dt>Pending now</dt>
            <dd><a class="sum" href="{{ $workspace->url('orders', ['status' => 'pending']) }}">{{ $stats['pending'] }}</a></dd>
            <dd class="note">Waiting for the gateway</dd>
        </div>
        <div class="stat">
            <dt>Failed, last 24 hours</dt>
            <dd><a class="sum" href="{{ $workspace->url('orders', ['status' => 'failed']) }}">{{ $stats['failed'] }}</a></dd>
            <dd class="note">No money moved</dd>
        </div>
    </dl>

    <section class="card">
        <div class="card-head">
            <h2>Latest orders</h2>
            <form class="search" method="get" action="{{ $workspace->url('orders') }}" role="search">
                <input name="q" type="search" placeholder="Order number" aria-label="Find an order by number" required maxlength="64">
                <button class="btn-line" type="submit"><x-icon name="search"/> Check order</button>
            </form>
        </div>
        @if ($orders->isEmpty())
            <p class="empty">No orders in the last {{ \App\Models\OkpayOrder::HIDE_AFTER_DAYS }} days. Start with a pay in or a pay out.</p>
        @else
            @include('okpay.partials.order-list')
            <a class="more" href="{{ $workspace->url('orders') }}">All orders <x-icon name="next"/></a>
        @endif
    </section>
@endsection
