<?php

namespace App\Http\Controllers\Admin\Profiles;

use App\Http\Controllers\Controller;
use App\Models\Profile\ProfileName;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Services\AuditLogger;
use App\Services\Profiles\ProfileForm;
use App\Services\Profiles\ProfileNames;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The kinds of people and shops this shop shows, and what each is called here. */
class ProfileTypeController extends Controller
{
    public function __construct(private readonly ProfileNames $names, private readonly AuditLogger $audit)
    {
    }

    public function index(): View
    {
        return view('admin-views.profiles.types', [
            'types' => ProfileType::query()->orderBy('sort')->orderBy('id')->get(),
            'names' => $this->names,
            'counts' => PublicProfile::query()->toBase()->select('type_id')->selectRaw('count(*) as people')->groupBy('type_id')->pluck('people', 'type_id'),
            'languages' => ProfileForm::languages(),
            'written' => ProfileName::query()->where('storefront_country', '')->get()->mapWithKeys(static fn (ProfileName $name): array => ["$name->type_id.$name->locale.$name->place.$name->form" => $name->value]),
        ]);
    }

    public function update(Request $request, ProfileType $type): RedirectResponse
    {
        $places = ['one.any', 'one.f', 'one.m', 'many.any', 'list_title.any', 'list_text.any'];
        $sent = $request->validate([
            'is_active' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:-9999', 'max:9999'],
            'words' => ['array:' . implode(',', ProfileForm::languages())],
            'words.*' => ['array'],
            'words.*.*' => ['array'],
            'words.*.*.*' => ['nullable', 'string', 'max:191'],
        ]);

        $before = $type->only(['is_active', 'sort']);
        $type->fill(['is_active' => (bool) ($sent['is_active'] ?? false), 'sort' => (int) ($sent['sort'] ?? $type->sort)])->save();
        foreach ($sent['words'] ?? [] as $locale => $words) {
            foreach ($places as $place) {
                [$at, $form] = explode('.', $place);
                $this->names->write(type: $type, place: $at, form: $form, locale: $locale, value: $words[$at][$form] ?? null);
            }
        }
        $this->audit->record(action: 'profile.type_changed_in_the_shop', subject: $type, before: $before, after: $type->only(['is_active', 'sort']) + ['words' => $sent['words'] ?? []]);
        ToastMagic::success(translate('saved_successfully'));

        return redirect()->to(route('admin.profiles.types.index') . '#type-' . $type->id);
    }
}
