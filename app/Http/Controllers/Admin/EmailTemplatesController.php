<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\Repositories\TranslationRepositoryInterface;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\EmailTemplateRequest;
use App\Repositories\BusinessSettingRepository;
use App\Repositories\EmailTemplatesRepository;
use App\Repositories\SocialMediaRepository;
use App\Services\EmailTemplateService;
use App\Services\Notification\MarketEmailTemplate;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class   EmailTemplatesController extends BaseController
{
    public function __construct(
        private readonly EmailTemplatesRepository       $emailTemplatesRepo,
        private readonly EmailTemplateService           $emailTemplateService,
        private readonly BusinessSettingRepository      $businessSettingRepo,
        private readonly SocialMediaRepository          $socialMediaRepo,
        private readonly TranslationRepositoryInterface $translationRepo,
        private readonly MarketEmailTemplate              $marketTemplates,
    )
    {
    }

    /**
     * This screen edits the PLATFORM's templates, never a market's override of one (I1-03).
     *
     * A market's row shares `(user_type, template_name)` with the platform's and this table has no unique key, so without the narrowing an
     * operator could open "the order-placed e-mail", be handed Kuwait's override by whichever row the planner returned first, and change
     * the wording of one market while believing they were changing the platform's. The filter is empty until the column exists, so every
     * query here is unchanged on an installation that has not run the migration.
     *
     * @return array<string, mixed>
     */
    private function thePlatformsTemplate(string $templateName, string $userType): array
    {
        return array_merge(['template_name' => $templateName, 'user_type' => $userType], $this->marketTemplates->thePlatformsOwnRow());
    }

    /** @return array<string, mixed> */
    private function thePlatformsTemplatesOf(string $userType): array
    {
        return array_merge(['user_type' => $userType], $this->marketTemplates->thePlatformsOwnRow());
    }

    public function index(Request|null $request, ?string $type = null): View
    {
        $socialMedia = $this->socialMediaRepo->getListWhere(filters: ['status' => 1], dataLimit: 'all');

        return view('email-templates.mail-tester', compact('socialMedia'));
    }

    public function getView($userType, $templateName): View
    {
        $this->getEmailTemplateForData(userType: $userType);
        $language = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'pnc_language']);
        $socialMedia = $this->socialMediaRepo->getListWhere(filters: ['status' => 1], dataLimit: 'all');
        $template = $this->emailTemplatesRepo->getFirstWhere(
            params: array_merge(['user_type' => $userType, 'template_name' => $templateName], $this->marketTemplates->thePlatformsOwnRow()),
            relations: ['translations', 'translationCurrentLanguage'],
        );
        return view('admin-views.business-settings.email-template.index', compact('template', 'language', 'socialMedia'));
    }

    protected function getEmailTemplateForData($userType): Collection
    {
        $emailTemplates = $this->emailTemplatesRepo->getListWhere(filters: $this->thePlatformsTemplatesOf(userType: $userType));
        $emailTemplateArray = $this->emailTemplateService->getEmailTemplateData(userType: $userType);
        foreach ($emailTemplateArray as $value) {
            $checkKey = $emailTemplates->where('template_name', $value)->first();
            if ($checkKey === null) {
                $hideField = $this->emailTemplateService->getHiddenField(userType: $userType, templateName: $value);
                $title = $this->emailTemplateService->getTitleData(userType: $userType, templateName: $value);
                $body = $this->emailTemplateService->getBodyData(userType: $userType, templateName: $value);
                $this->emailTemplatesRepo->add(
                    data: $this->emailTemplateService->getAddData(userType: $userType, templateName: $value, hideField: $hideField, title: $title, body: $body)
                );
            }
        }
        foreach ($emailTemplates as $value) {
            if (!in_array($value['template_name'], $emailTemplateArray)) {
                $this->emailTemplatesRepo->delete(params: ['id' => $value['id']]);
            }
        }
        return $this->emailTemplatesRepo->getListWhere(filters: $this->thePlatformsTemplatesOf(userType: $userType));
    }

    public function update(EmailTemplateRequest $request, $templateName, $userType): RedirectResponse
    {
        $emailTemplate = $this->emailTemplatesRepo->getFirstWhere(params: $this->thePlatformsTemplate(templateName: $templateName, userType: $userType));
        $data = $this->emailTemplateService->getUpdateData(request: $request, template: $emailTemplate);
        $this->emailTemplatesRepo->update(id: $emailTemplate['id'], data: $data);
        $requestNames = ['title', 'body', 'button_name', 'footer_text', 'copyright_text'];
        $this->addTranslateData(lang: $request['lang'], requestNames: $requestNames, id: $emailTemplate['id'], request: $request);
        ToastMagic::success(translate('update_successfully'));
        return redirect()->back();
    }

    protected function addTranslateData($lang, $requestNames, $id, $request): void
    {
        foreach ($lang as $value) {
            foreach ($requestNames as $name) {
                $values = $request->input($name, []);
                $langValue = is_array($values) ? ($values[$value] ?? null) : null;
                if ($langValue && $value !== 'en') {
                    $this->translationRepo->updateData(
                        model: 'App\Models\EmailTemplate',
                        id: $id,
                        lang: $value,
                        key: $name,
                        value: $langValue
                    );
                }
            }
        }
    }

    public function updateStatus(Request $request, $templateName, $userType): JsonResponse
    {
        $emailTemplate = $this->emailTemplatesRepo->getFirstWhere(params: $this->thePlatformsTemplate(templateName: $templateName, userType: $userType));
        $templateName = str_replace('-', '_', $templateName);
        $this->emailTemplatesRepo->update(id: $emailTemplate['id'], data: ['status' => $request->get('status', 0)]);
        return response()->json([
            'message' => $request->has('status') && $request['status'] ? translate($templateName . '_mail_is_on') : translate($templateName . '_mail_is_off'),
            'success' => 200
        ]);
    }
}
