{{-- What stands under a department, for whoever asks for it by itself (route category-ajax). --}}
@if ($category->childes->isNotEmpty())
    @foreach ($category->childes as $categoryChild)
        <section>
            <h3 dir="auto"><a href="{{ route('category-products', ['slug' => $categoryChild->wordInItsAddress()]) }}">{{ $categoryChild['name'] }}</a></h3>
            <ul>
                @foreach ($categoryChild->childes as $child)
                    <li><a href="{{ route('category-products', ['slug' => $child->wordInItsAddress()]) }}" dir="auto">{{ $child['name'] }}</a></li>
                @endforeach
            </ul>
        </section>
    @endforeach
@else
    <x-lk.button kind="line" :href="route('category-products', ['slug' => $category->wordInItsAddress()])">{{ translate('view_Products') }}</x-lk.button>
@endif
