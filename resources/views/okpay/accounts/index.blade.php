@extends('okpay.layout')

@section('title', 'Accounts')

@section('content')
    <div class="page-head">
        <div>
            <h1>Accounts</h1>
            <p>Each account logs in with its own PIN and works with its own credentials.</p>
        </div>
        <a class="btn" href="{{ route('okpay.web.accounts.create') }}"><x-icon name="plus"/> New account</a>
    </div>

    @if ($accounts->isEmpty())
        <div class="card empty">
            <p>No accounts yet. Make one with a name, a 4-digit PIN and the HaoxPay credentials.</p>
            <a class="btn" href="{{ route('okpay.web.accounts.create') }}"><x-icon name="plus"/> New account</a>
        </div>
    @else
        <ul class="accounts">
            @foreach ($accounts as ['user' => $account, 'workspace' => $ws])
                <li @class(['card', 'account', 'off' => ! $account->is_active])>
                    <div class="account-top">
                        <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($account->name, 0, 1)) }}</span>
                        <div>
                            <h2><a href="{{ $ws->url('index') }}">{{ $account->name }}</a></h2>
                            <p>{{ $account->orders_count }} {{ Str::plural('order', $account->orders_count) }}@if ($account->pending_count), {{ $account->pending_count }} pending @endif</p>
                        </div>
                        <span class="status {{ $account->is_active ? 'success' : 'failed' }}">{{ $account->is_active ? 'On' : 'Off' }}</span>
                    </div>

                    <dl class="mini-balances">
                        @forelse ($ws->gateways() as $name => $gw)
                            <div class="gw-{{ $name }}">
                                <dt class="gw-name">{{ $gw['label'] }}</dt>
                                <dd data-mini-balance="{{ $ws->url('balance', ['gateway' => $name, 'currency' => $gw['currency']]) }}" data-currency="{{ $gw['currency'] }}">…</dd>
                            </div>
                        @empty
                            <div><dt>No credentials yet</dt><dd></dd></div>
                        @endforelse
                    </dl>

                    <div class="account-actions">
                        <a class="btn" href="{{ $ws->url('index') }}">Open</a>
                        <a class="btn btn-line" href="{{ route('okpay.web.accounts.edit', $account) }}"><x-icon name="edit"/> Edit</a>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
