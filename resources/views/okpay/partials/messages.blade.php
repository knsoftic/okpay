@if (session('success'))
    <div class="flash success" role="status"><x-icon name="check"/> <span>{{ session('success') }}</span></div>
@endif
@if (session('error'))
    <div class="flash error" role="alert"><x-icon name="alert"/> <span>{{ session('error') }}</span></div>
@endif
@php($problems = collect($errors->getBags())->flatMap(fn ($bag) => $bag->all())->unique())
@if ($problems->isNotEmpty())
    <div class="flash error" role="alert">
        <x-icon name="alert"/>
        @if ($problems->count() === 1)
            <span>{{ $problems->first() }}</span>
        @else
            <ul>@foreach ($problems as $problem)<li>{{ $problem }}</li>@endforeach</ul>
        @endif
    </div>
@endif
