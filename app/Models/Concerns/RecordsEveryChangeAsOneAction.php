<?php

namespace App\Models\Concerns;

use App\Models\Builders\AuditedBuilder;
use App\Services\Staff\SensitiveAdminAction;

/**
 * Every change to an audited record leaves a line, whichever way it was written, and an administrator's change and its line are ONE action
 * (G-14, G-15).
 *
 * `App\Services\AuditTrail::SUBJECTS` names the records worth a line -- the promotions, the payment methods, the panel accounts and roles,
 * the settings rows -- and this is what makes the claim true for the models on that list. One trait, because the two halves below have to
 * hold for the SAME set, and a subject added to that list and to nothing else would otherwise be recorded on one of the two paths or on
 * neither. `tests/Feature/Security/AnAdministratorsChangeIsOneActionWithItsLineTest` requires every subject to carry it.
 *
 * ## The line, on both paths
 *
 * `App\Observers\AuditTrailObserver` watches the model events, which is right for a record the application saves one at a time. It is
 * blind to a MASS statement: `Coupon::where('id', $id)->update([...])` instantiates no model, so `updated` never fires -- and that is how
 * the repositories of these models write. `CouponRepository::update()` and `::delete()`, `WithdrawalMethodRepository::update()`,
 * `DealOfTheDayRepository`, `MostDemandedRepository`, `StockClearanceSetupRepository`, `AdminRepository::delete()` and every `delete()`
 * among them are mass statements, so a coupon could be rewritten, switched off or deleted, a withdrawal method switched on, and **a panel
 * account deleted**, with the trail saying nothing at all. {@see AuditedBuilder} is the half that catches those, as the settings models
 * and `AdminRole` already did one at a time; here every subject gets it.
 *
 * ## And the change cannot happen without the line
 *
 * Writing a line is not the same as the line being there to read afterwards. `AuditLogger::record()` swallows a failure on purpose -- a
 * missing note is better than a refund rolled back for want of one -- so a change whose line could not be written went through anyway.
 * Laravel fires `updated` AFTER the row is written and outside any transaction, so the atomicity cannot come from the observer: it comes
 * from here, where the save can still be wrapped. The mass statements are wrapped inside `AuditedBuilder` itself.
 *
 * ## The save is fail-closed only when an ADMINISTRATOR is acting, and that is the point rather than a hedge
 *
 * These models are not written by the panel alone. A coupon is loaded and saved on a customer's own path, and the storefront touches the
 * deals. Refusing a CHECKOUT because the trail could not be written would turn a logging problem into lost sales, and nobody asks "who
 * did this" about a counter the shop moved itself. So the mark is taken only while a panel account is signed in
 * ({@see SensitiveAdminAction::performWhenAnAdministratorIsActing()}), which is exactly when the trail answers for a person's decision.
 * `AuditedBuilder` carries no such condition, because a mass statement over these tables is the panel's own work.
 *
 * While `gcc.staff.sensitive_actions.recorded` is off -- which is how it ships -- nothing here opens a transaction or marks anything: the
 * write runs exactly as it does today and the line is still written.
 */
trait RecordsEveryChangeAsOneAction
{
    /** @param \Illuminate\Database\Query\Builder $query */
    public function newEloquentBuilder($query): AuditedBuilder
    {
        return new AuditedBuilder($query);
    }

    /** @param array<string, mixed> $options */
    public function save(array $options = []): bool
    {
        return app(SensitiveAdminAction::class)->performWhenAnAdministratorIsActing(fn (): bool => parent::save($options));
    }

    public function delete(): ?bool
    {
        return app(SensitiveAdminAction::class)->performWhenAnAdministratorIsActing(fn (): ?bool => parent::delete());
    }
}
