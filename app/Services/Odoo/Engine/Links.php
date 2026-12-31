<?php

namespace App\Services\Odoo\Engine;

use App\Models\Odoo\OdooLink;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRef;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;

class Links implements LinkBook
{
    public function remoteOf(OdooScope $scope, LocalRef $local, string $model): ?RemoteRef
    {
        $id = $this->here($scope, $local, $model)->value('remote_id');

        return $id === null ? null : new RemoteRef(model: $model, id: (int) $id);
    }

    public function localOf(OdooScope $scope, RemoteRef $remote, string $type): ?LocalRef
    {
        $link = $this->there($scope, $remote, $type)->first(['local_id', 'local_line']);

        return $link === null ? null : new LocalRef(type: $type, id: $link->local_id, line: $link->local_line);
    }

    public function tie(OdooScope $scope, LocalRef $local, RemoteRef $remote, array $agreed = []): void
    {
        $link = $this->here($scope, $local, $remote->model)->first();
        if ($link === null) {
            try {
                OdooLink::query()->create([
                    'scope_id' => $scope->id, 'local_type' => $local->type, 'local_id' => $local->id, 'local_line' => $local->line,
                    'model' => $remote->model, 'remote_id' => $remote->id, 'agreed' => $agreed === [] ? null : $agreed, 'agreed_at' => $agreed === [] ? null : now(),
                ]);

                return;
            } catch (UniqueConstraintViolationException) {
                // Either the very same tie, made by another run at the same moment, or one of the two belongs to a third record.
                $link = $this->here($scope, $local, $remote->model)->first();
            }
        }
        if ($link?->remote_id !== $remote->id) {
            throw new AlreadyTied(local: $local, remote: $remote);
        }
        if ($agreed !== []) {
            $link->update(['agreed' => array_merge($link->agreed ?? [], $agreed), 'agreed_at' => now()]);
        }
    }

    public function lastAgreed(OdooScope $scope, LocalRef $local, string $model): array
    {
        return $this->here($scope, $local, $model)->first()?->agreed ?? [];
    }

    private function here(OdooScope $scope, LocalRef $local, string $model): Builder
    {
        return OdooLink::query()->where('scope_id', $scope->id)->where('model', $model)
            ->where('local_type', $local->type)->where('local_id', $local->id)->where('local_line', $local->line);
    }

    private function there(OdooScope $scope, RemoteRef $remote, string $type): Builder
    {
        return OdooLink::query()->where('scope_id', $scope->id)->where('model', $remote->model)->where('remote_id', $remote->id)->where('local_type', $type);
    }
}
