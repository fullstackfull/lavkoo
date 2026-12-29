<?php

namespace Lavkoo\Validation;

/** The figures of a Report as a page to open and as a page to read on GitHub: the same sections, written twice. */
final class Dashboard
{
    private const SURFACES = [
        'website' => 'موقع العميل', 'admin' => 'لوحة الإدارة', 'vendor' => 'لوحة البائع', 'customer-app' => 'تطبيق العميل', 'seller-app' => 'تطبيق البائع',
        'super-admin' => 'إدارة المنصة من الجوال', 'theme-studio' => 'استوديو الثيم', 'delivery' => 'واجهة المندوب', 'platform' => 'المنصة نفسها',
    ];

    private const KINDS = [
        'route' => 'عناوين الخادم', 'menu' => 'بنود القوائم', 'screen' => 'شاشات اللوحات والموقع', 'form' => 'نماذج', 'filter' => 'مرشحات', 'tab' => 'تبويبات',
        'button' => 'أزرار', 'export' => 'تصدير وطباعة', 'setting' => 'إعدادات', 'policy' => 'سياسات', 'switch' => 'مفاتيح تشغيل', 'component' => 'مكونات الثيم',
        'component-setting' => 'إعدادات مكونات الثيم', 'look-setting' => 'إعدادات مظهر الثيم', 'starter' => 'ثيمات جاهزة', 'theme-page' => 'صفحات الثيم',
        'schedule' => 'مهام مجدولة', 'job' => 'مهام خلفية', 'command' => 'أوامر الخادم', 'event' => 'أحداث', 'mail' => 'رسائل بريد', 'notification' => 'إشعارات',
        'integration' => 'تكاملات خارجية', 'module' => 'وحدات وإضافات', 'permission' => 'صلاحيات', 'capability' => 'قدرات مالك المنصة', 'app-route' => 'مسارات تطبيق العميل',
        'app-screen' => 'شاشات التطبيقين', 'app-call' => 'طلبات التطبيقين من الخادم', 'requirement' => 'متطلبات الخطة',
    ];

    private const MARKETS = ['SA' => 'السعودية', 'AE' => 'الإمارات', 'KW' => 'الكويت', 'QA' => 'قطر', 'BH' => 'البحرين', 'OM' => 'عُمان', 'EG' => 'مصر', 'SY' => 'سوريا'];

    private const STATUSES = [
        Results::PASSED => ['ناجح', 'passed'], Results::FAILED => ['فاشل', 'failed'], Results::BLOCKED => ['ينتظر جهة خارجية', 'blocked'],
        Results::NOT_AUTHORIZED => ['غير مصرح به', 'unauthorised'], Results::NOT_APPLICABLE => ['لا ينطبق', 'inapplicable'], Results::NOT_TESTED => ['لم يُختبر', 'untested'],
    ];

    /**
     * @param array<string, mixed> $baseline what docs/final-validation/baseline.json holds
     * @param array<string, mixed> $ci what docs/final-validation/ci.json holds
     * @param array<string, array<string, int>> $code axis => how many of its criteria stand at MET, CODED, MISSING and BLOCKED
     */
    public function __construct(private readonly Report $report, private readonly array $baseline, private readonly array $ci, private readonly array $code)
    {
    }

    public function markdown(): string
    {
        $totals = $this->report->totals();
        $text = "# التحقق النهائي من لافكو (Final validation)\n\n"
            . "هذه الصفحة مولّدة من ملفات النتائج بالأمر `php scripts/validation/dashboard.php`، ولا يُكتب فيها رقم باليد. النسخة المرئية: [`dashboard.html`](dashboard.html)، ونقطة الاستعادة: [`BASELINE.md`](BASELINE.md)، وطريقة إضافة نتيجة: [`RESULTS.md`](RESULTS.md).\n\n"
            . '**' . $this->headline($totals) . "**\n\n";
        foreach ($this->notes() as $note) {
            $text .= "- $note\n";
        }
        foreach ($this->sections() as $section) {
            $text .= "\n## {$section['title']}\n\n" . ($section['say'] === '' ? '' : $section['say'] . "\n\n");
            if ($section['rows'] === []) {
                $text .= "{$section['empty']}\n";
                continue;
            }
            $text .= '| ' . implode(' | ', $section['columns']) . " |\n|" . str_repeat(' --- |', count($section['columns'])) . "\n";
            foreach ($section['rows'] as $row) {
                $text .= '| ' . implode(' | ', array_map(static fn (string|int $cell): string => str_replace(['|', "\n"], ['\\|', ' '], (string) $cell), $row)) . " |\n";
            }
        }

        return $text;
    }

