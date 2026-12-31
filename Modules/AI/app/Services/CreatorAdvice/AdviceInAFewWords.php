<?php

namespace Modules\AI\app\Services\CreatorAdvice;

use App\Services\Profiles\ProfileSettings;
use Modules\AI\app\Exceptions\ValidationException;
use Modules\AI\app\Services\AIContentGeneratorService;
use Modules\AI\app\Traits\AIModuleManager;

/** The findings in a few sentences of the provider the shop chose, when somebody asks for them. A text that names a figure the findings do not have is not shown. */
class AdviceInAFewWords
{
    use AIModuleManager;

    private const LONGEST = 1200;

    public function __construct(private readonly ProfileSettings $settings, private readonly AIContentGeneratorService $writer)
    {
    }

    public function canBeAskedFor(): bool
    {
        return $this->settings->get('advice.worded') && $this->getActiveAIProviderConfig() !== null;
    }

    /**
     * @param list<Finding> $findings
     * @throws \Modules\AI\app\Exceptions\ApiException
     */
    public function of(array $findings, string $language): string
    {
        $said = implode("\n", array_map(static fn (Finding $one): string => '- ' . $one->inWords(), $findings));
        $answer = trim(strip_tags($this->writer->generateContent(contentType: 'creator_advice', context: $said, langCode: $language)));
        if ($answer === '' || mb_strlen($answer) > self::LONGEST || array_diff(self::figuresIn($answer), self::figuresIn($said)) !== []) {
            throw new ValidationException(translate('the_text_did_not_keep_to_the_figures_and_is_not_shown'));
        }

        return $answer;
    }

    /** @return list<string> every number in a text, whichever digits it is written in */
    private static function figuresIn(string $text): array
    {
        $latin = strtr($text, array_combine(mb_str_split('٠١٢٣٤٥٦٧٨٩۰۱۲۳۴۵۶۷۸۹०१२३४५६७८९০১২৩৪৫৬৭৮৯'), [...range(0, 9), ...range(0, 9), ...range(0, 9), ...range(0, 9)]));
        preg_match_all('/\d+(?:[.,٫٬]\d+)*/u', $latin, $found);

        return array_values(array_unique(array_map(static fn (string $figure): string => preg_replace('/\D/', '', $figure), $found[0])));
    }
}
