<?php

namespace App\Exceptions;

use App\Models\PlatformAdminDevice;
use App\Services\PlatformAdmin\PlatformAdminContract;
use App\Services\PlatformAdmin\PlatformAdminResponses;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A request of the platform admin API that cannot be served as asked. It renders itself as the API's error body, and it is not reported:
 * a refused request is the API working, not a fault to page somebody about.
 */
class PlatformAdminApiException extends RuntimeException implements ShouldntReport
{
    /** @param array<string, mixed> $extra */
    private function __construct(private readonly string $errorCode, string $message, private readonly int $status, private readonly array $extra = [])
    {
        parent::__construct($message);
    }

    public static function sessionNotFound(): self
    {
        return new self(errorCode: 'session_not_found', message: 'No such session.', status: 404);
    }

    /** @param list<string> $valid the values the market parameter takes */
    public static function invalidMarket(array $valid): self
    {
        return new self(errorCode: 'invalid_market', message: 'The market must be all or the code of a market.', status: 422, extra: ['valid' => $valid]);
    }

    public static function capabilityNotAllowed(string $capability): self
    {
        return new self(errorCode: 'capability_not_allowed', message: 'This account may not use that part of the API.', status: 403, extra: ['capability' => $capability]);
    }

    public static function marketNotAllowed(): self
    {
        return new self(errorCode: 'market_not_allowed', message: 'This account may not see that market.', status: 403);
    }

    /**
     * The grant is good and holds the capability, and its LEVEL is not the class the action belongs to (`platform_admin_level`).
     *
     * The answer names the level asked for and the level held, because a shell that knows both can tell the operator which of the two
     * sentences is true -- "this account monitors, it does not act" or "this row is at a level this build does not implement" -- and a
     * shell told only "refused" would have to guess.
     */
    public static function levelNotAllowed(int $asked, int $held): self
    {
        return new self(
            errorCode: 'level_not_allowed',
            message: 'This account is not at the level that action belongs to.',
            status: 403,
            extra: ['level_required' => $asked, 'level_held' => $held],
        );
    }

    /**
     * A field of the body is not what the action needs (GCC-20 level 2, {@see \App\Services\PlatformAdmin\PlatformAdminBody}).
     *
     * The answer names the field and what was expected of it, and never what was sent: echoing a value back is how an error body comes to carry what a
     * caller put in it, and this API's answers are read by a phone that renders them.
     *
     * @param array<string, mixed> $extra
     */
    public static function invalidField(string $field, string $expected, array $extra = []): self
    {
        return new self(
            errorCode: 'invalid_field',
            message: 'A field of this request is not what the action needs.',
            status: 422,
            extra: ['field' => $field, 'expected' => $expected] + $extra,
        );
    }

    /**
     * The migration that gives a support issue a market and an assignee has not run on this host (L2-1).
     *
     * 503 and not 500, the same answer the API's own gate gives before its tables exist: the code of an action may be deployed before the migration
     * that it needs, and a part of the API that cannot answer yet says so rather than narrowing by a column that is not there.
     */
    public static function supportIssuesNotMigrated(): self
    {
        return new self(
            errorCode: 'support_issues_not_migrated',
            message: 'Support issues do not yet record the market they were raised in on this installation.',
            status: 503,
        );
    }

    /** The support issue a request named is in no market this operator may see, or is not there at all (L2-1). */
    public static function supportIssueNotFound(): self
    {
        return new self(errorCode: 'support_issue_not_found', message: 'No such support issue.', status: 404);
    }

    /**
     * The employee a request would assign an issue to cannot take it: no such employee, or an account that is switched off (L2-1).
     *
     * One message for both, because the two are the same answer to the operator -- this person cannot take work -- and telling a caller which of them
     * it is would let an unassigned list of employee ids be sorted into "exists" and "does not" from a phone.
     */
    public static function assigneeNotAvailable(): self
    {
        return new self(errorCode: 'assignee_not_available', message: 'That employee cannot be given work.', status: 422);
    }

    /** The product a request named is not there at all (L2-2). */
    public static function productNotFound(): self
    {
        return new self(errorCode: 'product_not_found', message: 'No such product.', status: 404);
    }

    /**
     * The product is not a seller's, or its seller is no longer a shop, so there is nobody to ask (L2-2).
     *
     * One message for all of it, because the answer to the operator is the same -- nobody can be asked about this product -- and telling a caller which
     * of the three it is would let the state of a particular shop be read off a phone.
     */
    public static function productHasNoSeller(): self
    {
        return new self(errorCode: 'product_has_no_seller', message: 'That product has no seller to ask.', status: 422);
    }

    /**
     * A stock review of that product is already open, and one is as many as may be (L2-2).
     *
     * 409 and not 429: nothing is throttled and no waiting will change it. The ask stands until somebody closes it, and asking again over the top of it
     * would be the platform writing to a seller twice about one shelf.
     */
    public static function stockReviewAlreadyOpen(): self
    {
        return new self(errorCode: 'stock_review_already_open', message: 'A stock review of that product is already open.', status: 409);
    }

