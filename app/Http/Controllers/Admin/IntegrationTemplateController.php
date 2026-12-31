<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\WhatsAppNotSentException;
use App\Http\Controllers\Controller;
use App\Models\NotificationTemplateMapping;
use App\Services\ChatwootService;
use App\Services\Fulfillment\Support\RefusalInWords;
use App\Services\Marketing\MarketingConsentGate;
use App\Services\Marketing\MarketingUnsubscribeLink;
use App\Services\Notification\NotificationTypeRegistry;
use App\Services\Notification\TemplateWords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class IntegrationTemplateController extends Controller
{
    public function index(): View
    {
        $chatwoot = null;

        try {
            // Asked for here and not in the constructor: a shop that is not linked is refused as the service is made, and the page has to say so.
            $chatwoot = app(ChatwootService::class);
            $templates = $chatwoot->getWhatsAppTemplates();
        } catch (WhatsAppNotSentException $refusal) {
            $templates = [];

            session()->flash('error', translate('unable_to_load_whatsapp_templates') . ': ' . RefusalInWords::of($refusal->getMessage()));
        } catch (Throwable $e) {
            $templates = [];
            report($e);

            session()->flash('error', translate('something_went_wrong'));
        }

        /*
         * جميع الإعدادات المحفوظة محليًا.
         * المفتاح = template_name|language
         */
        $savedMappings = NotificationTemplateMapping::where(
            'provider',
            'chatwoot'
        )
            ->get()
            ->keyBy(function ($mapping) {
                return $mapping->template_name . '|' . $mapping->template_language;
            });

        /*
         * تجهيز الـTemplates للواجهة.
         */
        $templates = collect($templates)
            ->map(function (array $template) use ($savedMappings, $chatwoot) {

                $templateName = $template['name'] ?? '';
                $language = $template['language'] ?? '';

                $key = $templateName . '|' . $language;

                $mapping = $savedMappings->get($key);

                /*
                 * استخراج variables مثل:
                 * ["1", "2"]
                 */
                $variables = $chatwoot->getTemplateVariables(
                    $template
                );

                /*
                 * استخراج BODY للعرض في الصفحة.
                 */
                $body = null;

                foreach ($template['components'] ?? [] as $component) {
                    if (($component['type'] ?? null) === 'BODY') {
                        $body = $component['text'] ?? null;
                        break;
                    }
                }

                /*
                 * Header اختياري.
                 */
                $header = null;

                foreach ($template['components'] ?? [] as $component) {
                    if (($component['type'] ?? null) === 'HEADER') {
                        $header = $component['text'] ?? null;
                        break;
                    }
                }

                return [
                    'id' => $template['id'] ?? null,

                    'name' => $templateName,

                    'language' => $language,

                    'category' => $template['category'] ?? null,

                    'status' => $template['status'] ?? null,

                    'parameter_format' =>
                        $template['parameter_format'] ?? null,

                    'header' => $header,

                    'body' => $body,

                    'variables' => $variables,

                    'variables_count' => count($variables),

                    /*
                     * إعداداتنا المحلية.
                     */
                    'mapping_id' => $mapping?->id,

                    'enabled' => (bool) ($mapping?->enabled ?? false),

                    'event' => $mapping?->event,
 'event_condition' => $mapping?->event_condition,
                    'recipient_field' => $mapping?->recipient_field,

                    'variable_mapping' =>
                        $mapping?->variable_mapping ?? [],
                ];
            })
            ->values();

        return view(
            'admin-views.integrations.templates',
            [
                'templates' => $templates,
                'events' => $this->events(),
                'orderStatuses' => $this->orderStatuses(),
                'recipientFields' => $this->recipientFields(),
                'availableFields' => $this->availableFields(),
            ]
        );
    }

    public function save(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'template_name' => [
                'required',
                'string',
                'max:150',
            ],
'event_condition' => [
    'nullable',
    'string',
    'max:100',
],
            'template_language' => [
                'required',
                'string',
                'max:20',
            ],

            'template_category' => [
                'nullable',
                'string',
                'max:50',
            ],

            'event' => [
                'nullable',
                'string',
                'max:100',
            ],

            'recipient_field' => [
                'nullable',
                'string',
                'max:150',
            ],

            'variable_mapping' => [
                'nullable',
                'array',
            ],

            'variable_mapping.*' => [
                'nullable',
                'string',
                'max:150',
            ],
        ]);

        // A marketing message carries its own way out while consent is asked for, so a template with no place for the link cannot be switched on.
        if (
            $request->boolean('enabled')
            && isset($this->events()[$validated['event'] ?? ''])
            && NotificationTypeRegistry::isMarketing(channel: NotificationTypeRegistry::WHATSAPP, type: $validated['event'])
            && app(MarketingConsentGate::class)->enabled()
            && !MarketingUnsubscribeLink::hasAPlaceIn(variableMapping: $validated['variable_mapping'] ?? [])
        ) {
            return redirect()
                ->route('admin.integrations.templates.index')
                ->with('error', translate('this_whatsapp_template_has_no_unsubscribe_link'));
        }

        NotificationTemplateMapping::updateOrCreate(
            [
                'provider' => 'chatwoot',

                'template_name' =>
                    $validated['template_name'],

                'template_language' =>
                    $validated['template_language'],
            ],
            [
                'template_category' =>
                    $validated['template_category'] ?? null,

                'event' =>
                    $validated['event'] ?? null,
'event_condition' =>
    $validated['event_condition'] ?? null,
                'recipient_field' =>
                    $validated['recipient_field'] ?? null,

                'variable_mapping' =>
                    $validated['variable_mapping'] ?? [],

                'enabled' =>
                    $request->boolean('enabled'),
            ]
        );

        return redirect()
            ->route('admin.integrations.templates.index')
            ->with(
                'success',
                translate('settings_saved_successfully')
            );
    }

    protected function orderStatuses(): array
    {
        return [
            'pending' => translate('pending'),
            'confirmed' => translate('confirmed'),
            'processing' => translate('processing'),
            'out_for_delivery' => translate('out_for_delivery'),
            'delivered' => translate('delivered'),
            'canceled' => translate('canceled'),
        ];
    }

    protected function events(): array
    {
        return [
            'order_created' => TemplateWords::ofTheEvent('order_created'),
            'order_status_changed' => TemplateWords::ofTheEvent('order_status_changed'),
            'cart_marketing' => TemplateWords::ofTheEvent('cart_marketing'),
            'abandoned_cart' => TemplateWords::ofTheEvent('abandoned_cart'),
            'back_in_stock' => TemplateWords::ofTheEvent('back_in_stock'),
            'price_drop' => TemplateWords::ofTheEvent('price_drop'),
            'review_invitation' => TemplateWords::ofTheEvent('review_invitation'),
            'campaign' => TemplateWords::ofTheEvent('campaign'),
        ];
    }

    protected function recipientFields(): array
    {
        return $this->inWords(['customer.phone', 'billing.phone', 'shipping.phone', 'vendor.phone']);
    }

    protected function availableFields(): array
    {
        return $this->inWords([
            'customer.f_name', 'customer.l_name', 'customer.full_name', 'customer.phone', 'customer.email',
            'order.id', 'order.order_amount', 'order.order_status', 'order.payment_status', 'order.payment_method',
            'vendor.f_name', 'vendor.l_name', 'vendor.phone',
            'product.name', 'product.price', 'cart.items_count', 'cart.total', 'message.title', 'message.text', 'message.link',
            MarketingUnsubscribeLink::TEMPLATE_FIELD,
        ]);
    }

    /** @param list<string> $names @return array<string, string> */
    private function inWords(array $names): array
    {
        return array_combine($names, array_map(TemplateWords::ofTheField(...), $names));
    }
}