    public function html(): string
    {
        $totals = $this->report->totals();
        $tiles = '';
        foreach ([
            ['مجموع الوظائف', $totals['all'], ''], ['قابلة للاختبار الآن', $totals['testable'], ''], ['اختُبرت', $totals['tested'], ''],
            ['ناجح', $totals[Results::PASSED], 'passed'], ['فاشل', $totals[Results::FAILED], 'failed'], ['لم يُختبر', $totals[Results::NOT_TESTED], 'untested'],
            ['ينتظر جهة خارجية', $totals[Results::BLOCKED], 'blocked'], ['غير مصرح به', $totals[Results::NOT_AUTHORIZED], 'unauthorised'], ['لا ينطبق', $totals[Results::NOT_APPLICABLE], 'inapplicable'],
        ] as [$label, $value, $state]) {
            $tiles .= "<div class=\"tile\"><b>{$this->number($value)}</b><span>" . ($state === '' ? '' : "<i class=\"dot $state\"></i>") . "$label</span></div>";
        }
        $body = '';
        foreach ($this->sections() as $section) {
            $body .= "<section><h2>{$section['title']}</h2>" . ($section['say'] === '' ? '' : "<p>{$this->rich($section['say'])}</p>");
            if ($section['rows'] === []) {
                $body .= "<p class=\"empty\">{$section['empty']}</p></section>";
                continue;
            }
            $body .= '<div class="wide"><table><thead><tr>' . implode('', array_map(static fn (string $column): string => "<th scope=\"col\">$column</th>", $section['columns'])) . ($section['bars'] === [] ? '' : '<th scope="col" class="how">كيف يقف</th>') . '</tr></thead><tbody>';
            foreach ($section['rows'] as $number => $row) {
                $body .= '<tr>';
                foreach ($row as $place => $cell) {
                    $shown = is_int($cell) ? $this->number($cell) : $this->rich($cell);
                    $body .= $place === 0 ? "<th scope=\"row\">$shown</th>" : '<td' . (is_int($cell) ? ' class="n"' : '') . ">$shown</td>";
                }
                $body .= ($section['bars'] === [] ? '' : '<td class="how">' . $this->bar($section['bars'][$number]) . '</td>') . '</tr>';
            }
            $body .= '</tbody></table></div></section>';
        }
        $legend = implode('', array_map(static fn (array $status): string => "<li><i class=\"dot {$status[1]}\"></i>{$status[0]}</li>", self::STATUSES)) . '<li><i class="dot opened"></i>فُتح بلا خطأ ولم يُختبر عمله</li>';
        $notes = implode('', array_map(fn (string $note): string => '<li>' . $this->rich($note) . '</li>', $this->notes()));

        return strtr((string) file_get_contents(__DIR__ . '/dashboard.template.html'), [
            '{{headline}}' => $this->headline($totals), '{{bar}}' => $this->bar($totals), '{{legend}}' => $legend, '{{tiles}}' => $tiles, '{{notes}}' => $notes, '{{sections}}' => $body,
        ]);
    }

    /** @return list<array{title: string, say: string, columns: list<string>, rows: list<list<string|int>>, bars: list<array<string, int>>, empty: string}> */
    private function sections(): array
    {
        return [$this->repositories(), $this->grouped('حسب الواجهة', 'surface', self::SURFACES), $this->markets(), $this->grouped('حسب نوع الوظيفة', 'kind', self::KINDS), $this->classes(), $this->defects(), $this->tried('حسب الجهاز', 'device'), $this->tried('حسب المتصفح', 'browser'), $this->integrations(), $this->components(), $this->continuousIntegration(), $this->code()];
    }

