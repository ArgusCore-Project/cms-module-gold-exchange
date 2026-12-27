@extends('layouts.site')
@section('title', __('Gold exchange'))

@section('content')
    <div class="ag-wrap">
        <div class="ag-row ag-row--apart">
            <h1 class="ag-title">{{ __('Gold exchange') }}</h1>
            @if ($balance !== null) <p class="ag-big">{{ number_format($balance) }} <span class="ag-dim ag-small">{{ $inGame ? __('Shop Points') : __('points') }}</span></p> @endif
        </div>
        <p class="ag-lead">{{ __('Turn a character\'s gold into :points.', ['points' => $targetName]) }}
            <strong>{{ trans_choice(':gold gold for :n point|:gold gold for :n point', 1, ['gold' => number_format($rate), 'n' => 1]) }}</strong></p>
        @error('gold') <p class="ag-error ag-error--box" role="alert">{{ $message }}</p> @enderror
        @error('sure') <p class="ag-error ag-error--box" role="alert">{{ $message }}</p> @enderror

        @if ($problem)
            <p class="ag-empty">{{ $problem }}</p>
        @elseif (! $characters)
            <p class="ag-empty">{{ __('You need a character with gold to exchange.') }}</p>
        @else
            <div class="ag-scroll ag-block"><table class="ag-table">
                <thead><tr><th>{{ __('Character') }}</th><th>{{ __('Realm') }}</th><th class="ag-num">{{ __('Level') }}</th><th class="ag-num">{{ __('Gold') }}</th><th class="ag-num">{{ __('Good for') }}</th></tr></thead>
                <tbody>
                    @foreach ($characters as $row)
                        <tr><td>{{ $row['character']->name }}</td><td class="ag-dim">{{ $row['realm'] }}</td><td class="ag-num">{{ $row['character']->level }}</td>
                            <td class="ag-num">{{ number_format($row['gold']) }}</td>
                            <td class="ag-num">@if ($row['why'])<span class="ag-dim">{{ $row['why'] }}</span>@else{{ trans_choice(':n point|:n points', $row['most'], ['n' => number_format($row['most'])]) }}@endif</td></tr>
                    @endforeach
                </tbody>
            </table></div>

            <form class="ag-form ag-panel ag-block" method="post" action="{{ route('gold.exchange') }}">
                @csrf
                <label for="character">{{ __('Take the gold from') }}</label>
                <select id="character" name="character" required>
                    @foreach ($characters as $row)
                        <option value="{{ $row['value'] }}" @selected(old('character') === $row['value']) @disabled($row['why'] || $row['most'] < 1)>{{ $row['character']->name }} ({{ $row['realm'] }}) · {{ number_format($row['gold']) }} {{ __('gold') }}</option>
                    @endforeach
                </select>
                <label for="points">{{ __('Points you want') }}</label>
                <input id="points" name="points" type="number" inputmode="numeric" min="1" step="1" value="{{ old('points', 1) }}" required>
                <p class="ag-hint">{{ __('Each point costs :gold gold.', ['gold' => number_format($rate)]) }}
                    @if ($keep > 0) {{ __('A character keeps at least :gold gold.', ['gold' => number_format($keep)]) }} @endif
                    @if ($minLevel > 1) {{ __('Characters from level :level.', ['level' => $minLevel]) }} @endif
                    @if ($leftToday !== null) {{ trans_choice('You can still get :n point today.|You can still get :n points today.', $leftToday, ['n' => number_format($leftToday)]) }} @endif</p>
                <p class="ag-hint">{{ __('The character must be out of the game while you exchange: log out of the game first, and stay out until this page says it is done.') }}</p>
                <label class="ag-check"><input type="checkbox" name="sure" value="1" required> {{ __('I know that an exchange cannot be undone: points do not become gold again.') }}</label>
                <p><button class="ag-btn ag-btn--big" type="submit">{{ __('Exchange') }}</button></p>
            </form>
        @endif

        @if ($history->isNotEmpty())
            <section class="ag-block">
                <h2>{{ __('Your last exchanges') }}</h2>
                <div class="ag-scroll"><table class="ag-table">
                    <thead><tr><th>{{ __('Character') }}</th><th class="ag-num">{{ __('Gold') }}</th><th class="ag-num">{{ __('Points') }}</th><th>{{ __('State') }}</th><th>{{ __('When') }}</th></tr></thead>
                    <tbody>
                        @foreach ($history as $exchange)
                            <tr><td>{{ $exchange->character }}</td><td class="ag-num">{{ number_format($exchange->gold()) }}</td><td class="ag-num">{{ number_format($exchange->points) }}</td>
                                <td>{{ match ($exchange->status) { 'done' => __('Done'), 'failed' => __('Not exchanged, nothing taken'), 'closed' => __('Closed by the team'), default => __('On hold: tell the team exchange number :number', ['number' => $exchange->id]) } }}</td>
                                <td class="ag-dim">{{ $exchange->created_at->diffForHumans() }}</td></tr>
                        @endforeach
                    </tbody>
                </table></div>
            </section>
        @endif
    </div>
@endsection
