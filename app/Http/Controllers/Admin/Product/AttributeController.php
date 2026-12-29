<?php

namespace App\Http\Controllers\Admin\Product;

use App\Contracts\Repositories\AttributeRepositoryInterface;
use App\Contracts\Repositories\TranslationRepositoryInterface;
use App\Enums\PagedList;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\AttributeRequest;
use App\Http\Resources\AttributeResource;
use App\Traits\PaginatorTrait;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use App\Services\Catalogue\AttributeOptionValues;
use App\Services\Catalogue\AttributeUse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AttributeController extends BaseController
{
    use PaginatorTrait;

    public function __construct(
        private readonly AttributeRepositoryInterface   $attributeRepo,
        private readonly TranslationRepositoryInterface $translationRepo,
    )
    {
    }

    /**
     * @param Request|null $request
     * @param string|null $type
     * @return View Index function is the starting point of a controller
     * Index function is the starting point of a controller
     */
    public function index(Request|null $request, ?string $type = null): View
    {
        $attributes = $this->attributeRepo->getListWhere(searchValue: requestString('searchValue') ?: null, dataLimit: PagedList::sizeOrTheShopsDefault());
        $language = webConfigList(name: 'pnc_language');
        $defaultLanguage = $language[0] ?? getDefaultLanguage();
        return view('admin-views.attribute.view', [
            ...compact('attributes', 'language', 'defaultLanguage'),
            'values' => app(AttributeOptionValues::class)->recordedFor(attributeIds: $attributes->pluck('id')->all()),
            'used' => AttributeUse::products(),
        ]);
    }

    public function getList(): JsonResponse
    {
        $attributes = $this->attributeRepo->getList(dataLimit: 'all');
        return response()->json(AttributeResource::collection($attributes));
    }

    public function getUpdateView(string|int $id): View|RedirectResponse
    {
        $attribute = $this->attributeRepo->getFirstWhere(params: ['id' => $id], relations: ['translations']);
        if (!$attribute) {
            ToastMagic::error(translate('no_data_found'));

            return redirect()->route('admin.attribute.view');
        }
        $language = webConfigList(name: 'pnc_language');
        $defaultLanguage = $language[0] ?? getDefaultLanguage();
        $optionValues = app(AttributeOptionValues::class);
        return view('admin-views.attribute.edit', [
            ...compact('attribute', 'language', 'defaultLanguage'),
            'asksForValues' => $optionValues->isEnabled(),
            'values' => $optionValues->recordedFor(attributeIds: [$attribute['id']])->get($attribute['id'], collect()),
            'used' => AttributeUse::products(),
        ]);
    }

    public function getTranslationData(string|int $id):JsonResponse
    {
        $attribute = $this->attributeRepo->getFirstWhere(params: ['id' => $id], relations: ['translations']);
        abort_if(boolean: is_null($attribute), code: 404);
        return response()->json([
            'id' => $attribute['id'],
            'name' => $attribute['name'],
            'translations' => $attribute['translations']
        ]);
    }


    public function add(AttributeRequest $request): JsonResponse|RedirectResponse
    {
        $dataArray = [
            'name' => $request['name'][array_search('en', $request['lang'])],
        ];
        if ($request->has('attribute_id') && $request->attribute_id) {
            $this->attributeRepo->update(id: $request->attribute_id, data: $dataArray);
            $this->translationRepo->update(request: $request, model: 'App\Models\Attribute', id: $request->attribute_id);
            ToastMagic::success(translate('attribute_updated_successfully'));
        } else {
            $savedAttributes = $this->attributeRepo->add(data: $dataArray);
            $this->translationRepo->add(request: $request, model: 'App\Models\Attribute', id: $savedAttributes->id);
            ToastMagic::success(translate('attribute_added_successfully'));
        }
        return back();
    }

    public function update(AttributeRequest $request): RedirectResponse
    {
        $dataArray = [
            'name' => $request['name'][array_search('en', $request['lang'])],
        ];

        $this->attributeRepo->update(id: $request['id'], data: $dataArray);
        $this->translationRepo->update(request: $request, model: 'App\Models\Attribute', id: $request['id']);

        ToastMagic::success(translate('attribute_updated_successfully'));
        return back();
    }

    public function delete(Request $request): JsonResponse
    {
        $this->attributeRepo->delete(params: ['id' => $request['id']]);
        $this->translationRepo->delete(model: 'App\Models\Attribute', id: $request['id']);
        return response()->json(['message' => translate('attribute_deleted_successfully')]);
    }

}
