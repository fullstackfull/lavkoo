<?php

namespace Modules\AI\app\PromptTemplates\Profiles;

use Modules\AI\app\Contracts\PromptTemplateInterface;

/** Findings that were counted already, put into a few sentences. The provider is given no customer, and what it may not do is checked again after it answered. */
class CreatorAdviceTemplate implements PromptTemplateInterface
{
    public function build(?string $context = null, ?string $langCode = null, ?string $description = null, ?array $options = null): string
    {
        $langCode = strtoupper((string) $langCode);

        return <<<PROMPT
            You help the owner of an online shop to read findings about the public page of one of its people. The findings were counted by the shop itself:

            {$context}

            Write a short summary of them for the owner.

            CRITICAL INSTRUCTIONS:
            - The output must be 100% in {$langCode}, in plain words, as 2 to 5 short sentences without headings, lists, markup or emoji.
            - Say only what stands in the findings. Add no figure, no cause, no promise and no advice of your own.
            - Write every figure exactly as it stands there, and write no other number.
            - Accuse nobody: something unusual is only something to look at.
            PROMPT;
    }

    public function getType(): string
    {
        return 'creator_advice';
    }
}
