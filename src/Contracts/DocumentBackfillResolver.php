<?php

namespace Eii\DocumentVault\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

interface DocumentBackfillResolver
{
    /**
     * Select the model records to include in the backfill.
     */
    public function query(): Builder;

    /**
     * Generate and return the document contents for one model.
     */
    public function contents(Model $model): string;

    /**
     * Return the original filename for the archived document.
     */
    public function filename(Model $model): string;

    /**
     * Return point-in-time model data stored in the revision snapshot.
     */
    public function snapshot(Model $model): array;

    /**
     * Return application-specific archive metadata.
     */
    public function metadata(Model $model): array;
}
