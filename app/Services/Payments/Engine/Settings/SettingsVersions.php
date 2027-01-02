<?php

namespace App\Services\Payments\Engine\Settings;

use App\Exceptions\PaymentSettingsRefusedException;
use App\Exceptions\StalePaymentSettingsException;
use App\Models\PaymentSettingsVersion;
use App\Services\Payments\Engine\Routing\GovernedMarkets;
use DomainException;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The settings payments are chosen by, in versions (docs/payments/PROGRAM.md, rule 10): drafted, compared, published, kept, gone back to.
 *
 * Nobody writes over what they did not see. A draft says which save of it is changed, and a version is published only on the one it was drawn up from; the
 * number is unique in the database, so of two people who publish at one moment one is told. What is published is in force for the next question anybody
 * asks, in every process, because nothing of it is remembered.
 */
#[Singleton]
final class SettingsVersions
{
    public function __construct(
        private readonly SettingsInForce $inForce,
        private readonly SettingsDocument $documents,
        private readonly ChecksSettings $checks,
        private readonly GovernedMarkets $governed,
    ) {
    }

    /** A draft of what is in force now. @param array<string, mixed>|null $document what to write into it at once */
    public function draft(?int $by, ?array $document = null): PaymentSettingsVersion
    {
        return PaymentSettingsVersion::query()->create([
            'state' => PaymentSettingsVersion::DRAFT,
            'based_on' => $this->inForce->number(),
            'revision' => 1,
            'document' => $document === null ? $this->documents->inForce() : $this->sound(document: $document),
            'written_by' => $by,
        ]);
    }

    /**
     * @param array<string, mixed> $document
     * @param int $revision the save of the draft that the person had before them
     * @throws StalePaymentSettingsException where another save came between
     * @throws PaymentSettingsRefusedException where it could not be settings
     */
    public function save(PaymentSettingsVersion $draft, array $document, int $revision, ?int $by): PaymentSettingsVersion
    {
        $document = $this->sound(document: $document);

        return DB::transaction(function () use ($draft, $document, $revision, $by): PaymentSettingsVersion {
            $stored = $this->open(draft: $draft);
            if ($stored->revision !== $revision) {
                throw new StalePaymentSettingsException(number: $stored->revision, since: SettingsDifference::between(before: $document, after: $stored->document));
            }
            $stored->update(['document' => $document, 'revision' => $revision + 1, 'written_by' => $by]);

            return $stored;
        });
    }

    /** @return list<array{part: string, kind: string, row: array<string, mixed>, columns: array<string, array{mixed, mixed}>}> */
    public function difference(PaymentSettingsVersion $version): array
    {
        return SettingsDifference::between(before: $this->documents->inForce(), after: $version->document);
    }

    /** @return list<SettingsProblem> as it stands now: an account may have changed since the draft was saved */
    public function problems(PaymentSettingsVersion $version): array
    {
        return $this->checks->problems(document: $version->document);
    }

    /**
     * The gateways this version would assign in a market where they still run the way they ran before. Publishing changes nothing for them: they are moved by
     * a person ({@see \App\Services\Payments\Engine\Move\MovesAGateway}), and until then their customers pay as they did.
     *
     * @return list<array{gateway: string, market: string}>
     */
    public function waitToBeMoved(PaymentSettingsVersion $version): array
    {
        return collect($version->document['assignments'])
            ->filter(fn (array $row): bool => $row['is_on'] && !$this->governed->governs(gateway: $row['gateway'], market: $row['market']))
            ->map(static fn (array $row): array => ['gateway' => $row['gateway'], 'market' => $row['market']])
            ->unique()->values()->all();
    }

    /**
     * @throws StalePaymentSettingsException where another version was published since the draft was drawn up
     * @throws PaymentSettingsRefusedException
     */
    public function publish(PaymentSettingsVersion $draft, ?int $by, ?string $note = null): PaymentSettingsVersion
    {
        try {
            return DB::transaction(function () use ($draft, $by, $note): PaymentSettingsVersion {
                $stored = $this->open(draft: $draft);
                $this->refuseWhatIsStale(basedOn: $stored->based_on);
                $document = $this->sound(document: $stored->document);
                $stored->update([
                    'state' => PaymentSettingsVersion::PUBLISHED, 'number' => $stored->based_on + 1, 'document' => $document, 'published_by' => $by,
                    'published_at' => now(), 'note' => $note ?? $stored->note,
                ]);
                $this->documents->putInForce(document: $document);

                return $stored;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            $this->refuseWhatIsStale(basedOn: $draft->based_on);

            throw new StalePaymentSettingsException(number: $this->inForce->number(), since: []);
        }
    }

    /** An earlier version again, as a new one. What it says is checked as if it were written today. */
    public function backTo(PaymentSettingsVersion $version, ?int $by): PaymentSettingsVersion
    {
        if ($version->state !== PaymentSettingsVersion::PUBLISHED) {
            throw new DomainException('only_a_published_version_can_be_gone_back_to');
        }

        return DB::transaction(function () use ($version, $by): PaymentSettingsVersion {
            $draft = $this->draft(by: $by, document: ['ways' => [], 'places' => [], ...$version->document]);
            $draft->update(['back_to' => $version->number]);

            return $this->publish(draft: $draft, by: $by);
        });
    }

    public function discard(PaymentSettingsVersion $draft): void
    {
        DB::transaction(fn () => $this->open(draft: $draft)->update(['state' => PaymentSettingsVersion::DISCARDED]));
    }

    /** @return Collection<int, PaymentSettingsVersion> the newest first */
    public function history(int $limit = 50): Collection
    {
        return PaymentSettingsVersion::query()->where('state', PaymentSettingsVersion::PUBLISHED)->orderByDesc('number')->limit($limit)->get();
    }

    private function open(PaymentSettingsVersion $draft): PaymentSettingsVersion
    {
        $stored = PaymentSettingsVersion::query()->lockForUpdate()->findOrFail($draft->id);
        if ($stored->state !== PaymentSettingsVersion::DRAFT) {
            throw new DomainException('this_draft_was_published_or_thrown_away');
        }

        return $stored;
    }

    private function refuseWhatIsStale(int $basedOn): void
    {
        $number = (int) PaymentSettingsVersion::query()->lockForUpdate()->max('number');
        if ($number === $basedOn) {
            return;
        }
        $seen = PaymentSettingsVersion::query()->where('number', $basedOn)->first()?->document;

        throw new StalePaymentSettingsException(
            number: $number,
            since: SettingsDifference::between(before: $seen ?? [], after: $this->documents->inForce()),
        );
    }

    /** @param array<string, mixed> $document @return array{accounts: list<array<string, mixed>>, assignments: list<array<string, mixed>>, offers: list<array<string, mixed>>} */
    private function sound(array $document): array
    {
        $written = $this->documents->written(document: $document);
        $problems = $this->checks->problems(document: $written);
        if ($problems !== []) {
            throw new PaymentSettingsRefusedException(problems: $problems);
        }

        return $written;
    }
}