    /** The migration that holds the stock reviews has not run on this host (L2-2). */
    public static function stockReviewsNotMigrated(): self
    {
        return new self(
            errorCode: 'stock_reviews_not_migrated',
            message: 'Stock reviews are not yet recorded on this installation.',
            status: 503,
        );
    }

    /**
     * No alert of that id is being shown to this operator right now (L2-3).
     *
     * ONE answer for four different situations, deliberately: an id that was never an alert, an alert of a market this operator may not see, a health
     * alert asked for by somebody who does not hold `health`, and a condition that was raised and has since cleared. Saying which would answer, to a
     * caller who may guess an id, whether a market they cannot see has a legal problem -- and an id is a sha1 of a code and a country, so guessing one
     * is a moment's work. The alerts endpoint is where an operator learns which alerts exist for them.
     */
    public static function alertNotFound(): self
    {
        return new self(errorCode: 'alert_not_found', message: 'That alert is not among the ones raised for you right now.', status: 404);
    }

    /** The migration that holds the alert acknowledgements has not run on this host (L2-3). */
    public static function alertAcknowledgementsNotMigrated(): self
    {
        return new self(
            errorCode: 'alert_acknowledgements_not_migrated',
            message: 'Alert acknowledgements are not yet recorded on this installation.',
            status: 503,
        );
    }

    /** The migration that holds the market notes has not run on this host (L2-4). */
    public static function marketNotesNotMigrated(): self
    {
        return new self(
            errorCode: 'market_notes_not_migrated',
            message: 'Market notes are not yet recorded on this installation.',
            status: 503,
        );
    }

    /** The migration that holds the per-market operational settings has not run on this host (L2-5). */
    public static function marketSettingsNotMigrated(): self
    {
        return new self(
            errorCode: 'market_settings_not_migrated',
            message: 'Market operational settings are not yet recorded on this installation.',
            status: 503,
        );
    }

    /** The migration that holds the platform's decisions about a shop's delegated tasks has not run on this host (L2-6). */
    public static function sellerTaskApprovalsNotMigrated(): self
    {
        return new self(
            errorCode: 'seller_task_approvals_not_migrated',
            message: 'Decisions about a shop\'s delegated tasks are not yet recorded on this installation.',
            status: 503,
        );
    }

    /**
     * No shop of this market answers to that id, so there is nothing of this market to decide about (L2-6).
     *
     * One message for all of it -- the account does not exist, it is not a shop, it is no longer approved, or it sells in another market -- because the
     * answer to the operator is the same and because which of the four it is must not be readable off a phone: a 404 that said "this shop exists but
     * sells elsewhere" would let somebody enumerate another market's shops through an id they may not see.
     */
    public static function shopNotInMarket(string $market): self
    {
        return new self(
            errorCode: 'shop_not_in_market',
            message: 'No shop of ' . $market . ' answers to that id.',
            status: 404,
        );
    }

    /** The employee is restricted to markets that do not include the issue's, so the issue is not theirs to take (L2-1). */
    public static function assigneeNotInMarket(string $market): self
    {
        return new self(
            errorCode: 'assignee_not_in_market',
            message: "That employee does not work in that market.",
            status: 422,
            extra: ['market' => $market],
        );
    }

    /** @param list<string> $valid */
    public static function invalidSeverity(array $valid): self
    {
        return new self(errorCode: 'invalid_severity', message: 'The severity must be info, warning or critical.', status: 422, extra: ['valid' => $valid]);
    }

    /** The session holds a good token and has not proved the second factor again within the minutes an export asks for (L-15). */
    public static function stepUpRequired(int $withinMinutes): self
    {
        return new self(
            errorCode: 'step_up_required',
            message: 'This action needs the second factor proved again.',
            status: 403,
            extra: ['within_minutes' => $withinMinutes],
        );
    }

    /**
     * A market's list was asked for one company and the value is not one of the companies that market's orders name (L-13).
     *
     * The valid ids are the ones the list itself holds orders of, over the window that was asked for, and not the one company the registry records
     * for the country: a market shows the figures of two companies only because an order of it names another country's company, so the registry
     * would answer one value where the figures under it show two.
     *
     * @param list<int> $valid
     */
    public static function invalidLegalEntity(array $valid): self
    {
        return new self(
            errorCode: 'invalid_legal_entity',
            message: 'The legal entity must be the id of a company this market\'s orders were sold by.',
            status: 422,
            extra: ['valid' => $valid],
        );
    }

    /**
     * A market's orders cannot be divided by the company that sold them on an installation where an order records no company (the legal entity
     * migration has not run). The list itself is still answered -- this refuses only the narrowing, which would otherwise look as though every
     * order of the market had been sold by the company asked for.
     */
    public static function orderLegalEntityNotRecorded(): self
    {
        return new self(
            errorCode: 'order_legal_entity_not_recorded',
            message: 'Orders do not record which company sold them on this installation, so there is nothing to divide by company.',
            status: 409,
        );
    }

