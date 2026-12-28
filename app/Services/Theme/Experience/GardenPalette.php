<?php

namespace App\Services\Theme\Experience;

/**
 * The colours of the garden: how a page is lit by day and by night when the merchant chose nothing else.
 *
 * A role that still holds the contract's own colour is drawn as the garden has it, and a colour the merchant chose is drawn as chosen and carried into every light, pane
 * and lamp that is made of it. The customer app holds the same table in garden_colors.dart, so the two are one house.
 */
final class GardenPalette
{
    public const DAY = 'light';

    public const NIGHT = 'dark';

    private const ROLES = [
        self::DAY => [
            'on_accent' => '#0A2A1E', 'background' => '#E5EDE3', 'surface' => '#FBFDF9', 'surface_alt' => '#DCE6DA', 'text' => '#06291B', 'muted_text' => '#415C50',
            'border' => '#D0DCD0', 'highlight' => '#E3C294', 'success' => '#0B6348', 'warning' => '#764506', 'error' => '#8B2844', 'glass_tint' => '#FDFEFC',
        ],
        self::NIGHT => [
            'primary' => '#ECD0A6', 'on_primary' => '#0A2A1E', 'on_accent' => '#0A2A1E', 'background' => '#04140E', 'surface' => '#0B271C', 'surface_alt' => '#183F2F',
            'muted_text' => '#9DB4A5', 'border' => '#213D31', 'highlight' => '#E3C294', 'success' => '#63DCAF', 'warning' => '#ECD0A6', 'error' => '#F4AEBB',
            'glass_tint' => '#103426',
        ],
    ];

    private const SAND_LAMP = 'linear-gradient(150deg,#F8E8CC,#E3C294 46%,#C9A77E)';

    private const LIGHTS = [
        self::DAY => [
            'ground' => 'linear-gradient(180deg,#EFF3E9,#E4ECE2 46%,#D9E6DB)', 'light-above' => 'rgba(252,228,186,.9)', 'light-below' => 'rgba(170,207,185,.72)',
            'pane' => 'linear-gradient(180deg,rgba(255,255,255,.94),rgba(249,252,247,.82) 46%,rgba(242,248,241,.78))', 'pane-over' => '#FDFEFC',
            'lit-edge' => '#FFFFFF', 'side-edge' => 'rgba(255,255,255,.9)', 'hair' => 'rgba(6,53,34,.11)', 'hair-strong' => 'rgba(6,53,34,.22)',
            'fill' => 'rgba(6,53,34,.055)', 'fill-strong' => 'rgba(6,53,34,.1)', 'shade' => 'rgba(18,70,48,.42)', 'second-ink' => '#2C4A3E',
            'sand' => '#A8702F', 'sand-bright' => '#8F5D20', 'sand-text' => '#764506', 'before' => '#A28453', 'rest' => '#6F8B7A',
            'good' => '#0F7A5A', 'good-fill' => '#D9ECDF', 'back' => '#B03F5C', 'back-fill' => '#F5E0E4', 'warning-fill' => '#F7E6CB',
            'lamp' => 'linear-gradient(150deg,#11704E,#08553A 48%,#053522)', 'lamp-glow' => 'rgba(8,98,69,.34)', 'lamp-card' => self::SAND_LAMP,
        ],
        self::NIGHT => [
            'ground' => 'linear-gradient(180deg,#051911,#03110B 46%,#061C14)', 'light-above' => 'rgba(201,167,126,.14)', 'light-below' => 'rgba(31,122,85,.22)',
            'pane' => 'linear-gradient(180deg,rgba(34,88,66,.36),rgba(14,49,35,.46) 46%,rgba(9,36,25,.56))', 'pane-over' => '#0C2B1F',
            'lit-edge' => 'rgba(250,226,186,.7)', 'side-edge' => 'rgba(200,226,210,.17)', 'hair' => 'rgba(199,221,207,.12)', 'hair-strong' => 'rgba(199,221,207,.24)',
            'fill' => 'rgba(199,226,210,.07)', 'fill-strong' => 'rgba(199,226,210,.14)', 'shade' => 'rgba(0,0,0,.85)', 'second-ink' => '#CBD8CD',
            'sand' => '#DFBD8D', 'sand-bright' => '#F7E6C9', 'sand-text' => '#ECD0A6', 'before' => '#9A8058', 'rest' => '#5F8572',
            'good' => '#3CC796', 'good-fill' => '#11422F', 'back' => '#EE9AAB', 'back-fill' => '#43262D', 'warning-fill' => '#3B3A21',
            'lamp' => self::SAND_LAMP, 'lamp-glow' => 'rgba(227,194,148,.34)', 'lamp-card' => self::SAND_LAMP,
        ],
    ];

