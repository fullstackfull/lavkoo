<?php

namespace App\Http\Controllers\Admin\Odoo;

use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Matching\MatchingRefused;
use App\Services\Odoo\Matching\MatchingScopes;
use Closure;
use Devrabiul\ToastMagic\Facades\ToastMagic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What the pages of the matching centre share: which company is looked at, and how a refusal is said. */
trait ReadsOneCompany
{
    public function __construct(private readonly MatchingScopes $scopes)
    {
    }

    private function scope(int $number): OdooScope
    {
        return $this->scopes->visibleById($number) ?? abort(404);
    }

    /** The company the address asks for, else the first one; null while no company of this employee is connected. */
    private function asked(Request $request): ?OdooScope
    {
        return $request->filled('scope') ? $this->scope($request->integer('scope')) : (array_values($this->scopes->visible())[0] ?? null);
    }

    /** @return array<string, mixed> what every page of the centre is given */
    private function shared(?OdooScope $scope): array
    {
        return [
            'scope' => $scope,
            'companies' => array_map($this->scopes->nameOf(...), $this->scopes->visible()),
            'isOn' => $scope !== null && $this->scopes->isOn($scope),
        ];
    }

    private function carryOut(Closure $work, string $done): RedirectResponse
    {
        try {
            $answer = $work();
        } catch (MatchingRefused $refused) {
            ToastMagic::error($refused->getMessage());

            return back()->withInput();
        }
        ToastMagic::success($done);

        return $answer instanceof RedirectResponse ? $answer : back();
    }

    private function by(): int
    {
        return (int) auth('admin')->id();
    }
}
