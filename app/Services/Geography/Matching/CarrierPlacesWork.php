<?php

namespace App\Services\Geography\Matching;

use App\Enums\Geography\ListReading;
use App\Models\CarrierPlaceScope;
use App\Models\ProviderCitySyncRun;
use App\Services\AuditLogger;
use Illuminate\Support\Collection;

/** One scope from its list to its questions: read, look at the links that stand, link what is certain from the top down, and ask about the rest that is needed. */
final readonly class CarrierPlacesWork
{
    public function __construct(
        private CarrierPlacesSwitch $switch,
        private CarrierScopes $scopes,
        private CarrierListReader $reader,
        private LinkChecks $checks,
        private AutomaticLinks $links,
        private PlaceQuestions $questions,
        private AuditLogger $audit,
    ) {
    }

    /** @return Collection<int, CarrierPlaceScope> the ones whose list should be read again by now */
    public function due(): Collection
    {
        return !$this->switch->isOn() ? collect() : CarrierPlaceScope::query()->on()
            ->where('next_read_at', '<=', now())
            ->orderBy('next_read_at')->get();
    }

    /** @return Collection<int, CarrierPlaceScope> the ones whose needed places were not looked at for a while: orders come in between two readings */
    public function toLookAt(): Collection
    {
        return !$this->switch->isOn() ? collect() : CarrierPlaceScope::query()->on()
            ->where(static fn ($query) => $query->whereNull('looked_at')->orWhere('looked_at', '<=', now()->subMinutes((int) config('carrier_places.minutes_between_looks'))))
            ->orderBy('id')->get();
    }

    /** Asks no carrier. Links only while the last reading was whole, and asks about what is needed since. @return int how many questions stand open */
    public function lookAgain(CarrierPlaceScope $scope): int
    {
        if (!$this->switch->isOn() || !$scope->is_on || !$this->isTheAccountItWas($scope)) {
            return 0;
        }
        $run = $this->reader->runsOf($scope)->where('verdict', '<>', ListReading::Reading->value)->latest('id')->first();
        if ($run?->verdict === ListReading::Whole->value) {
            $this->link(scope: $scope, run: $run);
        }

        return $this->asked($scope);
    }

    /** Null where there is nothing to read, or somebody else reads it at this moment. */
    public function goOn(CarrierPlaceScope $scope): ?ProviderCitySyncRun
    {
        if (!$this->switch->isOn() || !$scope->is_on || !$this->isTheAccountItWas($scope)) {
            return null;
        }

        $run = $this->reader->read($scope);
        if ($run === null || $run->verdict === ListReading::Reading->value) {
            return $run;
        }

        if ($run->verdict === ListReading::Whole->value) {
            $this->checks->afterAWholeReading($scope);
            $this->link(scope: $scope, run: $run);
        }
        $this->asked($scope);

        return $run;
    }

    private function asked(CarrierPlaceScope $scope): int
    {
        $open = $this->questions->refresh($scope);
        $scope->forceFill(['looked_at' => now()])->save();

        return $open;
    }

    public function link(CarrierPlaceScope $scope, ProviderCitySyncRun $run): int
    {
        $linked = 0;
        foreach ($scope->levelsListed() as $level) {
            $linked += $this->links->link(list: CarrierPlacesList::ofScope($scope), country: $scope->country, level: $level, run: $run, scopeId: $scope->id);
        }

        return $linked;
    }

    /** False where the account is gone; where another one took its number, its links are held before its list is read. */
    private function isTheAccountItWas(CarrierPlaceScope $scope): bool
    {
        $mark = $this->scopes->markOf($scope);
        if ($mark === null) {
            return false;
        }

        if ($scope->account_mark !== null && $scope->account_mark !== $mark) {
            $held = $this->checks->afterTheAccountChanged($scope);
            $this->audit->record(action: 'carrier_place_scope.account_changed', subject: ['type' => 'carrier_place_scope', 'id' => $scope->id], after: ['held' => $held], country: $scope->country);
        }
        if ($scope->account_mark !== $mark) {
            $scope->forceFill(['account_mark' => $mark])->save();
        }

        return true;
    }
}
