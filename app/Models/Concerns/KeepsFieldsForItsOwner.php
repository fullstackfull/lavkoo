<?php

namespace App\Models\Concerns;

use App\Services\Privacy\ReaderOfTheAnswer;

/**
 * A row that is serialised into public answers and holds fields of its owner. Its owner and the staff read it as it is stored; anybody else reads
 * the neutral value the model names in `FOR_ITS_OWNER`. The key stays in the answer, because released apps read it without asking whether it is there.
 *
 * Only the serialised row is concerned: PHP and Blade read the attribute itself and always get what is stored.
 */
trait KeepsFieldsForItsOwner
{
    abstract protected function isReadByItsOwner(ReaderOfTheAnswer $reader): bool;

    public function attributesToArray(): array
    {
        $attributes = parent::attributesToArray();
        $reader = app(ReaderOfTheAnswer::class);

        return $reader->readsEverything() || $this->isReadByItsOwner(reader: $reader) ? $attributes : $this->asOthersReadIt(attributes: $attributes);
    }

    protected function asOthersReadIt(array $attributes): array
    {
        return array_replace($attributes, array_intersect_key(self::FOR_ITS_OWNER, $attributes));
    }
}
