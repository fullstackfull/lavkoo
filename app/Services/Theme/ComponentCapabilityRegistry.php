<?php

namespace App\Services\Theme;

use App\Services\Theme\Components\ComponentLibrary;

/**
 * What each client can actually draw, and what the server may therefore send it.
 *
 * The registry in SectionRegistry answers "what can a merchant compose" — that is the builder's
 * question and the web can draw all of it. This one answers a different question: "will the phone
 * in a shopper's pocket survive this section". Those are not the same list and never will be, so
 * they are not the same file: the app ships a fixed set of renderers compiled into it, and gains
 * new ones only when a new build reaches the store.
 *
 * Compatibility is negotiated on CAPABILITIES, not on version numbers. An app reports the
 * component types it holds; the server sends the intersection. A version comparison would be a
 * guess about what a build contains — and wrong the first time someone side-loads, staggers a
 * rollout, or ships a hotfix that adds a renderer without bumping the marketing version.
 *
 * Two rules keep this safe in both directions:
 *   - a client that declares nothing gets everything this registry marks app-safe, because every
 *     build older than capability reporting would otherwise get an empty home page;
 *   - a component this registry does not list is never sent to the app at all, whatever a client
 *     claims to support. (`custom_html` IS listed: the app draws it through a sandboxed HTML
 *     widget — scripts never execute — and the web renders the same markup.)
 */
class ComponentCapabilityRegistry
{
    /** The contract shape itself. Bumped only when the payload's meaning changes. */
    public const SCHEMA_VERSION = 1;

    /** The renderer generation shipped in the current app build. */
    public const CURRENT_ENGINE_VERSION = 3;

    /** Whether the app has any renderer for this type at all. */
    public function isAppSafe(string $type): bool
    {
        return $this->requirementFor($type) !== null;
    }

    /**
     * The component version and the renderer generation the customer app needs for a type, or null for a type it cannot draw.
     *
     * `version` is the component's own contract: bump it when a section's settings change in a way an older renderer would draw wrongly, and the older client
     * stops receiving it. `engine` is the renderer generation, for a section that needs a primitive earlier builds do not have.
     *
     * @return array{version: int, engine: int}|null
     */
    public function requirementFor(string $type): ?array
    {
        $app = ComponentLibrary::sections()[$type]['app'] ?? null;

        return is_array($app) ? array_diff_key($app, ['as' => true]) : null;
    }

    /** Why a type is withheld from the app, when it is; null for a type the app can draw. */
    public function exclusionReason(string $type): ?string
    {
        if ($this->isAppSafe($type)) {
            return null;
        }

        return ComponentLibrary::sections()[$type]['app'] ?? 'no_app_renderer_exists_for_this_section';
    }

    /**
     * The types this viewer may be sent — the intersection of what the app ships and what this
     * particular client says it holds.
     *
     * @return array<int, string>
     */
    public function servableTo(ViewerContext $viewer): array
    {
        return $this->servableToChannel($viewer->channel(), $viewer);
    }

    /**
     * What one channel can draw, for this viewer.
     *
     * Keyed by channel rather than by platform so a third surface is an entry here instead of a
     * branch: the web ships with the server and can draw whatever the registry composes; the
     * customer app draws what its build declares; the vendor app declares nothing yet, and an
     * empty answer is the honest one — it renders no sections rather than being sent sections it
     * cannot draw.
     *
     * @return array<int, string>
     */
    public function servableToChannel(string $channel, ?ViewerContext $viewer = null): array
    {
        if ($channel === Channel::WEB) {
            return array_keys(app(SectionRegistry::class)->types());
        }

        if ($channel === Channel::VENDOR_APP) {
            return [];
        }

        $viewer ??= new ViewerContext(platform: ViewerContext::PLATFORM_APP);

        return array_values(array_filter(
            array_keys(ComponentLibrary::sections()),
            fn (string $type) => $this->clientHolds($type, $viewer),
        ));
    }

    /**
     * Which channels can draw a type at all, ignoring any one build's declaration.
     *
     * This is what the builder needs to say "the app will not show this" before anything is
     * published, and what a section's channel picker offers.
     *
     * @return array<int, string>
     */
    public function channelsFor(string $type): array
    {
        $channels = [Channel::WEB];

        if ($this->isAppSafe($type)) {
            $channels[] = Channel::CUSTOMER_APP;
        }

        return $channels;
    }

    /**
     * Whether one client can be sent one type.
     *
     * Three independent gates: the app must have a renderer at all, this build's engine must be
     * new enough for it, and — when the client bothered to say — it must list the type.
     */
    public function clientHolds(string $type, ViewerContext $viewer): bool
    {
        $requirement = $this->requirementFor($type);
        if ($requirement === null) {
            return false;
        }

        // A build that reports an engine older than the component needs cannot draw it, even if it lists the type. One that reports none is of the first engine:
        // everything it was ever sent is of that engine, and nothing newer reaches it.
        if (max(1, $viewer->uiEngineVersion) < $requirement['engine']) {
            return false;
        }

        return $viewer->canRender($type) || $viewer->canRender(ComponentLibrary::inTheApp($type));
    }

    /** Whether a client can stand sections around the screens it draws itself. */
    public function drawsAroundItsOwnScreens(ViewerContext $viewer): bool
    {
        return $viewer->channel() === Channel::CUSTOMER_APP && $this->clientHolds(ShopScreens::THE_PAGE, $viewer);
    }

    /**
     * The full component manifest, for the Developer Portal and the builder's diagnostics panel.
     *
     * @return array<int, array{type: string, app: bool, version: ?int, engine: ?int, reason: ?string}>
     */
    public function manifest(): array
    {
        $rows = [];

        foreach (array_keys(app(SectionRegistry::class)->types()) as $type) {
            $requirement = $this->requirementFor($type);

            $rows[] = [
                'type'    => $type,
                'app'     => $requirement !== null,
                'version' => $requirement['version'] ?? null,
                'engine'  => $requirement['engine'] ?? null,
                'reason'  => $this->exclusionReason($type),
            ];
        }

        return $rows;
    }
}
