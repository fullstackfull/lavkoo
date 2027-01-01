<?php

namespace App\Http\Controllers\Admin\Odoo;

use App\Http\Controllers\Controller;
use App\Models\Odoo\OdooLink;
use App\Services\Fulfillment\Support\SafeToast;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Engine\Centre;
use App\Services\Odoo\Engine\OdooStoppedHere;
use App\Services\Odoo\Engine\ScopeBook;
use App\Services\Odoo\Engine\Ties;
use App\Services\Odoo\Engine\Words;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** What of the shop is which record of Odoo: proposals to be looked through, ties made one by one or all that were ticked, and ties taken back. */
class TieController extends Controller
{
    private const PROPOSALS = 50;

    private const TIED_OF_A_PAGE = 30;

    public function __construct(private readonly Ties $ties, private readonly ScopeBook $scopes, private readonly Centre $centre)
    {
    }

    public function index(Request $request): View
    {
        $asked = $request->validate(['stream' => ['nullable', 'integer'], 'part' => ['nullable', 'string', 'max:120'], 'search' => ['nullable', 'string', 'max:120']]);
        $streams = $this->centre->streams();
        $parts = $this->ties->parts();
        $scope = $this->scopes->byId((int) ($asked['stream'] ?? $streams[0]['row']->id ?? 0));
        $chosen = isset($parts[$asked['part'] ?? '']) ? $asked['part'] : array_key_first($parts);
        $part = $parts[$chosen] ?? null;
        [$proposals, $stopped] = [[], null];
        if ($scope !== null && $part !== null) {
            try {
                $proposals = $part->untied($scope, trim((string) ($asked['search'] ?? '')), self::PROPOSALS);
            } catch (OdooStoppedHere $refused) {
                $stopped = $refused->reason;
            }
        }

        return view('admin-views.odoo.engine.ties', [
            'streams' => $streams, 'scope' => $scope, 'parts' => $parts, 'chosen' => $chosen, 'search' => (string) ($asked['search'] ?? ''), 'proposals' => $proposals, 'stopped' => $stopped,
            'tied' => $scope === null ? null : OdooLink::query()->where('scope_id', $scope->id)->when($part !== null, static fn ($query) => $query->where('local_type', $part->type())->where('model', $part->model()))
                ->when(filled($asked['search'] ?? null), static fn ($query) => $query->where(static fn ($either) => $either->where('local_id', trim($asked['search']))->orWhere('remote_id', (int) $asked['search'])))
                ->orderByDesc('id')->paginate(self::TIED_OF_A_PAGE)->withQueryString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $asked = $request->validate([
            'stream' => ['required', 'integer'], 'part' => ['required', 'string'],
            'pairs' => ['required', 'array', 'max:' . self::PROPOSALS], 'pairs.*.tie' => ['nullable', 'boolean'],
            'pairs.*.id' => ['required', 'string', 'max:64'], 'pairs.*.line' => ['nullable', 'string', 'max:64'], 'pairs.*.remote' => ['nullable', 'integer', 'min:1'],
        ]);
        $part = $this->ties->parts()[$asked['part']] ?? abort(404);
        $scope = $this->scopes->byId((int) $asked['stream']) ?? abort(404);
        $pairs = array_values(array_map(
            static fn (array $pair): array => ['id' => $pair['id'], 'line' => (string) ($pair['line'] ?? ''), 'remote' => (int) $pair['remote']],
            array_filter($asked['pairs'], static fn (array $pair): bool => !empty($pair['tie']) && !empty($pair['remote'])),
        ));
        if ($pairs === []) {
            SafeToast::warning(translate('odoo_nothing_was_ticked'));

            return back();
        }
        try {
            $this->say($this->ties->tie(scope: $scope, part: $part, pairs: $pairs, adminId: (int) auth('admin')->id()));
        } catch (OdooStoppedHere $stopped) {
            SafeToast::warning(translate('odoo_it_did_not_happen'), Words::reason($stopped->reason) ?? $stopped->reason);
        }

        return back();
    }

    public function destroy(Request $request, int $tie): RedirectResponse
    {
        $asked = $request->validate(['reason' => ['required', 'string', 'max:190']]);
        abort_unless($this->ties->untie(linkId: $tie, adminId: (int) auth('admin')->id(), reason: $asked['reason']), 404);
        SafeToast::success(translate('odoo_the_tie_is_undone'));

        return back();
    }

    /** @param array{tied: int, refused: array<string, string>} $done */
    private function say(array $done): void
    {
        if ($done['tied'] > 0) {
            SafeToast::success(translate('odoo_tied') . ': ' . $done['tied']);
        }
        if ($done['refused'] !== []) {
            SafeToast::warning(translate('odoo_not_tied') . ': ' . count($done['refused']), sideBySide(array_map(
                static fn (string|int $id, string $why): string => $id . ': ' . (Words::reason($why) ?? $why), array_keys($done['refused']), $done['refused'],
            )));
        }
    }
}
