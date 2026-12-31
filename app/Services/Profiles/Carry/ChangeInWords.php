<?php

namespace App\Services\Profiles\Carry;

use App\Models\Profile\ProfileType;
use App\Services\Profiles\ProfileNames;
use App\Services\Profiles\ProfileSettingWords;
use App\Services\Storefront\StorefrontChoice;
use Illuminate\Support\Collection;

/** One change a file would make, as somebody reads it who never saw the file. */
class ChangeInWords
{
    /** @var Collection<string, ProfileType>|null */
    private ?Collection $types = null;

    public function __construct(private readonly ProfileNames $names)
    {
    }

    /**
     * @param array{place: string, key: string, from: mixed, to: mixed, is_switch: bool} $change
     * @return array{where: string, what: string, from: string, to: string, is_switch: bool}
     */
    public function of(array $change): array
    {
        [$kind, $name] = explode(':', $change['place'], 2) + [1 => ''];
        $tell = fn (mixed $value): string => match (true) {
            $value === null => translate('as_the_step_above_says'),
            $kind === 'kind' => is_bool($value) ? ($value ? translate('Yes') : translate('No')) : (string) $value,
            $kind === 'words' => $value,
            default => ProfileSettingWords::answer($change['key'], $value),
        };

        return [
            'where' => match (true) {
                $kind !== 'store' => $this->called($name),
                $name === '' => translate('the_whole_shop'),
                default => StorefrontChoice::nameOf(country: $name),
            },
            'what' => match ($kind) {
                'kind' => $change['key'] === 'sort' ? translate('place_in_the_list') : translate('this_type_is_shown_in_the_shop'),
                'words' => $this->place($change['key']),
                default => ProfileSettingWords::name($change['key']),
            },
            'from' => $kind === 'words' && $change['from'] === null ? translate('the_word_of_the_platform') : $tell($change['from']),
            'to' => $tell($change['to']),
            'is_switch' => $change['is_switch'],
        ];
    }

    private function called(string $key): string
    {
        $this->types ??= ProfileType::query()->get()->keyBy('key');

        return $this->types->has($key) ? $this->names->of($this->types[$key], 'many') : $key;
    }

    private function place(string $at): string
    {
        [$country, $place, $form, $locale] = explode('|', $at);
        $called = match (true) {
            $place === 'many' => translate('all_of_them'),
            $place === 'list_title' => translate('title_of_the_list_page'),
            $place === 'list_text' => translate('text_of_the_list_page'),
            $form === 'f' => translate('one_woman'),
            $form === 'm' => translate('one_man'),
            default => translate('one_of_them'),
        };

        return sideBySide(array_filter([$called, getLanguageName($locale), $country === '' ? '' : StorefrontChoice::nameOf(country: $country)]));
    }
}
