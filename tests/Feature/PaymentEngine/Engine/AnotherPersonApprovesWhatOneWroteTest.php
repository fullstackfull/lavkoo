<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Models\AuditLog;
use App\Models\LegalEntity;
use App\Models\PaymentCollectionMandate;
use App\Models\PaymentSellerAppointment;
use App\Services\Approvals\AnotherPerson;
use App\Services\Payments\Engine\Sellers\CollectionMandates;
use App\Services\Payments\Engine\Sellers\SellerAppointments;
use Closure;
use DomainException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;

/** The papers of the engine ask for a second person themselves, whatever page or program hands them over, and the rule is written once. */
final class AnotherPersonApprovesWhatOneWroteTest extends PaymentEngineTestCase
{
    private const WRITER = 1;

    private const ANOTHER = 2;

    private const AUDIT_LOG = 'migrations/2026_12_29_100000_create_audit_logs_and_name_the_market_each_line_concerns.php';

    /** @var array<string, LegalEntity> by country */
    private array $companies = [];

    protected function tearDown(): void
    {
        Schema::dropIfExists('audit_logs');
        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function papers(): array
    {
        return ['who sells in a market' => [PaymentSellerAppointment::class], 'who collects for another' => [PaymentCollectionMandate::class]];
    }

    /** @param class-string<PaymentSellerAppointment|PaymentCollectionMandate> $kind */
    #[DataProvider('papers')]
    public function test_the_writer_does_not_approve_and_a_paper_is_decided_once(string $kind): void
    {
        $paper = $this->written(kind: $kind, by: self::WRITER);
        $approve = fn (int $by): Closure => fn () => $this->bookOf(kind: $kind)->approve($kind::query()->findOrFail($paper->id), by: $by);

        $this->assertRefused(AnotherPerson::REFUSED, $approve(self::WRITER));
        self::assertNull($paper->fresh()->approved_at);

        $approve(self::ANOTHER)();
        self::assertSame(self::ANOTHER, (int) $paper->fresh()->approved_by);
        $this->assertRefused('this_paper_was_decided_already', $approve(3));
        self::assertSame(self::ANOTHER, (int) $paper->fresh()->approved_by);
    }

    /** @param class-string<PaymentSellerAppointment|PaymentCollectionMandate> $kind */
    #[DataProvider('papers')]
    public function test_a_paper_nobody_is_known_to_have_written_and_one_that_was_taken_back_are_not_approved(string $kind): void
    {
        $this->assertRefused(AnotherPerson::REFUSED, fn () => $this->bookOf(kind: $kind)->approve($this->written(kind: $kind, by: null), by: self::ANOTHER));

        $paper = $this->written(kind: $kind, by: self::WRITER);
        $this->bookOf(kind: $kind)->revoke($kind::query()->findOrFail($paper->id), by: self::WRITER);
        $this->assertRefused('this_paper_was_decided_already', fn () => $this->bookOf(kind: $kind)->approve($paper, by: self::ANOTHER));
    }

    public function test_the_audit_log_names_the_two_people_of_a_seller(): void
    {
        (require database_path(self::AUDIT_LOG))->up();
        $paper = $this->written(kind: PaymentSellerAppointment::class, by: self::WRITER);
        app(SellerAppointments::class)->approve($paper, by: self::ANOTHER);

        $line = AuditLog::query()->where('action', 'payments.seller_paper_approved')->sole();
        self::assertSame(['written_by' => self::WRITER, 'approved_by' => self::ANOTHER], array_intersect_key((array) $line->after, ['written_by' => 1, 'approved_by' => 1, 'approved_alone' => 1]));
        self::assertSame(1, AuditLog::query()->where('action', 'payments.seller_paper_written')->count());
    }

    public function test_no_service_of_the_payments_writes_the_rule_a_second_time(): void
    {
        $own = collect(File::allFiles(app_path('Services/Payments')))
            ->filter(static fn ($file): bool => preg_match('/(written_by|proposed_by)\s*[!=]==?\s*\$(by|adminId)[^&]*\{/', $file->getContents()) === 1)
            ->map(static fn ($file): string => $file->getRelativePathname())->values()->all();

        self::assertSame([], $own);
    }

    private function bookOf(string $kind): SellerAppointments|CollectionMandates
    {
        return app($kind === PaymentSellerAppointment::class ? SellerAppointments::class : CollectionMandates::class);
    }

    private function written(string $kind, ?int $by): PaymentSellerAppointment|PaymentCollectionMandate
    {
        $seller = $this->companies['SA'] ??= $this->aCompanyIn('SA');
        $on = ['market' => 'SA', 'from' => now()->subDay(), 'until' => null, 'document' => 'Contract 1', 'by' => $by];

        return $kind === PaymentSellerAppointment::class
            ? app(SellerAppointments::class)->write(...['companyId' => $seller->id] + $on)
            : app(CollectionMandates::class)->write(...['accountId' => $this->aMerchant(company: $this->companies['AE'] ??= $this->aCompanyIn('AE'))->id, 'sellingCompanyId' => $seller->id, 'providerConfirmation' => 'Letter 1'] + $on);
    }

    private function assertRefused(string $why, Closure $do): void
    {
        try {
            $do();
        } catch (DomainException $refused) {
            self::assertSame($why, $refused->getMessage());

            return;
        }
        self::fail("It was not refused: $why");
    }
}
