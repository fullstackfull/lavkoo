<?php

namespace App\Models;

use App\Models\Concerns\RecordsEveryChangeAsOneAction;
use App\Services\Payments\Engine\Data\ContractTerms;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company's own account at one payment gateway, in one environment (D2-07). One row IN USE for each storefront country, gateway and environment; a
 * payment is stamped with the row it was started against and keeps that stamp when the row is later edited or disabled. When a company goes over to
 * another merchant, that one is given a row of its own, and the row of the merchant it replaced stays for the payments it took.
 *
 * `credentials` and `webhook_secret` hold ciphertext only and are read through App\Services\Payments\GatewayAccountSecrets, which is the one place that
 * decrypts them. They are hidden here as well, so an account that reaches an array, a JSON response or a log carries no ciphertext either.
 *
 * It decides whose merchant account a customer's money goes to, so every change of it leaves an audit line that names the market and, like the platform's
 * own gateway row, never what a credential is (App\Services\AuditTrail).
 */
class PaymentGatewayAccount extends Model
{
    use RecordsEveryChangeAsOneAction;

    protected $table = 'payment_gateway_accounts';

    protected $fillable = [
        'storefront_country',
        'gateway',
        'environment',
        'legal_entity_id',
        'label',
        'webhook_path_token',
        'webhook_events',
        'status',
    ];

    /**
     * Never rendered, never logged, never serialised: the secrets are read only through GatewayAccountSecrets, and what was learned on a connection
     * only through App\Services\MyFatoorah\ConnectionFacts, because it carries a fingerprint made from the key.
     */
    protected $hidden = ['credentials', 'webhook_secret', 'connection_facts'];

    protected $casts = [
        'status' => 'boolean',
        'in_use' => 'boolean',
        'legal_entity_id' => 'integer',
        'agreed_currencies' => 'array',
        'governed_by_assignments' => 'boolean',
        'is_shared_outside' => 'boolean',
        'credentials_version' => 'integer',
        'verified_at' => 'datetime',
        'contract_terms' => 'array',
        'contract_starts_at' => 'datetime',
        'contract_ends_at' => 'datetime',
    ];

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    /**
     * Another merchant has taken this one's place in its country (App\Services\Payments\GatewayAccountWriter): it takes no new payment, and goes on
     * confirming, settling and giving back the ones it took.
     */
    public function isReplaced(): bool
    {
        return $this->canBeKeptBesideAnother() && $this->in_use === null && !$this->isGovernedByAssignments();
    }

    /**
     * It serves the markets its assignments name (App\Services\Payments\Engine), and is nobody's one account of a country. Never so before the migration
     * that adds the column has run.
     */
    public function isGovernedByAssignments(): bool
    {
        return (bool) ($this->getAttributes()['governed_by_assignments'] ?? false);
    }

    /** What its contract names beside its money, which is in `agreed_currencies`. */
    public function contract(): ContractTerms
    {
        return ContractTerms::of($this->contract_terms);
    }

    public function isUnderContractAt(DateTimeInterface $moment): bool
    {
        return ($this->contract_starts_at === null || $this->contract_starts_at <= $moment) && ($this->contract_ends_at === null || $this->contract_ends_at > $moment);
    }

    /** The one account its country takes new payments of this gateway through, as long as no assignment governs it. */
    public function isTheOneOfItsCountry(): bool
    {
        return !$this->isReplaced() && !$this->isGovernedByAssignments();
    }

    /** Is there room to keep what its provider agreed to (App\Services\Payments\GatewayAgreements)? Not before the migration that adds the column has run. */
    public function canHoldAnAgreement(): bool
    {
        return array_key_exists('agreed_currencies', $this->getAttributes());
    }

    /** Can a second account of its country, gateway and environment be stored beside this one? Not before the migration that adds the column has run. */
    public function canBeKeptBesideAnother(): bool
    {
        return array_key_exists('in_use', $this->getAttributes());
    }
}