    /** An export of a market's orders cannot be made on an installation where an order records no market (the GCC-05 migration has not run). */
    public static function orderMarketNotRecorded(): self
    {
        return new self(
            errorCode: 'order_market_not_recorded',
            message: 'Orders do not record which market they were sold in on this installation, so there is nothing to export by market.',
            status: 409,
        );
    }

    /**
     * Every market at once was asked for where the answer is of ONE: an export, whose file is one market's rows so that what left the platform is a
     * recorded fact; a report, whose money must never be added across two currencies; and a market's orders as a list (L-13).
     *
     * The message names none of the three, because it is read by whoever asked, for whichever of them they asked: it said "an export" while two other
     * routes already answered it, which told a reader asking for a report about a feature they had not used.
     */
    public static function oneMarketOnly(): self
    {
        return new self(errorCode: 'one_market_only', message: 'This answer is of one market. Name it with the market parameter.', status: 422);
    }

    public static function invalidDevicePlatform(): self
    {
        return new self(
            errorCode: 'invalid_device_platform',
            message: 'The platform must be android or ios.',
            status: 422,
            extra: ['valid' => PlatformAdminDevice::PLATFORMS],
        );
    }

    public static function invalidPushToken(): self
    {
        return new self(errorCode: 'invalid_push_token', message: 'The push token is missing or is not one.', status: 422);
    }

    public static function deviceNotFound(): self
    {
        return new self(errorCode: 'device_not_found', message: 'No such device of this session.', status: 404);
    }

    /**
     * The shell is older than the oldest contract level this server answers. The body carries BOTH numbers, because this refusal has to be enough
     * on its own: it can come back from the sign-in, where there is no session yet and so no `GET /me` to read the floor from, and a shell that is
     * only told "no" cannot tell an operator why or what to do about it.
     */
    public static function contractTooOld(int $claimed, int $minSupported): self
    {
        return new self(
            errorCode: 'contract_too_old',
            message: 'This build of the platform admin shell is too old for this server. Update the app.',
            status: 426,
            extra: ['contract' => ['claimed' => $claimed, 'version' => PlatformAdminContract::VERSION, 'min_supported' => $minSupported]],
        );
    }

    public static function invalidWindow(string $message): self
    {
        return new self(errorCode: 'invalid_window', message: $message, status: 422);
    }

    /** What was named is not there: not at all, or not in this market. The two read the same, so that one market's ids are not told to the other. */
    public static function notFound(string $what): self
    {
        return new self(errorCode: "{$what}_not_found", message: 'What this names is not there, or is not of this market.', status: 404);
    }

    /** The grant holds the capability and the employee's own role in the panel does not hold the module: the phone never does what the panel would refuse. */
    public static function panelPermissionMissing(string $module): self
    {
        return new self(errorCode: 'panel_permission_missing', message: 'Your role in the admin panel does not hold this part of the panel in this market.', status: 403, extra: ['module' => $module]);
    }

    /** The panel's own rule refused it, or it is done on the web and not here. `reason` is a word of this API or the panel's own sentence, never a guess. */
    public static function notPossible(string $reason, array $extra = []): self
    {
        return new self(errorCode: 'not_possible', message: 'This cannot be done now, or cannot be done from here.', status: 409, extra: ['reason' => $reason] + $extra);
    }

    /** The expense a request named is of no company this employee works for, is not theirs to see, or is not there at all. */
    public static function expenseNotFound(): self
    {
        return new self(errorCode: 'expense_not_found', message: 'No such expense.', status: 404);
    }

    /** Somebody else changed the draft after this phone read it. Nothing was written; `stamp` is the draft as it stands. */
    public static function themeDraftChanged(string $stamp): self
    {
        return new self(errorCode: 'theme_draft_changed', message: 'Somebody else changed this draft after you opened it. Read it again.', status: 409, extra: ['stamp' => $stamp]);
    }

    /**
     * What a person was shown and confirmed is not what stands any more: a price, a stock or a published version somebody else changed meanwhile, or an
     * order that took units. Nothing was written; `current` is what stands, in the shape it was read in.
     */
    public static function changedMeanwhile(string $what, mixed $current): self
    {
        return new self(errorCode: "{$what}_changed", message: 'This changed after you opened it. Look at what stands now and decide again.', status: 409, extra: ['current' => $current]);
    }

    /** @param array<string, list<string>> $errors what the panel's own validation says, by field */
    public static function invalidBody(array $errors): self
    {
        return new self(errorCode: 'invalid_body', message: 'Some fields are missing or are not allowed.', status: 422, extra: ['fields' => $errors]);
    }

    public function render(): JsonResponse
    {
        return PlatformAdminResponses::error(code: $this->errorCode, message: $this->getMessage(), status: $this->status, extra: $this->extra);
    }
}
