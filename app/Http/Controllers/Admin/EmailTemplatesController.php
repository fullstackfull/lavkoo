<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\Repositories\TranslationRepositoryInterface;
use App\Http\Controllers\BaseController;
use App\Http\Requests\Admin\EmailTemplateRequest;
use App\Models\EmailTemplate;
use App\Repositories\BusinessSettingRepository;
use App\Repositories\EmailTemplatesRepository;
use App\Repositories\SocialMediaRepository;
use App\Services\EmailTemplateService;
use App\Services\Notification\MarketEmailTemplate;
use App\Services\Notification\MarketTemplateWriter;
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
        private readonly MarketEmailTemplate            $marketTemplates,
        private readonly MarketTemplateWriter           $marketWriter,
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

    /**
     * The template this screen edits: the PLATFORM's own, or ONE market's where a market is chosen and has written one (I1-03).
     *
     * A market that has written nothing yet is shown the platform's template, which is what that market is sent today and what its own
     * copy would start from -- so the operator edits from the real starting point rather than from an empty form, and nothing is written
     * until they save. A market this employee may not write is simply not chosen, and the screen is the platform's, which is the screen
     * that employee already has.
     */
    public function getView(Request $request, $userType, $templateName): View
    {
        $this->getEmailTemplateForData(userType: $userType);
        $language = $this->businessSettingRepo->getFirstWhere(params: ['type' => 'pnc_language']);
        $socialMedia = $this->socialMediaRepo->getListWhere(filters: ['status' => 1], dataLimit: 'all');
        $platformTemplate = $this->emailTemplatesRepo->getFirstWhere(
            params: $this->thePlatformsTemplate(templateName: $templateName, userType: $userType),
            relations: ['translations', 'translationCurrentLanguage'],
        );
        $market = $this->marketWriter->chosen($request->input('market'));
        $marketChoices = $this->marketWriter->choices();
        $marketTemplate = $market === null
            ? null
            : $this->marketWriter->rowFor(market: $market, templateName: $templateName, userType: $userType);
        $template = $marketTemplate ?? $platformTemplate;
        abort_if(boolean: $template === null, code: 404);

        return view('admin-views.business-settings.email-template.index', compact(
            'template', 'language', 'socialMedia', 'market', 'marketChoices', 'marketTemplate',
        ));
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

    /**
     * A save with a market chosen writes THAT market's template and never the platform's (I1-03).
     *
     * The market's row is made here, on the first save, from the platform's own -- see {@see MarketTemplateWriter::openedFor()} for why a
     * template cannot start empty the way a push message can. A save that NAMES a market this employee may not write is refused rather
     * than falling through to the platform's save, which would change the template every market falls back to from a form that asked to
     * change one market's.
     */
    public function update(EmailTemplateRequest $request, $templateName, $userType): RedirectResponse
    {
        $market = $this->marketOf($request);

        if ($market === false) {
            return $this->refuseTheMarket();
        }

        $emailTemplate = $this->theTemplateBeingEdited(market: $market, templateName: $templateName, userType: $userType);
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

    /**
     * The switch of the PLATFORM's template decides whether that e-mail is sent at all. On a MARKET's screen it decides something else,
     * and deliberately: whether that market is sent its OWN template or follows the platform's, because `MarketEmailTemplate` reads an
     * override whose status is 0 as not written. So switching a market off keeps its wording for later rather than stopping its mail --
     * a template screen must not be able to stop one market's order confirmations.
     */
    public function updateStatus(Request $request, $templateName, $userType): JsonResponse
    {
        $market = $this->marketOf($request);

        if ($market === false) {
            return response()->json(['message' => translate('access_Denied') . '!', 'success' => 0], 403);
        }

        $emailTemplate = $this->theTemplateBeingEdited(market: $market, templateName: $templateName, userType: $userType);
        $templateName = str_replace('-', '_', $templateName);
        $this->emailTemplatesRepo->update(id: $emailTemplate['id'], data: ['status' => $request->get('status', 0)]);
        return response()->json([
            'message' => $request->has('status') && $request['status'] ? translate($templateName . '_mail_is_on') : translate($templateName . '_mail_is_off'),
            'success' => 200
        ]);
    }

    /** Takes one market's template away, so that market follows the platform's again. The platform's row is untouched. */
    public function forgetMarketTemplate(Request $request, $templateName, $userType): RedirectResponse
    {
        $market = $this->marketOf($request);

        if ($market === false || $market === null) {
            return $this->refuseTheMarket();
        }

        $this->marketWriter->forget(market: $market, templateName: $templateName, userType: $userType);
        ToastMagic::success(translate('update_successfully'));

        return redirect()->route('admin.system-setup.email-templates.view', [$userType, $templateName]);
    }

    /**
     * The market a write is for: null for the platform's own template, or false when the form named a market this employee may not write.
     *
     * @return string|null|false
     */
    private function marketOf(Request $request): string|null|false
    {
        $asked = $request->input('market');
        $market = $this->marketWriter->chosen($asked);

        return $market === null && $this->marketWriter->namesAMarket($asked) ? false : $market;
    }

    private function refuseTheMarket(): RedirectResponse
    {
        ToastMagic::error(translate('access_Denied') . '!');

        return redirect()->back();
    }

    /** The row a write lands on: the platform's own, or the market's, made from the platform's the first time that market is saved. */
    private function theTemplateBeingEdited(?string $market, string $templateName, string $userType): EmailTemplate
    {
        $platform = $this->emailTemplatesRepo->getFirstWhere(params: $this->thePlatformsTemplate(templateName: $templateName, userType: $userType));

        return $market === null ? $platform : $this->marketWriter->openedFor(market: $market, platform: $platform);
    }
}
