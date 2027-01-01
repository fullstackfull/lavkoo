<?php

namespace App\Services\Payments\Iraq\FastPay;

use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Local\ProviderReply;

/** FastPay answers a refusal with HTTP 200 as well and writes its own `code` in the body, so that one is read. */
final readonly class FastPayReply
{
    private const DONE = 200;

    private const NOT_FOUND = 404;

    private const DECLINED = 422;

    public function __construct(private ProviderReply $reply)
    {
    }

    public function isDone(): bool
    {
        return $this->reply->isGood() && $this->code() === self::DONE && is_array($this->reply->field('data'));
    }

    /** It looked and has nothing under this order. An address that is wrong answers 404 too, and is not this. */
    public function hasNothing(): bool
    {
        return $this->reply->isGood() && $this->code() === self::NOT_FOUND;
    }

    /** It read the request and did not act on it. Any other answer leaves open whether it did. */
    public function isDeclined(): bool
    {
        return $this->reply->isGood() ? $this->code() === self::DECLINED : $this->reply->isTurnedDown();
    }

    public function text(string $name): string
    {
        return $this->reply->text('data.' . $name);
    }

    public function flag(string $name): ?bool
    {
        return $this->reply->flag('data.' . $name);
    }

    /** Whole dinars, null where nothing is said or something that is no such amount. */
    public function dinars(string $name): ?int
    {
        $text = $this->text($name);
        if (preg_match('/^\d{1,15}(\.\d+)?$/D', $text) !== 1) {
            return null;
        }
        try {
            return ExactAmount::of(amount: $text, currency: FastPayConnector::CURRENCY, places: FastPayConnector::PLACES)->units;
        } catch (AmountNotExact) {
            return null;
        }
    }

    public function said(string $call): string
    {
        $code = $this->code();

        return $this->reply->said($call) . ($code === null ? '' : '_code_' . $code);
    }

    private function code(): ?int
    {
        return $this->reply->whole('code');
    }
}
