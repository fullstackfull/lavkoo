@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
<div class="k-manual__pair k-manual__pair--well">
    <section class="k-pane k-page">
        <h2>{{ translate('what_each_answer_means') }}</h2>
        <dl class="k-statuses">
            @foreach ($data['statuses'] as $status)
                @php([$meaning, $todo] = Words::ofStatus(status: $status['status']) ?? [$status['meaning'], $status['note']])
                <div data-k-class="{{ intdiv($status['status'], 100) }}"><dt class="k-num">{{ $status['status'] }}</dt><dd><b>{{ $meaning }}</b>{{ $todo }}</dd></div>
            @endforeach
        </dl>
    </section>
    <section class="k-pane k-page">
        <h2>{{ translate('every_error_has_this_form') }}</h2>
        @include('admin-views.telemetry.developer._code', ['code' => json_encode($data['envelope'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), 'language' => 'json'])
        <p>{{ translate('a_wrong_field_answers_with_403_and_not_with_422_the_apps_in_the_hands_of_customers_count_on_it') }}</p>
    </section>
</div>
