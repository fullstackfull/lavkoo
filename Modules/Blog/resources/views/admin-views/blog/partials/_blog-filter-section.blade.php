@php
    use App\Utils\DateRangeFilter;

    [$from, $to] = array_map(fn ($day) => $day?->toDateString(), DateRangeFilter::fromMDY(value: $filters['publish_date']) ?? [null, null]);
@endphp
<form action="{{ url()->current() }}" method="GET">
    <div class="offcanvas offcanvas-end k-asks" tabindex="-1" id="offcanvas-which-articles" aria-labelledby="which-articles">
        <header class="offcanvas-header">
            <h2 id="which-articles">{{ translate('which_articles_do_you_want') }}</h2>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
        </header>
        <div class="offcanvas-body">
            @foreach ($sorting->inTheAddress() as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            @if ($searchValue !== '')<input type="hidden" name="searchValue" value="{{ $searchValue }}">@endif
            <section>
                <h3>{{ translate('how_far_are_they') }}</h3>
                <div class="k-asks__chips">
                    @foreach (['' => translate('all_of_them'), 'shown' => translate('readers_see_them'), 'drafts' => translate('still_being_written'), 'hidden' => translate('taken_off_the_page')] as $of => $says)
                        <label><input type="radio" name="state" value="{{ $of }}" @checked((string) $state === $of)><span>{{ $says }}</span></label>
                    @endforeach
                </div>
            </section>
            <section>
                <h3>{{ translate('in_which_category') }}</h3>
                <div class="k-asks__chips">
                    <label><input type="radio" name="category_id" value="" @checked(!is_numeric($filters['category_id']))><span>{{ translate('every_category') }}</span></label>
                    @foreach($categories as $category)
                        <label><input type="radio" name="category_id" value="{{ $category->id }}" {{request('category_id')==$category->id ? 'checked' :''}}><span dir="auto">{{ $category->nameForItsReaders() }}</span></label>
                    @endforeach
                </div>
            </section>
            <section>
                <h3>{{ translate('published_between') }}</h3>
                <div class="k-asks__period">
                    <div class="k-field"><label for="published-from">{{ translate('from') }}</label><input type="date" name="from" id="published-from" class="form-control" value="{{ $from }}"></div>
                    <div class="k-field"><label for="published-to">{{ translate('to') }}</label><input type="date" name="to" id="published-to" class="form-control" value="{{ $to }}"></div>
                </div>
            </section>
        </div>
        <footer class="offcanvas-footer k-asks__end">
            <a href="{{ route('admin.blog.view') }}" class="k-btn k-btn--secondary">{{ translate('reset') }}</a>
            <button type="submit" class="k-btn k-btn--primary">{{ translate('show_them') }}</button>
        </footer>
    </div>
</form>
