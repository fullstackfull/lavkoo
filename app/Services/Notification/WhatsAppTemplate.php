<?php

namespace App\Services\Notification;

use App\Exceptions\WhatsAppNotSentException;
use App\Models\NotificationTemplateMapping;
use App\Services\ChatwootService;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Marketing\MarketingUnsubscribeLink;
use Closure;

/** An approved template of WhatsApp, filled in for one person and sent through the account of the shop in force. */
final class WhatsAppTemplate
{
    /** The template the shop chose for this event, in the language asked for where it has one. */
    public function of(string $event, ?string $language = null): ?NotificationTemplateMapping
    {
        $mappings = NotificationTemplateMapping::query()->where(['provider' => 'chatwoot', 'event' => $event, 'enabled' => true])->orderBy('id')->get();
        $spoken = LanguageOfAFolder::of($language ?? getDefaultLanguage());

        return $mappings->first(static fn (NotificationTemplateMapping $mapping): bool => str_starts_with(strtolower((string) $mapping->template_language), $spoken))
            ?? $mappings->first();
    }

    /**
     * @param Closure(string): mixed $fill what stands for a field of the template
     * @param bool $needsAWayOut whether the message may not leave without the link that stops the next one
     *
     * @throws WhatsAppNotSentException
     */
    public function send(NotificationTemplateMapping $mapping, string $phone, ?string $name, Closure $fill, bool $needsAWayOut, ?ChatwootService $account = null): void
    {
        $account ??= app(ChatwootService::class);
        $template = $account->getWhatsAppTemplate($mapping->template_name, $mapping->template_language);

        if (!$template) {
            throw new WhatsAppNotSentException('WhatsApp template not found in Chatwoot.');
        }

        // The readable text of the message, which is what the conversation shows.
        $content = (string) (collect($template['components'] ?? [])->firstWhere('type', 'BODY')['text'] ?? '');

        if ($needsAWayOut && !MarketingUnsubscribeLink::hasAPlaceIn(variableMapping: $mapping->variable_mapping, templateText: $content)) {
            throw new WhatsAppNotSentException(translate('this_whatsapp_template_has_no_unsubscribe_link'));
        }

        $bodyParams = [];
        foreach ($mapping->variable_mapping ?? [] as $variable => $field) {
            $bodyParams[(string) $variable] = (string) ($fill((string) $field) ?? '');
        }
        foreach ($bodyParams as $variable => $value) {
            $content = str_replace('{{' . $variable . '}}', $value, $content);
        }

        $account->sendWhatsAppTemplate(
            phone: $phone,
            templateName: $mapping->template_name,
            content: $content,
            bodyParams: $bodyParams,
            language: $mapping->template_language,
            category: $mapping->template_category ?? 'MARKETING',
            name: $name ?: null,
        );
    }
}
