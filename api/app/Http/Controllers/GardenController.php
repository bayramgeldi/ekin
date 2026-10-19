<?php

namespace App\Http\Controllers;

use App\Models\Space;
use Illuminate\Http\Request;

class GardenController extends Controller
{
    public function catalogue()
    {
        return config('garden.species');
    }

    /** Open soil checks plus the last month of completed ones; older history stays in the database. */
    public function show(Request $r)
    {
        $spaces = Space::where('user_id', $r->user()->id)->with(['plants.tasks' => fn ($q) => $q
            ->where(fn ($w) => $w->whereNull('completed_at')->orWhere('completed_at', '>=', now()->subDays(30)))
            ->orderBy('due_at')])->get();

        return ['user' => $r->user(), 'spaces' => $spaces];
    }
}
