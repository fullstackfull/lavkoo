<?php

namespace App\Services\CustomerMessages\Kinds;

use App\Mail\NewsletterMail;
use App\Models\CustomerMessage;
use App\Models\GroupMessage;
use App\Services\CustomerMessages\MessageDraft;
use App\Services\CustomerMessages\WritesAMessage;
use App\Services\Storefront\StorefrontContext;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\Mail;

/** What the administration wrote to a group, said in its own words. */
final class WordsToAGroup implements WritesAMessage
{
    public function draft(CustomerMessage $message): ?MessageDraft
    {
        $written = $this->writtenFor(message: $message);

        return $written === null || $written->status === GroupMessage::STOPPED ? null : self::draftOf(written: $written);
    }

    public static function draftOf(GroupMessage $written): MessageDraft
    {
        return new MessageDraft(title: $written->title, text: $written->text, link: $written->link ?: route('home'), push: ['type' => 'notification']);
    }

    public function page(CustomerMessage $message): ?string
    {
        return $this->writtenFor(message: $message)?->link ?: route('home');
    }

    public function mail(string $email, MessageDraft $draft, ?string $unsubscribeUrl): void
    {
        Mail::to($email)->send(new NewsletterMail(
            title: $draft->title,
            text: $draft->text,
            unsubscribeUrl: (string) $unsubscribeUrl,
            storefront: StorefrontResolver::fromConfig()->isEnabled() ? StorefrontContext::current()->storefront : null,
            link: $draft->link,
        ));
    }

    private function writtenFor(CustomerMessage $message): ?GroupMessage
    {
        return GroupMessage::query()->find($message->subject_id);
    }
}
