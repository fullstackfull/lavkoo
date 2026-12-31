<?php

namespace Modules\Blog\app\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Request;
use App\Traits\LeavesAMissingPage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Modules\Blog\app\Models\Blog;
use Modules\Blog\app\Models\BlogCategory;
use Modules\Blog\app\Services\Frontend\FrontendBlogService;
use Modules\Blog\app\Traits\BlogCategoryTrait;
use Modules\Blog\app\Traits\BlogTrait;

class FrontendBlogController extends Controller
{

    use BlogTrait;
    use BlogCategoryTrait;
    use LeavesAMissingPage;

    public function __construct(
        private readonly FrontendBlogService $frontendBlogService,
        private readonly Blog                $blog,
    )
    {
    }

    public function index(Request $request): View
    {
        $this->frontendBlogService->getCheckLocale(request: $request);
        $titleData = getWebConfig(name: 'blog_feature_title') ?? [];
        $subTitleData = getWebConfig(name: 'blog_feature_sub_title') ?? [];

        $search = $request->input('search');
        $blogListQuery = Blog::active()->where('is_published', 1)
            ->with(['category' => function ($query) {
                return $query->active();
            }, 'translations'])
            ->when($search, function ($query) use ($search) {
                return $query->where(function ($subquery) use ($search) {
                    return $subquery->where('title', 'like', "%{$search}%")
                        ->orWhere('writer', 'like', "%{$search}%")
                        ->orWhereHas('category', function ($query) use ($search) {
                            return $query->where('name', 'like', "%{$search}%");
                        });
                });
            })
            ->when($request['writer'], function ($query) use ($request) {
                return $query->where('writer', 'like', "%{$request['writer']}%");
            })
            ->when($request['category'], function ($query) use ($request) {
                return $query->whereHas('category', function ($subquery) use ($request) {
                    return $subquery->where('name', 'like', "%{$request['category']}%");
                });
            });

        $blogList = $this->getPriorityWiseBlogQuery(query: $blogListQuery, dataLimit: 7, appends: request()->all());
        $recentBlogList = Blog::active()->where('is_published', 1)->with(['category', 'translations'])->orderByDesc('publish_date')->latest()->paginate(5);
        $blogCategoryList = BlogCategory::active()->orderBy('click_count', 'desc');
        $blogCategoryList = $this->getPriorityWiseBlogCategoryQuery(query: $blogCategoryList, dataLimit: 'all');

        return view(VIEW_FILE_NAMES['frontend_blog_list'], [
            'blogTitle' => $titleData[getDefaultLanguage()] ?? ($titleData['en'] ?? ''),
            'blogSubTitle' => $subTitleData[getDefaultLanguage()] ?? ($subTitleData['en'] ?? ''),
            'blogList' => $blogList,
            'recentBlogList' => $recentBlogList,
            'blogCategoryList' => $blogCategoryList,
            ...$this->frontendBlogService->platformViewData(),
        ]);
    }

    public function getDetailsView(Request $request): View|JsonResponse|RedirectResponse
    {
        $this->frontendBlogService->getCheckLocale(request: $request);
        $blogData = $this->blog->withoutGlobalScopes()->with(['category' => function ($query) {
            return $query->active();
        }, 'translations', 'seoInfo'])
            ->where(['slug' => $request['slug'], 'status' => 1, 'is_published' => 1])
            ->first();

        if (!$blogData) {
            if ($request->ajax()) {
                return response()->json([
                    'message' => translate('Blog_not_found'),
                    'status' => 404,
                ]);
            }
            return $this->answerForAMissingPage(word: (string) $request['slug']);
        }

        if (request('source') == '' && !in_array($blogData['id'], session('user_visited_blog_ids', []))) {
            session(['user_visited_blog_ids' => [$blogData['id']]]);
            $blogData->increment('click_count');
        }

        return $this->frontendBlogService->detailsView(blogData: $blogData);
    }

    public function getPopularBlogs(Request $request): View
    {
        $search = $request->input('search');
        $popularBlogList = Blog::active()->where('is_published', 1)->with(['category' => function ($query) {
            return $query->active();
        }, 'translations'])
            ->when($search, function ($query, $search) {
                $query->where(function ($subquery) use ($search) {
                    $subquery->where('title', 'like', "%{$search}%")
                        ->orWhere('writer', 'like', "%{$search}%")
                        ->orWhereHas('category', function ($query) use ($search) {
                            return $query->where('name', 'like', "%{$search}%");
                        });;
                });
            })
            ->when($request['writer'], function ($query) use ($request) {
                return $query->where('writer', 'like', "%{$request['writer']}%");
            })
            ->when($request['category'], function ($query) use ($request) {
                return $query->whereHas('category', function ($subquery) use ($request) {
                    return $subquery->where('name', 'like', "%{$request['category']}%");
                });
            })
            ->orderBy('click_count', 'desc')->latest()->paginate(6)->appends(request()->all());

        $recentBlogList = Blog::active()->where('is_published', 1)->with(['category', 'translations'])->orderByDesc('publish_date')->latest()->paginate(5);
        $blogCategoryList = BlogCategory::active()->orderBy('click_count', 'desc');
        $blogCategoryList = $this->getPriorityWiseBlogCategoryQuery(query: $blogCategoryList, dataLimit: 'all');

        return view(VIEW_FILE_NAMES['frontend_popular_blogs_view'], [
            'popularBlogList' => $popularBlogList,
            'blogCategoryList' => $blogCategoryList,
            'recentBlogList' => $recentBlogList,
            ...$this->frontendBlogService->platformViewData(),
        ]);
    }
}
