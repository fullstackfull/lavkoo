@extends('layouts.admin.app')

@section('title', translate('option_values'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3">
            <h2 class="h1 mb-0 d-flex gap-2 align-items-center">
                <img src="{{ dynamicAsset(path: 'public/assets/new/back-end/img/attribute.png') }}" alt="">
                {{ translate('option_values') }} &mdash; {{ $attribute->name }}
            </h2>
            <p class="mb-0 fs-12">
                {{ translate('values_recorded_here_are_offered_on_the_product_forms_beside_the_field_a_value_that_is_not_on_the_list_can_still_be_typed') }}
            </p>
        </div>

        <div class="row g-3">
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-body">
                        <form action="{{ route('admin.attribute.option-values.store', ['attribute' => $attribute->id]) }}" method="post">
                            @csrf
                            <div class="form-group">
                                <label class="form-label" for="value">{{ translate('value') }}</label>
                                <input type="text" class="form-control" id="value" name="value" maxlength="191" required
                                       placeholder="{{ translate('what_is_written_onto_the_product') }}">
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="label">{{ translate('label') }}</label>
                                <input type="text" class="form-control" id="label" name="label" maxlength="191"
                                       placeholder="{{ translate('what_the_screen_shows_optional') }}">
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="market">{{ translate('market') }}</label>
                                <select class="form-control" id="market" name="market">
                                    <option value="">{{ translate('every_market') }}</option>
                                    @foreach($markets as $code => $name)
                                        <option value="{{ $code }}">{{ $name }} ({{ $code }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-group">
                                <label class="form-label" for="sort_order">{{ translate('order') }}</label>
                                <input type="number" class="form-control" id="sort_order" name="sort_order" min="0" max="65535" value="0">
                            </div>
                            <button type="submit" class="btn btn--primary w-100">{{ translate('add') }}</button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="card">
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead>
                                <tr>
                                    <th>{{ translate('value') }}</th>
                                    <th>{{ translate('label') }}</th>
                                    <th>{{ translate('market') }}</th>
                                    <th>{{ translate('order') }}</th>
                                    <th>{{ translate('status') }}</th>
                                    <th class="text-end">{{ translate('action') }}</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($values as $value)
                                    <tr>
                                        <td>{{ $value->value }}</td>
                                        <td>{{ $value->label ?? '-' }}</td>
                                        <td>{{ $value->market !== "" ? $value->market : translate("every_market") }}</td>
                                        <td>{{ $value->sort_order }}</td>
                                        <td>
                                            <form action="{{ route('admin.attribute.option-values.status', ['attribute' => $attribute->id, 'value' => $value->id]) }}" method="post">
                                                @csrf
                                                <input type="hidden" name="status" value="{{ $value->is_active ? 0 : 1 }}">
                                                <button type="submit" class="btn btn-sm {{ $value->is_active ? 'btn-outline-success' : 'btn-outline-secondary' }}">
                                                    {{ $value->is_active ? translate('active') : translate('inactive') }}
                                                </button>
                                            </form>
                                        </td>
                                        <td class="text-end">
                                            <form action="{{ route('admin.attribute.option-values.delete', ['attribute' => $attribute->id, 'value' => $value->id]) }}" method="post">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-danger">{{ translate('remove') }}</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center">
                                            {{ translate('no_value_is_recorded_yet_so_the_product_forms_show_the_field_they_always_showed') }}
                                        </td>
                                    </tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
