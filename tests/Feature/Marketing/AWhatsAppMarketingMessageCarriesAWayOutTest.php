<?php

namespace Tests\Feature\Marketing;

use App\Exceptions\WhatsAppNotSentException;
use App\Http\Controllers\Admin\IntegrationTemplateController;
use App\Models\NotificationTemplateMapping;
use App\Services\ChatwootService;
use App\Services\Marketing\MarketingConsent;
use App\Services\Marketing\MarketingUnsubscribeLink;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;

/**
 * a:734, the words "cart-marketing sends ... carry an unsubscribe link". A WhatsApp message has no footer the platform writes: its text is the
 * template the provider approved, so its way out takes the place of one of the template's variables. While consent is asked for, a template that
 * has no place for it is refused where it is switched on and where it is sent, and the person who picked it is told which field to map.
 */
class AWhatsAppMarketingMessageCarriesAWayOutTest extends TwoShopsTestCase
{
    private const WITHOUT_THE_LINK = ['1' => 'customer.full_name', '2' => 'cart.items_count'];

    private const TEXT_WITHOUT_A_PLACE = 'Hello {{1}}, {{2}} items wait in your cart.';

    /** The longest text WhatsApp takes as the body of a message. */
    private const LONGEST_BODY = 1024;

    public function test_a_template_with_no_place_for_the_link_is_not_sent(): void
    {
        $customer = $this->aCustomerWhoLivesIn('SA');
        $this->answersOnTheAccountPage(customer: $customer, shop: 'SA', ticked: [MarketingConsent::CHANNEL_WHATSAPP]);
        $this->abandonsACart($customer, 'SA');
        $this->whatsApp->approvedText = self::TEXT_WITHOUT_A_PLACE;

        // It names the link, for a variable the approved text does not have: known once the text is read, for the customer it was read for.
        $this->offerTheCartsOf($customer)->assertSessionHas('error', $this->saysWhichFieldToMap(...));

        // It names the link nowhere: the whole send is refused at once, with the one sentence, and no customer is looked at.
        $this->template->update(['variable_mapping' => self::WITHOUT_THE_LINK]);
        $this->offerTheCartsOf($customer)->assertSessionHas('error', translate('this_whatsapp_template_has_no_unsubscribe_link'));
        $this->assertSame([], $this->whatsApp->sent);

        config(['marketing.consent.enabled' => false]);
        $this->offerTheCartsOf($customer);
        $this->assertCount(1, $this->whatsAppMessagesTo($customer), 'while nobody is asked to agree, the template is sent as it always was');
    }

    public function test_the_templates_screen_offers_the_link_and_switches_on_no_offer_without_it(): void
    {
        $this->openTheTemplatesScreen();
        $this->get('/templates-under-test')->assertOk()->assertSee('value="' . MarketingUnsubscribeLink::TEMPLATE_FIELD . '"', false);

        $this->saveTheTemplate(['variable_mapping' => self::WITHOUT_THE_LINK])->assertSessionHas('error', $this->saysWhichFieldToMap(...));
        $this->assertContains(MarketingUnsubscribeLink::TEMPLATE_FIELD, $this->template->refresh()->variable_mapping, 'what was refused is not kept');

        // A draft, a message about an order, and a platform that asks nobody to agree: none of them is an offer that needs a way out.
        $this->assertKept(['variable_mapping' => self::WITHOUT_THE_LINK, 'enabled' => '0']);
        $this->assertKept(['variable_mapping' => self::WITHOUT_THE_LINK, 'event' => 'order_created']);
        $this->assertKept(['variable_mapping' => self::WITHOUT_THE_LINK + ['3' => MarketingUnsubscribeLink::TEMPLATE_FIELD]]);
        config(['marketing.consent.enabled' => false]);
        $this->assertKept(['variable_mapping' => self::WITHOUT_THE_LINK]);
    }

    public function test_the_link_in_the_message_stops_whatsapp_at_that_shop_and_nothing_else(): void
    {
        $customer = $this->aCustomerWhoLivesIn('SA');
        foreach (['SA', 'AE'] as $shop) {
            $this->answersOnTheAccountPage(customer: $customer, shop: $shop, ticked: MarketingConsent::CHANNELS);
        }

        $this->send(self::WHATSAPP, 'AE', $customer);
        [$message] = $this->whatsAppMessagesTo($customer);
        $link = (string) $this->unsubscribeLinkIn($message['content']);
        $this->assertSame($message['bodyParams']['3'], $link);
        $this->assertLessThanOrEqual(self::LONGEST_BODY, mb_strlen($message['content']), 'WhatsApp refuses a longer message');

        $this->get($link)->assertOk();

        $this->offerTheCartsOf($customer);
        $this->assertCount(1, $this->whatsAppMessagesTo($customer), 'the Emirati shop writes no more on WhatsApp');

        foreach ([self::REMINDER, self::REFERRAL] as $onAnotherChannel) {
            $this->send($onAnotherChannel, 'AE', $customer);
            $this->assertSame(1, $this->received(sender: $onAnotherChannel, customer: $customer), "{$onAnotherChannel} is another channel");
        }

        $this->send(self::WHATSAPP, 'SA', $customer);
        $this->assertCount(2, $this->whatsAppMessagesTo($customer), 'the Saudi shop is another shop');
    }

    private function saysWhichFieldToMap(string $reason): bool
    {
        return str_contains($reason, MarketingUnsubscribeLink::TEMPLATE_FIELD);
    }

    public function test_a_shop_that_is_not_linked_opens_the_templates_and_reads_why_there_are_none(): void
    {
        $this->openTheTemplatesScreen();
        $this->app->bind(ChatwootService::class, static fn () => throw new WhatsAppNotSentException('Chatwoot integration is not enabled.'));

        $this->get('/templates-under-test')
            ->assertOk()
            ->assertViewHas('templates', static fn ($templates): bool => $templates->isEmpty());
        $this->assertStringNotContainsString('Chatwoot integration is not enabled.', (string) session('error'));
        $this->assertNotSame('', (string) session('error'));
    }

    /** The screen has no route in this application (EveryControllerIsReachableTest says so), so it is given one here. */
    private function openTheTemplatesScreen(): void
    {
        View::getFinder()->prependLocation(base_path('tests/Support/views'));
        Route::middleware('web')->controller(IntegrationTemplateController::class)->group(static function (): void {
            Route::get('templates-under-test', 'index')->name('admin.integrations.templates.index');
            Route::post('templates-under-test', 'save')->name('admin.integrations.templates.save');
        });
        Route::getRoutes()->refreshNameLookups();
    }

    /** @param array<string, mixed> $form */
    private function saveTheTemplate(array $form): TestResponse
    {
        return $this->post('/templates-under-test', $form + [
            'template_name' => $this->template->template_name, 'template_language' => $this->template->template_language,
            'event' => $this->template->event, 'enabled' => '1',
        ]);
    }

    /** @param array<string, mixed> $form */
    private function assertKept(array $form): void
    {
        $this->saveTheTemplate($form)->assertRedirect()->assertSessionMissing('error');
        $kept = NotificationTemplateMapping::query()->sole();

        $this->assertSame($form['variable_mapping'], $kept->variable_mapping);
        $this->assertSame(($form['enabled'] ?? '1') === '1', (bool) $kept->enabled);
    }
}
