<?php

namespace App\Http\Controllers\Roles\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\ReferenceData\ReferenceDataHub;
use Illuminate\Http\Request;

class ReferenceDataHubController extends Controller
{
    public function __invoke(Request $request, ReferenceDataHub $hub)
    {
        $sections = $hub->visibleSections($request->user());
        abort_if($sections === [], 403);

        return view('pages.admin.reference-data.index', compact('sections'));
    }
}
