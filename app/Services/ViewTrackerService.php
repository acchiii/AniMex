<?php

namespace App\Services;

use App\Models\UserView;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;

class ViewTrackerService
{
    public function track(Model $viewable): void
    {
        $userId = Auth::id();
        if ($userId === null) {
            return;
        }

        try {
            $view = UserView::firstOrCreate([
                'user_id' => $userId,
                'viewable_type' => $viewable->getMorphClass(),
                'viewable_id' => $viewable->getKey(),
            ]);
        } catch (QueryException $e) {
            return;
        }

        if ($view->wasRecentlyCreated) {
            $viewable->increment('views_count');
        }
    }
}