    /** How far a chosen colour is darkened before white is written on it in an evening pane. */
    private const EVENING_LEAST = 11.0;

    /** The deep green the shop's stages, films and evening panes are built of, in every light; the sand is what is written and lit on it. */
    private const EVENING = [
        'evening-lit' => '#1A5B45', 'evening-soft' => '#0A4430', 'evening' => '#0A3527', 'evening-ink' => '#053522', 'evening-deep' => '#041A13', 'evening-sand' => '#EBCB9C',
    ];

    private readonly ExperienceContrast $contrast;

    /**
     * @param  array<string, string>  $asked  the palette the look asks for, as the contract names it
     * @param  int|null  $depth  how deep the shop's shadows are; as deep as the garden's own when nothing is said
     */
    public function __construct(private readonly array $asked, private readonly string $light, private readonly ?int $depth = null)
    {
        $this->contrast = new ExperienceContrast();
    }

    /**
     * The palette as it is worn: the garden's colour wherever the look says nothing of its own.
     *
     * @return array<string, string>
     */
    public function worn(): array
    {
        $garden = array_filter(self::ROLES[$this->light], fn (string $role): bool => $this->isUsual($role), ARRAY_FILTER_USE_KEY);

        return array_intersect_key($garden, $this->asked) + $this->asked;
    }

    /**
     * What a page is lit and filled with beyond the palette, by the name its custom property has.
     *
     * @return array<string, string>
     */
    public function lights(): array
    {
        $worn = $this->worn();
        $isNight = $this->light === self::NIGHT;
        $chosen = [];

        if (!$this->isUsual('background')) {
            $chosen['ground'] = $this->groundOf($worn['background']);
        }
        if (!$this->isUsual('accent')) {
            $grounds = [$worn['surface'], $worn['background']];
            $chosen = [
                'light-above' => $isNight ? $this->clear($worn['accent'], 14) : $this->clear($this->mixed($worn['accent'], '#FFFFFF', 55), 70),
                'sand' => $this->readable($worn['accent'], on: $grounds, ink: $worn['text'], least: ExperienceContrast::GRAPHICS),
                'sand-bright' => $this->readable($worn['accent'], on: $grounds, ink: $worn['text'], least: ExperienceContrast::TEXT),
                'sand-text' => $this->readable($worn['accent'], on: $grounds, ink: $worn['text'], least: ExperienceContrast::TEXT),
                'lamp-card' => $this->lampOf($worn['accent'], share: 50),
            ] + $chosen;
        }
        if (!$this->isUsual('surface')) {
            [$above, $middle, $below] = array_map(fn (int $share): string => $this->clear($worn['surface'], $share), $isNight ? [62, 72, 80] : [96, 88, 84]);
            $chosen += ['pane' => "linear-gradient(180deg,{$above},{$middle} 46%,{$below})", 'pane-over' => $worn['surface']];
        }
        if (!$this->isUsual('text')) {
            $chosen += ['second-ink' => $this->mixed($worn['text'], $worn['surface'], 18)];
            foreach ($isNight ? ['hair' => 12, 'hair-strong' => 24, 'fill' => 7, 'fill-strong' => 14] : ['hair' => 11, 'hair-strong' => 22, 'fill' => 5, 'fill-strong' => 10] as $name => $share) {
                $chosen[$name] = $this->clear($worn['text'], $share);
            }
        }
        foreach (['success' => 'good', 'error' => 'back', 'warning' => 'warning'] as $role => $name) {
            if (!$this->isUsual($role)) {
                $chosen += [$name => $worn[$role], "{$name}-fill" => $this->mixed($worn['surface'], $worn[$role], 14)];
            }
        }
        if (!$this->isUsual('primary')) {
            $chosen['lamp'] = $this->lampOf($worn['primary'], share: 18);
            $chosen['light-below'] = $isNight ? $this->clear($this->mixed($worn['primary'], '#000000', 45), 24) : $this->clear($this->mixed($worn['primary'], '#FFFFFF', 65), 60);
        } elseif ($isNight && isset($chosen['lamp-card'])) {
            $chosen['lamp'] = $chosen['lamp-card'];
        }
        if (!$this->isUsual('primary') || !$this->isUsual('accent')) {
            $chosen['lamp-glow'] = $this->clear($worn[$isNight ? 'accent' : 'primary'], 34);
        }

        if (!$this->isUsual('highlight')) {
            $ink = $this->contrast->inkOn($worn['highlight']);
            $chosen += ['offer' => $worn['highlight'], 'offer-ink' => $ink, 'highlight-ink' => $ink];
        }

        $usualDepth = ExperienceContract::defaults()['shape']['shadow'];
        if ($this->depth !== null && $this->depth !== $usualDepth) {
            $chosen['shade'] = $this->castAt($this->depth / $usualDepth);
        }

        // An offer is marked in the light of the shop until the look gives the offers a colour of their own.
        return $chosen + self::LIGHTS[$this->light] + [
            'lamp-ink' => $worn['on_primary'], 'lamp-card-ink' => $worn['on_accent'],
            'offer' => 'var(--lk-lamp)', 'offer-ink' => $worn['on_primary'], 'highlight-ink' => '#0B2E22',
        ];
    }

