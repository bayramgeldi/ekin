<?php

namespace App\Http\Controllers;

use App\Services\PlantLookup;
use Illuminate\Http\Request;

class PlantLookupController extends Controller
{
    /** Details, a summary and a licensed photo for a plant name, from open data. Never fails the app: an upstream outage is status "unavailable". */
    public function show(Request $r, PlantLookup $lookup)
    {
        $v = $r->validate(['q' => 'required|string|min:2|max:60']);
        $result = $lookup->lookup($v['q']);

        return response()->json($result)->header('Cache-Control', $result['status'] === 'unavailable' ? 'no-store' : 'private, max-age=3600');
    }
}