    /** @param array<string, int> $totals */
    private function headline(array $totals): string
    {
        if ($totals['tested'] === 0) {
            return "لم تُختبر بعدُ أي وظيفة اختبارًا كاملًا من {$this->number($totals['testable'])} وظيفة قابلة للاختبار الآن؛ والمجموع {$this->number($totals['all'])}.";
        }

        return "اختُبرت {$this->number($totals['tested'])} من {$this->number($totals['testable'])} وظيفة قابلة للاختبار الآن ({$this->share($totals['tested'], $totals['testable'])})، ونجح منها {$this->number($totals[Results::PASSED])}، وفشل {$this->number($totals[Results::FAILED])}؛ والمجموع {$this->number($totals['all'])}.";
    }

    /** @return list<string> */
    private function notes(): array
    {
        $totals = $this->report->totals();
        $notes = [
            'هذه نسبة ما اختُبر، وليست نسبة ما كُتب من الكود. ما كُتب من الكود في آخر الصفحة وحده.',
            "فُتحت {$this->number($totals['opened'])} وظيفة ولم يظهر فيها خطأ، ولم يُختبر عملها، فهي محسوبة ضمن «لم يُختبر» (NOT TESTED).",
            "مرّت الاختبارات بعناوين {$this->number($totals['reached'])} وظيفة. المرور ليس نجاحًا.",
            "أجاب بديل محلي (mock) عن مزوّد في {$this->number($totals['mocked'])} وظيفة. هذا لا يُحسب نجاحًا، وتبقى «تنتظر جهة خارجية» (BLOCKED — EXTERNAL DEPENDENCY).",
        ];
        if ($this->report->unknown !== []) {
            $notes[] = 'نتائج تذكر وظائف ليست في الجرد، ولم تُحسب: ' . implode('، ', array_map(static fn (string $id): string => "`$id`", $this->report->unknown)) . '.';
        }

        return $notes;
    }

    /** @return array{title: string, say: string, columns: list<string>, rows: list<list<string|int>>, bars: list<array<string, int>>, empty: string} */
    private function repositories(): array
    {
        $rows = [];
        foreach ($this->baseline['repositories'] ?? [] as $repository) {
            $rows[] = [$repository['name'], '`' . $repository['sha'] . '`', $repository['version'] ?? ''];
        }

        return $this->section('ما الذي يُختبر', 'بدأ الاختبار من فرع `claude/system-validation` بهذه النسخ، ثم استمر على ما بُني بعدها إلى فرع التصميم الجديد. كل سطر في النتائج يحمل وقته.', ['المستودع', 'Commit SHA', 'الإصدار'], $rows, empty: 'لم تُكتب نقطة الأساس بعد.');
    }

    /** @param array<string, string> $names */
    private function grouped(string $title, string $fact, array $names): array
    {
        $groups = $this->report->by($fact);
        $rows = $bars = [];
        foreach (array_intersect_key($names, $groups) as $value => $name) {
            $rows[] = [$name, ...$this->counts($groups[$value]), $groups[$value]['reached']];
            $bars[] = $groups[$value];
        }

        return $this->section($title, '', [$title === 'حسب الواجهة' ? 'الواجهة' : 'النوع', ...$this->countColumns(), 'مرّ بها اختبار (reached)'], $rows, $bars);
    }

    private function markets(): array
    {
        $rows = $bars = [];
        foreach ($this->report->markets() as $market => $counts) {
            $rows[] = [self::MARKETS[$market] . " ($market)", ...$this->counts($counts)];
            $bars[] = $counts;
        }

        return $this->section('حسب السوق', 'تُحسب الوظيفة في كل سوق وحده، فالنجاح في السعودية لا يُحسب لمصر. نتيجة وظائف المنصة العامة ليست هنا.', ['السوق', ...$this->countColumns()], $rows, $bars);
    }

