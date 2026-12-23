<?php

namespace Tests\Support\Concurrency;

use App\Enums\GatewayMerchant;
use App\Exceptions\GatewayAccountRefusedException;
use App\Services\Payments\GatewayAccountWriter;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * What a worker process does in the races over a gateway account (tests/Feature/Concurrency/OneGatewayAccountIsInUseConcurrencyTest.php): one operator's
 * change, through the one writer.
 *
 * Both processes read the account before either of them writes, which is arranged and not left to the scheduler ({@see Rendezvous}): it is what two
 * operators who opened the page at the same moment have in front of them.
 */
final class GatewayAccountOperations
{
    /**
     * @param array{config: array<string, mixed>, country: string, gateway: string, environment: string, secrets: array<string, string>, replaces: bool} $args
     *
     * @return array{account: int|null, refused: string|null}
     */
    public static function change(array $args, int $index): array
    {
        config($args['config']);
        self::meetTheOtherAfterTheFirstRead(index: $index);

        $writer = app(GatewayAccountWriter::class);
        $which = ['country' => $args['country'], 'gateway' => $args['gateway'], 'environment' => $args['environment']];

        try {
            $account = $args['replaces']
                ? $writer->write(account: $writer->accountOf(...$which), secrets: $args['secrets'], merchant: GatewayMerchant::Another)
                : $writer->open(...$which, secrets: $args['secrets']);
        } catch (GatewayAccountRefusedException $refusal) {
            return ['account' => null, 'refused' => $refusal->getMessage()];
        }

        return ['account' => (int) $account->id, 'refused' => null];
    }

    private static function meetTheOtherAfterTheFirstRead(int $index): void
    {
        $met = false;
        DB::listen(static function (QueryExecuted $query) use (&$met, $index): void {
            if ($met || !str_starts_with($query->sql, 'select * from `payment_gateway_accounts`')) {
                return;
            }

            $met = true;
            Rendezvous::mark("read-{$index}");
            Rendezvous::waitFor('read-' . (1 - $index));
        });
    }
}
