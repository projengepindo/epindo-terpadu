<?php

namespace App\Observers;

use App\Services\RealtimeNotifier;
use Illuminate\Database\Eloquent\Model;

/**
 * Observer generik: kirim event WebSocket setiap model berubah.
 */
class RealtimeObserver
{
    public function created(Model $model): void
    {
        RealtimeNotifier::modelChanged($model, 'created');
    }

    public function updated(Model $model): void
    {
        // Jangan kirim notifikasi bila save() tidak mengubah kolom apa pun.
        if (empty($model->getChanges())) {
            return;
        }

        RealtimeNotifier::modelChanged($model, 'updated');
    }

    public function deleted(Model $model): void
    {
        RealtimeNotifier::modelChanged($model, 'deleted');
    }
}
