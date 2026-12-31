<?php

namespace App\Http\Controllers\Admin\Product;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductFactRequest;
use App\Models\Category;
use App\Models\ProductFact;
use App\Models\ProductFactValue;
use App\Services\Catalogue\ProductFactForm;
use App\Services\Catalogue\ProductFacts;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/** The facts the products of this shop tell in fields of their own: ingredients, how to use, skin type. */
class ProductFactController extends Controller
{
    public function __construct(
        private readonly ProductFactForm $form,
        private readonly ProductFacts $facts,
    ) {
    }

    public function index(): View
    {
        return view('admin-views.product-facts.index', [
            'facts' => ProductFact::query()->select('product_facts.*')->selectSub(ProductFactValue::query()->selectRaw('count(distinct product_id)')->whereColumn('product_fact_id', 'product_facts.id'), 'products_count')
                ->with('choices')->orderBy('place')->orderBy('id')->get(),
            'departments' => Category::query()->where('position', 0)->get()->keyBy('id'),
            'areTold' => $this->facts->areOn(),
        ]);
    }

    public function create(): View
    {
        return $this->formOf(fact: null);
    }

    public function store(ProductFactRequest $request): RedirectResponse
    {
        $this->form->save(written: $request->validated() + ['may_narrow' => $request->boolean('may_narrow'), 'is_on' => $request->boolean('is_on')]);
        ToastMagic::success(translate('saved_successfully'));

        return redirect()->route('admin.product-facts.index');
    }

    public function edit(ProductFact $fact): View
    {
        return $this->formOf(fact: $fact);
    }

    public function update(ProductFactRequest $request, ProductFact $fact): RedirectResponse
    {
        $this->form->save(written: $request->validated() + ['may_narrow' => $request->boolean('may_narrow'), 'is_on' => $request->boolean('is_on')], fact: $fact);
        ToastMagic::success(translate('saved_successfully'));

        return redirect()->route('admin.product-facts.index');
    }

    public function delete(ProductFact $fact): RedirectResponse
    {
        $this->form->remove(fact: $fact);
        ToastMagic::success(translate('Removed_Successfully'));

        return redirect()->route('admin.product-facts.index');
    }

    private function formOf(?ProductFact $fact): View
    {
        return view('admin-views.product-facts.form', [
            'fact' => $fact,
            'languages' => webConfigList(name: 'pnc_language') ?: [getDefaultLanguage()],
            'departments' => Category::query()->where('position', 0)->get(),
        ]);
    }
}
