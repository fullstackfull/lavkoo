<?php

namespace Tests\Support;

use Closure;
use Razorpay\Api\Api;
use Razorpay\Api\Entity;
use Razorpay\Api\Order;
use Razorpay\Api\Payment;
use RuntimeException;
use Throwable;

/**
 * RazorPay's own client with the test at the other end of the line.
 *
 * The client does its own talking, so nothing of Laravel's can fake it. Its payment and its order are the real ones and build their own address and body;
 * what they would send ends here.
 */
final class RazorPayOfTheTest extends Api
{
    /** @var list<array{string, mixed}> the method and the path of every call, and its body, in the order they were made */
    public array $asked = [];

    /** @param array<string, array<string, mixed>|Throwable|Closure|null> $answers by the method and the path of the call; a closure is asked for one */
    public function __construct(public array $answers = [])
    {
        parent::__construct('the-key-id-of-the-test', 'the-key-secret-of-the-test');
    }

    public function __get($name): Entity
    {
        $entity = $name === 'order'
            ? new class extends Order {
                public ?Closure $line = null;

                protected function request($method, $relativeUrl, $data = null, $apiVersion = 'v1'): Entity
                {
                    $this->fill(($this->line)($method, $relativeUrl, $data));

                    return $this;
                }

                protected function getEntityUrl(): string
                {
                    return 'orders/';
                }
            }
            : new class extends Payment {
                public ?Closure $line = null;

                protected function request($method, $relativeUrl, $data = null, $apiVersion = 'v1'): Entity
                {
                    $this->fill(($this->line)($method, $relativeUrl, $data));

                    return $this;
                }

                protected function getEntityUrl(): string
                {
                    return 'payments/';
                }
            };
        $entity->line = $this->answer(...);

        return $entity;
    }

    /** @return list<string> */
    public function calls(): array
    {
        return array_column($this->asked, 0);
    }

    private function answer(string $method, string $path, mixed $body): mixed
    {
        $call = "{$method} {$path}";
        $this->asked[] = [$call, $body];
        if (!array_key_exists($call, $this->answers)) {
            throw new RuntimeException("RazorPay was asked for {$call}, which the test does not answer");
        }

        $answer = $this->answers[$call];
        $answer = $answer instanceof Closure ? $answer($body) : $answer;

        return $answer instanceof Throwable ? throw $answer : $answer;
    }
}