    private function classes(): array
    {
        $rows = [];
        foreach ($this->report->defectsByClass() as $class => $counts) {
            $rows[] = [$class, $counts['all'], $counts['fixed'], $counts['remaining']];
        }

        return $this->section('العيوب حسب الفئة', 'العيب مغلق (fixed) حين يُصلح ويُعاد اختباره وينجح.', ['الفئة', 'وُجد', 'أُصلح', 'باقٍ'], $rows);
    }

    private function defects(): array
    {
        $rows = [];
        foreach ($this->report->defects as $defect) {
            $rows[] = [
                $defect['id'], $defect['class'] ?? '', $defect['title'] ?? '', implode(', ', (array) ($defect['markets'] ?? [])), $defect['cause'] ?? '',
                empty($defect['fix']) ? 'لم يُصلح' : '`' . $defect['fix'] . '`', $defect['retest'] ?? Results::NOT_TESTED,
            ];
        }

        return $this->section('قائمة العيوب', '', ['الرقم', 'الفئة', 'العيب', 'الأسواق', 'السبب', 'الإصلاح', 'إعادة الاختبار'], $rows, empty: 'لا عيب مسجل. هذا يعني أن أحدًا لم يسجل عيبًا، لا أن المنصة بلا عيوب.');
    }

    private function tried(string $title, string $fact): array
    {
        $rows = [];
        foreach ($this->report->triedOn($fact) as $value => $counts) {
            $rows[] = [$value, $counts['results'], $counts['failed']];
        }

        return $this->section($title, '', [$fact === 'device' ? 'الجهاز' : 'المتصفح', 'نتائج مسجلة', 'منها فاشل'], $rows, empty: 'لا نتيجة بعد: NOT TESTED.');
    }

    private function integrations(): array
    {
        $rows = [];
        foreach ($this->report->features as $id => $feature) {
            if ($feature['kind'] === 'integration') {
                $state = $this->report->states[$id];
                $rows[] = [$feature['name'], $this->status($state['status']), $state['mocked'] ? 'نعم، بديل محلي (mock)' : 'لا', $feature['untestable'] ?? $feature['needs'] ?? ''];
            }
        }

        return $this->section('التكاملات الخارجية', 'الاختبار مع بديل محلي (mock) ليس اختبارًا مع المزوّد.', ['التكامل', 'الحالة', 'جُرّب مع بديل', 'ما يلزمه أو ما يمنعه'], $rows);
    }

    private function components(): array
    {
        $rows = $bars = [];
        foreach ($this->report->features as $id => $component) {
            if ($component['kind'] !== 'component') {
                continue;
            }
            $settings = $this->report->totals(static fn (array $feature): bool => $feature['kind'] === 'component-setting' && str_starts_with($feature['key'], $component['key'] . ' / '));
            $rows[] = [$component['name'], $this->status($this->report->states[$id]['status']), $settings['all'], $settings['tested'], $settings[Results::PASSED], $settings[Results::FAILED]];
            $bars[] = $settings;
        }

        return $this->section('مكونات استوديو الثيم', 'لكل مكوّن حالته، ولإعداداته حساب مستقل.', ['المكوّن', 'حالة المكوّن', 'إعداداته', 'اختُبر منها', 'ناجح', 'فاشل'], $rows, $bars);
    }

    private function continuousIntegration(): array
    {
        $rows = [];
        foreach ($this->ci['checks'] ?? [] as $check) {
            $rows[] = [$check['repository'], $check['name'], $check['conclusion'] ?: $check['status'], '`' . substr($check['sha'], 0, 9) . '`'];
        }

        foreach (array_diff(array_column($this->baseline['repositories'] ?? [], 'name'), array_column($rows, 0)) as $repository) {
            $rows[] = [$repository, 'لا فحص مسجل لهذا الـ commit', Results::NOT_TESTED, ''];
        }

        return $this->section('فحوص CI', isset($this->ci['read_at']) ? "قُرئت من GitHub في `{$this->ci['read_at']}`. نجاحها ليس دليلًا على جاهزية المنصة." : '', ['المستودع', 'الفحص', 'النتيجة', 'Commit'], $rows, empty: 'لم تُقرأ نتيجة فحوص لهذه النسخة بعد.');
    }

