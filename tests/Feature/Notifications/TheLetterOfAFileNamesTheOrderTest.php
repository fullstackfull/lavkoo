<?php

namespace Tests\Feature\Notifications;

use App\Events\DigitalProductDownloadEvent;
use App\Listeners\DigitalProductDownloadListener;
use App\Models\EmailTemplate;
use Tests\Feature\Storefront\OrderNotificationTestCase;

/** The tills hand the sold order to the letter and not its number apart, so a customer was told to open their files with «order # {orderId}». */
class TheLetterOfAFileNamesTheOrderTest extends OrderNotificationTestCase
{
    public function test_the_customer_reads_the_number_they_open_their_files_with(): void
    {
        $this->captureTheEmailsTheMailerRenders();
        EmailTemplate::create([
            'template_name' => 'digital-product-download', 'user_type' => 'customer', 'template_design_name' => 'digital-product-download',
            'title' => 'The files of order {orderId}', 'body' => 'Use your email {emailId} and order # {orderId} below.', 'status' => 1,
        ]);
        $customer = $this->makeCustomer(['app_language' => 'en', 'f_name' => 'Noura', 'l_name' => 'Al Sabah']);
        $order = $this->sellOrderIn(country: 'SA', orderId: self::KW_ORDER, orderColumns: ['customer_id' => $customer->id]);

        app(DigitalProductDownloadListener::class)->handle(new DigitalProductDownloadEvent(email: $customer->email, data: [
            'userName' => 'Noura', 'userType' => 'customer', 'templateName' => 'digital-product-download', 'order' => $order,
            'subject' => 'Download', 'title' => 'Congratulations!', 'emailId' => $customer->email,
        ]));

        $body = $this->bodyOfTheEmailTheMailerSent();
        $this->assertStringContainsString('order # ' . self::KW_ORDER . ' below', $body);
        $this->assertStringContainsString('The files of order ' . self::KW_ORDER, $body);
        $this->assertStringNotContainsString('{orderId}', $body);
    }
}
