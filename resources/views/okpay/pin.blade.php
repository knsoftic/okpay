@extends('okpay.layout')

@section('title', 'Change PIN')

@section('content')
    <div class="page-head">
        <div>
            <h1>Change PIN</h1>
            <p>The PIN you log in with as <b>{{ auth()->user()->name }}</b>.</p>
        </div>
    </div>

    <form class="card pin-card" method="post" action="{{ route('okpay.web.pin.update') }}">
        @csrf
        @method('PUT')
        @include('okpay.partials.pin-fields')
        <p class="hint">The old PIN stops working, and other devices are logged out.</p>
    </form>
@endsection
