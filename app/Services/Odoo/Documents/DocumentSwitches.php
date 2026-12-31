<?php

namespace App\Services\Odoo\Documents;

use App\Models\BusinessSetting;
use App\Services\AuditLogger;
use App\Services\Odoo\Data\OdooScope;
use Illuminate\Support\Facades\DB;

/** What of the documents is on, for each scope by itself. Nothing is on until somebody opens it, and opening one opens no other. */
class DocumentSwitches
{
    public const DRAFT_INVOICE = 'draft_invoice';
    public const POST_INVOICE = 'post_invoice';
    public const DRAFT_CREDIT_NOTE = 'draft_credit_note';
    public const POST_CREDIT_NOTE = 'post_credit_note';
    public const REGISTER_PAYMENT = 'register_payment';
    public const REGISTER_REFUND = 'register_refund';
    public const WALLET = 'wallet';
    public const TILL_SESSIONS = 'till_sessions';
    public const SELLER_DUES = 'seller_dues';
    public const CREATOR_DUES = 'creator_dues';
    public const READ_BACK = 'read_back';
    public const SHOW_PAPER = 'show_paper';

    public const ALL = [
        self::DRAFT_INVOICE, self::POST_INVOICE, self::DRAFT_CREDIT_NOTE, self::POST_CREDIT_NOTE, self::REGISTER_PAYMENT, self::REGISTER_REFUND,
        self::WALLET, self::TILL_SESSIONS, self::SELLER_DUES, self::CREATOR_DUES, self::READ_BACK, self::SHOW_PAPER,
    ];

    private const SETTING = 'odoo_document_switches';

    public function __construct(private readonly AuditLogger $audit)
    {
    }

    public function isOn(string $ability, OdooScope $scope): bool
    {
        return in_array($ability, $this->of(scope: $scope), true);
    }

    /** @return list<string> */
    public function of(OdooScope $scope): array
    {
        return $this->all()[$scope->id] ?? [];
    }

    public function set(string $ability, OdooScope $scope, bool $isOn): void
    {
        if (!in_array($ability, self::ALL, true)) {
            return;
        }

        DB::transaction(function () use ($ability, $scope, $isOn): void {
            $before = json_decode((string) BusinessSetting::query()->where('type', self::SETTING)->lockForUpdate()->value('value'), associative: true) ?: [];
            $others = array_values(array_diff($before[$scope->id] ?? [], [$ability]));
            $after = array_filter([$scope->id => $isOn ? [...$others, $ability] : $others] + $before);

            BusinessSetting::query()->updateOrInsert(['type' => self::SETTING], ['value' => json_encode((object) $after), 'updated_at' => now()]);
            $this->audit->recordOrFail(
                action: 'odoo.documents.switch',
                subject: ['type' => 'odoo_scope', 'id' => (string) $scope->id],
                before: ['on' => $before[$scope->id] ?? []],
                after: ['on' => $after[$scope->id] ?? []],
                country: $scope->storefrontCountry === '' ? null : $scope->storefrontCountry,
            );
        });

        clearWebConfigCacheKeys();
    }

    /** @return array<int, list<string>> */
    private function all(): array
    {
        $kept = getWebConfig(name: self::SETTING);

        return is_array($kept) ? $kept : [];
    }
}
