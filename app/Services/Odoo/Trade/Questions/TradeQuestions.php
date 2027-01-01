<?php

namespace App\Services\Odoo\Trade\Questions;

use App\Enums\Odoo\OdooDomain;
use App\Models\Odoo\TradeQuestion;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

/**
 * What waits for a person. One line for each thing asked, however often the record comes again; a line that was decided is asked again only when what was asked has changed.
 */
final class TradeQuestions
{
    /** @param array<string, mixed> $details */
    public function ask(OdooScope $scope, OdooDomain $domain, string $kind, string $reason, ?RemoteRef $remote = null, ?LocalRef $local = null, string $label = '', array $details = []): TradeQuestion
    {
        $fingerprint = self::fingerprint(reason: $reason, details: $details);
        $question = TradeQuestion::firstOrNew($this->key(scope: $scope, kind: $kind, remote: $remote, local: $local));
        $isTheSame = $question->exists && $question->fingerprint === $fingerprint && $question->state !== TradeQuestion::CLOSED;
        $question->fill(['domain' => $domain->value, 'label' => mb_substr($label, 0, 191), 'reason' => $reason, 'details' => $details, 'fingerprint' => $fingerprint]);
        if (!$isTheSame) {
            $question->fill(['state' => TradeQuestion::OPEN, 'decision' => null, 'decided_by' => null, 'decided_at' => null]);
        }
        $question->save();

        return $question;
    }

    /** @return array<string, array{side: string, shop: string|null, odoo: string|null}> what somebody chose for a field, with the two values that were looked at */
    public function sidesChosen(OdooScope $scope, RemoteRef $remote): array
    {
        $question = $this->about(scope: $scope, remote: $remote)->where(['kind' => TradeQuestion::KIND_CONFLICT, 'state' => TradeQuestion::DECIDED])->first();
        $chosen = [];
        foreach ((array) ($question->decision['sides'] ?? []) as $field => $side) {
            $seen = $question->details['fields'][$field] ?? [];
            $chosen[$field] = ['side' => $side, 'shop' => $seen['shop'] ?? null, 'odoo' => $seen['odoo'] ?? null];
        }

        return $chosen;
    }

    /** What was decided about an article that is not tied: `create`, `apart`, or null while nobody said. @param array<string, mixed> $details */
    public function whatToDoWith(OdooScope $scope, ?RemoteRef $remote, ?LocalRef $local, string $reason, array $details): ?string
    {
        $question = TradeQuestion::where($this->key(scope: $scope, kind: TradeQuestion::KIND_TIE, remote: $remote, local: $local))->where('state', TradeQuestion::DECIDED)->first();

        return $question !== null && $question->fingerprint === self::fingerprint(reason: $reason, details: $details) ? ($question->decision['do'] ?? null) : null;
    }

    /** The matter is settled: what was asked about it no longer waits. @param list<string> $kinds */
    public function close(OdooScope $scope, ?RemoteRef $remote, ?LocalRef $local = null, array $kinds = [TradeQuestion::KIND_TIE, TradeQuestion::KIND_CONFLICT, TradeQuestion::KIND_REFUSED]): void
    {
        foreach (array_filter([$remote === null ? null : $this->about(scope: $scope, remote: $remote), $local === null ? null : $this->of(scope: $scope, local: $local)]) as $questions) {
            $questions->whereIn('kind', $kinds)->where('state', '!=', TradeQuestion::CLOSED)->update(['state' => TradeQuestion::CLOSED, 'updated_at' => Date::now()]);
        }
    }

    /** @param array<string, mixed> $details */
    public static function fingerprint(string $reason, array $details): string
    {
        return sha1($reason . json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** @return Builder<TradeQuestion> */
    private function about(OdooScope $scope, RemoteRef $remote): Builder
    {
        return TradeQuestion::where(['scope_id' => $scope->id, 'model' => $remote->model, 'remote_id' => $remote->id]);
    }

    /** @return Builder<TradeQuestion> */
    private function of(OdooScope $scope, LocalRef $local): Builder
    {
        return TradeQuestion::where(['scope_id' => $scope->id, 'remote_id' => 0, 'local_type' => $local->type, 'local_id' => $local->id, 'local_line' => $local->line]);
    }

    /** @return array<string, string|int> what makes a question one; the record of Odoo where there is one, else ours */
    private function key(OdooScope $scope, string $kind, ?RemoteRef $remote, ?LocalRef $local): array
    {
        return [
            'scope_id' => $scope->id, 'kind' => $kind, 'model' => $remote->model ?? '', 'remote_id' => $remote->id ?? 0,
            'local_type' => $remote === null ? ($local->type ?? '') : '', 'local_id' => $remote === null ? ($local->id ?? '') : '', 'local_line' => $remote === null ? ($local->line ?? '') : '',
        ];
    }
}
