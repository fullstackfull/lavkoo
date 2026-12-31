<?php

namespace App\Services\Analytics;

use App\Services\Staff\StaffModuleAccess;

/**
 * Who may see which analytics.
 *
 * Analytics says more about a business than almost any other screen — what sells, what does not,
 * where the customers come from, what they searched for and could not find. So it is not one
 * permission. It follows the pattern MonitoringPermissionService established, for the practical
 * reason that an administrator should not have to learn two different permission models in the
 * same panel.
 *
 * The split is by what the data would reveal if it left the building: the reports themselves,
 * versus individual visitor journeys, versus the campaign links that can be created and pointed
 * anywhere on the allow-list, versus the settings that change what is collected at all.
 */
class AnalyticsPermissionService
{
    /** Read the reports: traffic, sources, products, funnels, revenue. */
    public const VIEW = 'analytics_view';

    /**
     * Follow one visitor through their sessions.
     *
     * Separate from VIEW because it is the one screen that is about a person rather than a
     * population, even though the identifier is a random cookie value rather than a name.
     */
    public const JOURNEYS = 'analytics_journeys';

    /** Create and retire campaign links. Creating one issues a public URL on this domain. */
    public const CAMPAIGNS = 'analytics_campaigns';

    /** Export a report as a file that then lives outside the panel entirely. */
    public const EXPORT = 'analytics_export';

    /** Change what is collected, what is excluded, and how long it is kept. */
    public const SETTINGS = 'analytics_settings';

    /** The coarse module key an existing role may already hold. */
    /**
     * The answer for a section nobody has classified, and the reason this map has no silent default.
     *
     * It is NOT in `all()`, so no role can be granted it: a section added to `AnalyticsNavigation`
     * without a line in `capabilityForSection()` is refused to every employee and left out of their
     * navigation, rather than shown to anyone holding `analytics_view`, which `IMPLIED_BY_MODULE`
     * hands to every role holding the coarse `reports` module. Role 1 still sees it.
     *
     * The sibling of `MonitoringPermissionService::UNCLASSIFIED`, and adopted here at the same time
     * because this map has the same shape and the same way of going wrong -- not because a section of
     * this area was found misclassified. None was.
     */
    public const UNCLASSIFIED = 'analytics_unclassified';

    private const MODULE = 'reports';

    /**
     * What holding the coarse module grants on its own.
     *
     * Only reading. A role that could already open Reports keeps working exactly as it did; the
     * capabilities that expose an individual, create a public link, or take data out of the panel
     * have to be granted deliberately.
     */
    private const IMPLIED_BY_MODULE = [self::VIEW];

    /**
     * Dotted spellings, accepted as aliases.
     *
     * The convention in this project is analytics_view; a specification or an import may say
     * analytics.view. Both resolve, so a role stored either way works.
     */
    private const ALIASES = [
        'analytics.view' => self::VIEW,
        'analytics.journeys' => self::JOURNEYS,
        'analytics.campaigns' => self::CAMPAIGNS,
        'analytics.export' => self::EXPORT,
        'analytics.settings' => self::SETTINGS,
    ];

    public function __construct(private readonly StaffModuleAccess $access)
    {
    }

    /**
     * Every capability, for the role editor, ordered least to most sensitive.
     *
     * @return array<string, string>  capability => translation key
     */
    public static function all(): array
    {
        return [
            self::VIEW => 'analytics_view_reports',
            self::EXPORT => 'analytics_export_reports',
            self::CAMPAIGNS => 'analytics_manage_campaign_links',
            self::JOURNEYS => 'analytics_follow_individual_visitors',
            self::SETTINGS => 'analytics_change_collection_settings',
        ];
    }

    /**
     * The master administrator holds everything, including capabilities added after their role was
     * created — otherwise every new capability would silently lock out the one account that is
     * supposed to be able to grant it.
     *
     * The figures are the platform's and belong to no country, so an employee whose countries name
     * roles of their own (g:254) needs the capability in every one of them.
     */
    public function can(?string $capability): bool
    {
        return $capability !== null && $this->access->everywhere(
            admin: auth('admin')->user(),
            permissions: [static fn (array $granted): bool => self::roleHolds(capability: $capability, granted: $granted)],
        );
    }

    /** Which capability a section of the Analytics area requires. */
    public function capabilityForSection(string $section): string
    {
        return match ($section) {
            'journeys' => self::JOURNEYS,
            'campaigns' => self::CAMPAIGNS,
            'settings' => self::SETTINGS,
            // Written out rather than left to a default. Every one of these reports what happened to
            // the SHOP and `analytics_view` is this area's stated working set, so the classification
            // is unchanged -- what changes is that it is now a decision on the record. A section added
            // to `AnalyticsNavigation` without a line here is refused, not shown; see UNCLASSIFIED.
            'overview', 'live', 'acquisition', 'audience', 'retention', 'behaviour', 'catalogue',
            'search', 'vendors', 'funnel', 'revenue', 'buyers', 'parts', 'timing', 'events', 'quality' => self::VIEW,
            default => self::UNCLASSIFIED,
        };
    }

    /**
     * Whether one role holds a capability: by its name in either spelling, or through the module.
     *
     * @param list<string> $granted
     */
    private static function roleHolds(string $capability, array $granted): bool
    {
        $keys = array_map(static fn (string $entry): string => self::ALIASES[$entry] ?? $entry, $granted);

        return in_array($capability, $keys, true)
            || (in_array(self::MODULE, $keys, true) && in_array($capability, self::IMPLIED_BY_MODULE, true));
    }
}