    /**
     * The evening of the shop, made of the colours it wears by day: a stage is as dark in a light page as in a dark one.
     *
     * @return array<string, string>
     */
    public function evening(): array
    {
        $worn = $this->worn();
        $chosen = [];

        if (!$this->isUsual('primary')) {
            $ink = $this->readable($worn['primary'], on: ['#FFFFFF'], ink: '#000000', least: self::EVENING_LEAST);
            $chosen = [
                'evening-lit' => $this->mixed($ink, '#FFFFFF', 18), 'evening-soft' => $this->mixed($ink, '#FFFFFF', 7), 'evening' => $ink, 'evening-ink' => $ink,
                'evening-deep' => $this->mixed($ink, '#000000', 48),
            ];
        }
        if (!$this->isUsual('accent')) {
            $chosen['evening-sand'] = $this->readable($worn['accent'], on: [($chosen + self::EVENING)['evening-lit']], ink: '#FFFDF7', least: ExperienceContrast::TEXT);
        }

        return $chosen + self::EVENING;
    }

    private function isUsual(string $role): bool
    {
        return ($this->asked[$role] ?? null) === ExperienceContract::defaults()[$this->light][$role];
    }

    /** A page in the merchant's own colour with the same fall of light the garden has. */
    private function groundOf(string $background): string
    {
        $isDark = $this->contrast->inkOn($background) === ExperienceContrast::LIGHT_INK;
        $above = $this->mixed($background, '#FFFFFF', $isDark ? 3 : 30);
        $below = $this->mixed($background, '#000000', $isDark ? 16 : 4);

        return "linear-gradient(180deg,{$above},{$background} 46%,{$below})";
    }

    /** The garden's own shadow, as many times as dark. */
    private function castAt(float $times): string
    {
        return (string) preg_replace_callback('/[\d.]+(?=\)$)/', static fn (array $share): string => (string) round(min(1, (float) $share[0] * $times), 3), self::LIGHTS[$this->light]['shade']);
    }

    /** A lamp in one colour: lit where the light falls on it, itself where it ends. */
    private function lampOf(string $colour, int $share): string
    {
        return sprintf('linear-gradient(150deg,%s,%s 48%%,%s)', $this->mixed($colour, '#FFFFFF', $share), $this->mixed($colour, '#FFFFFF', (int) ($share * .4)), $colour);
    }

    /**
     * A colour brought towards the ink until it can be told from whatever it stands on: a pane, or the page itself.
     *
     * @param  list<string>  $on
     */
    private function readable(string $colour, array $on, string $ink, float $least): string
    {
        for ($share = 0; $share < 100; $share += 10) {
            $brought = $this->mixed($colour, $ink, $share);
            if (min(array_map(fn (string $ground): float => $this->contrast->ratio($brought, $ground), $on)) >= $least) {
                return $brought;
            }
        }

        return $ink;
    }

    private function mixed(string $over, string $color, int $share): string
    {
        return ExperienceStyles::mix(over: $over, color: $color, share: $share);
    }

    private function clear(string $colour, int $share): string
    {
        return 'rgba(' . ExperienceStyles::channels($colour) . ',' . round($share / 100, 2) . ')';
    }
}
