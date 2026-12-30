<?php

namespace Tests\Unit\Architecture;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * An order is paid when its money is confirmed, and delivered after that. So nothing sets `payment_status` to paid or `order_status` to delivered
 * without somebody having decided who confirmed the money: a place that does it is either behind the one rule
 * ({@see \App\Services\Payments\WhoConfirmsAPayment}, {@see \App\Services\Payments\WhenADeliveryNeedsItsMoneyFirst}) or stands in
 * `tests/Fixtures/orders/who-writes-paid-or-delivered.php` with the reason it does not have to be.
 *
 * A place that only names the two columns, in an answer or in a question to the database, is on the list as well where the shape of the line
 * does not tell the two apart: it is cheaper to say "this one only reads" once than to overlook a writer.
 */
class EveryWriterOfAPaidOrDeliveredOrderIsKnownTest extends TestCase
{
    private const WHERE = ['app', 'Modules', 'routes', 'database/migrations', 'database/seeders'];

    private const COLUMNS = ['payment_status' => 'paid', 'order_status' => 'delivered'];

    /** The shapes that can only ask. */
    private const A_QUESTION = '/where(In|Not|NotIn)?\(|Where\(|filterWhereIn|filters:|whereIn:|Rule::|required\|/';

    /** What makes the move for the caller, given the status as an argument. */
    private const A_MOVE = '/(?:->|::)(claimOrderStatus|claimAMoveThatPays|claimAndPay)\(/';

    public function test_every_place_that_can_write_a_paid_or_a_delivered_order_is_listed_with_who_confirmed_the_money(): void
    {
        $listed = array_merge(...array_values(require base_path('tests/Fixtures/orders/who-writes-paid-or-delivered.php')));
        $found = $this->places();
        ksort($listed);
        ksort($found);

        $this->assertSame(
            $listed,
            $found,
            'A place that can write a paid or a delivered order is new, has moved or is gone. Lead a new one through WhoConfirmsAPayment, or list it with the reason its money is confirmed.',
        );
    }

    public function test_the_shapes_a_write_can_have_are_seen(): void
    {
        foreach ([
            "Order::where('id', 1)->update(['payment_status' => 'paid']);",
            "DB::table('orders')->where('id', 1)->update([\"order_status\" => 'delivered']);",
            "\$order->payment_status = 'paid';",
            "\$order['order_status'] = \$asked;",
            "'payment_status' => \$request['payment_status'],",
            "DB::update('update orders set payment_status = ? where id = ?', ['paid', 1]);",
            "\$this->claims->claimOrderStatus(orderId: 1, status: \$status);",
        ] as $line) {
            $this->assertTrue($this->canWrite($line), $line);
        }

        foreach (["'payment_status' => 'unpaid',", "if (\$order->payment_status === 'paid') {", "Order::where(['order_status' => 'delivered'])->count();"] as $line) {
            $this->assertFalse($this->canWrite($line), $line);
        }
    }

    /** @return array<string, int> "file::function" => how many of its lines can write one */
    private function places(): array
    {
        $places = [];

        foreach (self::WHERE as $directory) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($directory), FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() !== 'php' || str_ends_with($file->getFilename(), '.blade.php')) {
                    continue;
                }

                $function = '-';
                foreach (file($file->getPathname()) as $line) {
                    $function = preg_match('/function\s+(\w+)\s*\(/', $line, $named) === 1 ? $named[1] : $function;

                    if (preg_match('#^\s*(//|/?\*)#', $line) !== 1 && $this->canWrite($line)) {
                        $place = substr($file->getPathname(), strlen(base_path()) + 1) . '::' . $function;
                        $places[$place] = ($places[$place] ?? 0) + 1;
                    }
                }
            }
        }

        return $places;
    }

    private function canWrite(string $line): bool
    {
        if (preg_match(self::A_MOVE, $line) === 1) {
            return true;
        }

        foreach (self::COLUMNS as $column => $word) {
            if (preg_match("/->{$column}\s*=(?![=>])|\bset\b.*\b{$column}\s*=/i", $line) === 1) {
                return true;
            }
            preg_match_all("/['\"]{$column}['\"]\s*\]?\s*(?:=>|=(?![=>]))\s*([^,\)\]]*)/", $line, $values);
            $isAnUpdate = str_contains($line, 'update');
            foreach ($values[1] as $value) {
                $isAnotherWord = preg_match("/^['\"](\w*)['\"]$/", trim($value), $literal) === 1 && $literal[1] !== $word;
                if (!$isAnotherWord && ($isAnUpdate || preg_match(self::A_QUESTION, $line) !== 1)) {
                    return true;
                }
            }
        }

        return false;
    }
}
