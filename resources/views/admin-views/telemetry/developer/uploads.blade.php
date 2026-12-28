@use('App\Services\DeveloperPortal\WordsOfTheManual', 'Words')
{{-- Found by what each address checks: one that begins to take a file stands here without anybody adding it. --}}
<p class="k-manual__lead">{{ translate('send_files_as_multipart_form_data_not_as_json_what_stands_beside_each_file_is_what_the_shop_checks') }}</p>
<section class="k-pane k-reference">
    @forelse (collect($data['endpoints'])->sortBy(fn (array $endpoint): int => str_starts_with($endpoint['path'], '/api') ? 0 : 1) as $endpoint)
        <div class="k-takes">
            @include('admin-views.telemetry.developer._endpoint-row', ['endpoint' => $endpoint])
            <ul>
                @foreach (array_filter($endpoint['body'], fn (array $field): bool => ($field['type'] ?? null) === 'file') as $field)
                    <li><code dir="ltr">{{ $field['name'] }}</code> @forelse ($field['constraints'] ?? [] as $constraint)<span>{{ Words::ofRule(rule: $constraint) }}</span>@empty<span>{{ translate('neither_kind_nor_size_is_checked') }}</span>@endforelse @if (!empty($field['required'])) <b>{{ translate('required') }}</b>@endif</li>
                @endforeach
            </ul>
        </div>
    @empty
        <x-k.empty scene="parcel_open" :title="translate('no_endpoint_takes_a_file')" />
    @endforelse
</section>
