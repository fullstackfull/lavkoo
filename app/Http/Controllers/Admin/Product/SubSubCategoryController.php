<?php

namespace App\Http\Controllers\Admin\Product;

use App\Contracts\Repositories\CategoryRepositoryInterface;
use App\Contracts\Repositories\SeoMetaInfoRepositoryInterface;
use App\Contracts\Repositories\TranslationRepositoryInterface;
use App\Enums\PagedList;
use App\Exports\CategoryListExport;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\CategoryUpdateRequest;
use App\Http\Requests\Admin\SubCategoryAddRequest;
use App\Services\Catalogue\CategoryTree;
use App\Services\CategoryService;
use App\Services\Seo\SlugRedirectSuggester;
use App\Services\SeoMetaInfoService;
use App\Traits\PaginatorTrait;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SubSubCategoryController extends BaseController
{
    use PaginatorTrait;

    public function __construct(
        private readonly CategoryRepositoryInterface    $categoryRepo,
        private readonly SeoMetaInfoService             $seoMetaInfoService,
        private readonly CategoryService                $categoryService,
        private readonly SeoMetaInfoRepositoryInterface $seoMetaInfoRepo,
        private readonly TranslationRepositoryInterface $translationRepo,
        private readonly SlugRedirectSuggester          $slugRedirects,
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
        $under = $request->filled('under') ? $this->categoryRepo->getFirstWhere(params: ['id' => (int) $request->input('under'), 'position' => CategoryTree::SUB], relations: ['parent']) : null;

        $categories = $this->categoryRepo->getListWhere(
            orderBy: ['parent_id' => 'asc', 'priority' => 'asc', 'id' => 'asc'],
            searchValue: requestString('searchValue') ?: null,
            filters: ['position' => CategoryTree::THIRD, ...($under ? ['parent_id' => $under['id']] : [])],
            relations: ['parent.parent'],
            dataLimit: PagedList::sizeOrTheShopsDefault());

        $categories->loadCount('subSubCategoryProduct');

        $parentCategories = $this->categoryRepo->getListWhere(
            orderBy: ['priority' => 'asc'],
            filters: ['position' => CategoryTree::MAIN],
            dataLimit: 'all');

        $languages = webConfigList(name: 'pnc_language');
        $defaultLanguage = $languages[0] ?? getDefaultLanguage();

        return view('admin-views.category.sub-sub-category-view', [
            'categories' => $categories,
            'under' => $under,
            'heights' => CategoryTree::heights(),
            'neighbours' => CategoryTree::neighbours(height: CategoryTree::THIRD),
            'parentCategories' => $parentCategories,
            'languages' => $languages,
            'defaultLanguage' => $defaultLanguage,
        ]);
    }

    public function add(SubCategoryAddRequest $request, CategoryService $categoryService): RedirectResponse
    {
        $dataArray = $categoryService->getAddData(request: $request);
        $savedCategory = $this->categoryRepo->add(data: $dataArray);
        $this->translationRepo->add(request: $request, model: 'App\Models\Category', id: $savedCategory->id);
        $seoMetaData = $this->seoMetaInfoService->getModelSEOData(request: $request, seoMetaInfo: $savedCategory?->seo, type: 'App\Models\Category', modelId: $savedCategory->id, action: 'add');
        $this->seoMetaInfoRepo->add(data: $seoMetaData);
        ToastMagic::success(translate('Sub_Sub_Category_Added_Successfully'));
        return back();
    }

    public function update(CategoryUpdateRequest $request, CategoryService $categoryService): JsonResponse
    {
        $category = $this->categoryRepo->getFirstWhere(params: ['id' => $request['id']]);
        $oldSlug = $category['slug'] ?? null;
        $dataArray = $categoryService->getUpdateData(request: $request, data: $category);
        $this->categoryRepo->update(id: $request['id'], data: $dataArray);
        $this->translationRepo->update(request: $request, model: 'App\Models\Category', id: $request['id']);
        $this->slugRedirects->suggest(entityType: 'category', oldSlug: $oldSlug, newSlug: $dataArray['slug'] ?? $oldSlug);

        ToastMagic::success(translate('Sub_Sub_Category_updated_successfully'));
        return response()->json();
    }

    public function delete(Request $request): JsonResponse
    {
        $this->categoryRepo->delete(params: ['id' => $request['id']]);
        return response()->json(['message' => translate('deleted_successfully')]);
    }

    public function getSubCategory(Request $request, CategoryService $categoryService): JsonResponse
    {
        $data = $this->categoryRepo->getListWhere(orderBy: ['priority' => 'asc'], filters: ['parent_id' => $request['id']], dataLimit: 'all');
        return response()->json([
            'html' => $categoryService->getSelectOptionHtml(data: $data),
        ]);
    }

    public function getExportList(Request $request): BinaryFileResponse
    {
        $subSubCategories = $this->categoryRepo->getListWhere(orderBy: ['id' => 'desc'], searchValue: requestString('searchValue') ?: null, filters: ['position' => CategoryTree::THIRD, ...($request->filled('under') ? ['parent_id' => $request->integer('under')] : [])], dataLimit: 'all');
        $active = $subSubCategories->where('home_status', 1)->count();
        $inactive = $subSubCategories->where('home_status', 0)->count();
        return Excel::download(new CategoryListExport([
            'categories' => $subSubCategories,
            'title' => 'sub_sub_category',
            'search' => $request['searchValue'],
            'active' => $active,
            'inactive' => $inactive,
        ]), 'sub-sub-category-list.xlsx'
        );
    }

}