    private function code(): array
    {
        $rows = [];
        foreach ($this->code as $axis => $counts) {
            $rows[] = [$axis, array_sum($counts), $counts['MET'] ?? 0, $counts['CODED'] ?? 0, $counts['MISSING'] ?? 0, $counts['BLOCKED'] ?? 0];
        }

        return $this->section('ما كُتب من الكود (ليس نتيجة اختبار)', 'معايير الخطة كما هي في `docs/gcc/tracker`. لا يدخل أي رقم هنا في نسبة الاختبار أعلى الصفحة.', ['المحور', 'المعايير', 'MET', 'CODED', 'MISSING', 'BLOCKED'], $rows);
    }

    /**
     * @param list<string> $columns
     * @param list<list<string|int>> $rows
     * @param list<array<string, int>> $bars
     * @return array{title: string, say: string, columns: list<string>, rows: list<list<string|int>>, bars: list<array<string, int>>, empty: string}
     */
    private function section(string $title, string $say, array $columns, array $rows, array $bars = [], string $empty = 'لا شيء بعد.'): array
    {
        return ['title' => $title, 'say' => $say, 'columns' => $columns, 'rows' => $rows, 'bars' => $bars, 'empty' => $empty];
    }

    /** @return list<string> */
    private function countColumns(): array
    {
        return ['المجموع', 'ناجح', 'فاشل', 'فُتح فقط', 'لم يُختبر', 'ينتظر جهة خارجية', 'غير مصرح به', 'لا ينطبق'];
    }

    /**
     * @param array<string, int> $totals
     * @return list<int>
     */
    private function counts(array $totals): array
    {
        return [$totals['all'], $totals[Results::PASSED], $totals[Results::FAILED], $totals['opened'], $totals[Results::NOT_TESTED] - $totals['opened'], $totals[Results::BLOCKED], $totals[Results::NOT_AUTHORIZED], $totals[Results::NOT_APPLICABLE]];
    }

    private function status(string $status): string
    {
        return self::STATUSES[$status][0] . " ($status)";
    }

    /** @param array<string, int> $totals */
    private function bar(array $totals): string
    {
        $parts = ['passed' => $totals[Results::PASSED], 'failed' => $totals[Results::FAILED], 'opened' => $totals['opened'], 'untested' => $totals[Results::NOT_TESTED] - $totals['opened'], 'blocked' => $totals[Results::BLOCKED], 'unauthorised' => $totals[Results::NOT_AUTHORIZED], 'inapplicable' => $totals[Results::NOT_APPLICABLE]];
        $names = array_column(self::STATUSES, 0, 1) + ['opened' => 'فُتح بلا خطأ ولم يُختبر عمله'];
        $drawn = $said = '';
        foreach (array_filter($parts) as $state => $count) {
            $drawn .= "<i class=\"$state\" style=\"flex-grow:$count\" title=\"{$names[$state]}: {$this->number($count)}\"></i>";
            $said .= "{$names[$state]} {$this->number($count)}، ";
        }

        return '<div class="bar" role="img" aria-label="' . rtrim($said, '، ') . "\">$drawn</div>";
    }

    private function number(int $value): string
    {
        return number_format($value);
    }

    /** Never rounded up to all of it, nor down to nothing. */
    private function share(int $part, int $whole): string
    {
        $share = $whole === 0 ? 0.0 : 100 * $part / $whole;

        return match (true) {
            $part > 0 && $share < 0.1 => 'أقل من 0.1%',
            $part < $whole && $share > 99.9 => 'أقل من 100%',
            default => round($share, 1) . '%',
        };
    }

    /** Escaped, with `code` kept as code. */
    private function rich(string $text): string
    {
        return (string) preg_replace('/`([^`]+)`/', '<code dir="ltr">$1</code>', htmlspecialchars($text));
    }
}
