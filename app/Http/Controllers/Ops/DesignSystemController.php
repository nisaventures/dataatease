<?php

namespace App\Http\Controllers\Ops;

use App\Http\Controllers\Controller;
use App\Models\Country;
use Illuminate\View\View;

/**
 * Living style guide for the Liquid Glass design system, so every component
 * can be reviewed in one place as the parts are built.
 */
class DesignSystemController extends Controller
{
    public function index(): View
    {
        return view('ops.design-system');
    }

    /** Preview of the applicant-facing layout (the real flow arrives in Part 3). */
    public function applicant(): View
    {
        return view('applicant.preview', [
            'countries' => Country::forSelect()->get(['code', 'name']),
        ]);
    }
}
