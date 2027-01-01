<?php

namespace App\Services\Odoo\Engine;

use App\Models\Odoo\OdooConnection;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooAnswer;
use App\Services\Accounting\Odoo\OdooClient;
use App\Services\Accounting\Odoo\OdooNotConfigured;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\SalesChannels\Data\ChannelResponse;
use App\Services\SalesChannels\Exceptions\ChannelUnavailableException;
use Closure;

/**
 * The way to one Odoo server. It lets a server that does not answer rest, longer each time, and keeps that apart for each account, so that one that is down holds up no other.
 *
 * The protocol is the one that was found when the server was last looked at. It is never changed because a call failed.
 */
class Line
{
    private const FAILURES_BEFORE_A_REST = 5;

    private const FIRST_REST = 60;

    private const LONGEST_REST = 900;

    /** A success is written down at most this often, so that reading ten thousand records is not ten thousand rows written. */
    private const SECONDS_BETWEEN_NOTES = 60;

    public function __construct(private readonly OdooClient $client)
    {
    }

    /**
     * @param Closure(OdooClient, SalesChannelAccount): OdooAnswer $call
     * @throws OdooStoppedHere when nothing was sent
     */
    public function call(int $accountId, Closure $call): OdooAnswer
    {
        $account = SalesChannelAccount::query()->withoutGlobalScopes()->find($accountId) ?? throw new OdooStoppedHere('connection_unknown');
        $connection = OdooConnection::query()->firstOrCreate(['account_id' => $accountId]);
        if ($connection->rests_until !== null && $connection->rests_until->isFuture()) {
            throw new OdooStoppedHere('connection_rests');
        }

        try {
            $answer = $call($this->client, $account);
        } catch (ChannelUnavailableException $refused) {
            throw new OdooStoppedHere('transport_' . $refused->reason);
        } catch (OdooNotConfigured $refused) {
            throw new OdooStoppedHere($refused->reason);
        }
        $this->note($connection, $answer);

        return $answer;
    }

    public function transportOf(int $accountId): OdooTransport
    {
        $account = SalesChannelAccount::query()->withoutGlobalScopes()->find($accountId);

        return $account === null ? OdooTransport::Unknown : $this->client->transportOf($account);
    }

    /** What an answer that is no result says, as a stable code. */
    public static function reasonOf(OdooAnswer $answer): string
    {
        if ($answer->isRehearsal()) {
            return 'rehearsal';
        }
        if (!$answer->isRefusal()) {
            return match ($answer->response->kind) {
                ChannelResponse::AUTH_ERROR => 'odoo_refused_the_key',
                ChannelResponse::RATE_LIMITED => 'odoo_asks_for_a_pause',
                ChannelResponse::NOT_SENT => 'odoo_could_not_be_reached',
                default => $answer->state === OdooAnswer::UNREADABLE ? 'odoo_answer_could_not_be_read' : 'odoo_answer_was_lost',
            };
        }
        $words = $answer->fault?->faultString ?? '';

        return match (true) {
            $answer->response->status === 401 || str_contains($words, 'AccessDenied') => 'odoo_refused_the_key',
            $answer->fault?->faultCode === 4 || str_contains($words, 'AccessError') => 'odoo_refused_the_right',
            self::saysThereIsNone($words) => 'odoo_has_no_such_model',
            $answer->fault?->faultCode === 2 || preg_match('/UserError|ValidationError|MissingError|UnprocessableEntity/', $words) === 1 => 'odoo_refused_the_values',
            default => 'odoo_refused',
        };
    }

    private static function saysThereIsNone(string $words): bool
    {
        return preg_match("/the model '?[\\w.]+'? does not exist|Object [\\w.]+ doesn't exist|KeyError: '[a-z_]+(\\.[a-z_]+)+'/i", $words) === 1;
    }

    private function note(OdooConnection $connection, OdooAnswer $answer): void
    {
        // An answer of Odoo, a refusal among them, says that the server is there.
        if ($answer->ok() || $answer->isRefusal()) {
            if ($connection->failures > 0 || $connection->last_success_at === null || $connection->last_success_at->diffInSeconds(now()) >= self::SECONDS_BETWEEN_NOTES) {
                $connection->update(['failures' => 0, 'rests_until' => null, 'last_success_at' => now()]);
            }

            return;
        }
        if ($answer->isRehearsal()) {
            return;
        }
        $failures = $connection->failures + 1;
        $connection->update([
            'failures' => $failures,
            'last_failure_at' => now(),
            'last_failure' => self::reasonOf($answer),
            'rests_until' => $failures < self::FAILURES_BEFORE_A_REST ? null
                : now()->addSeconds(min(self::LONGEST_REST, self::FIRST_REST * 2 ** min(10, $failures - self::FAILURES_BEFORE_A_REST)) + random_int(0, 15)),
        ]);
    }
}
