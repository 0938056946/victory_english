<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\ExercisePart;

class ExercisePartController extends Controller
{
    public function index()
    {
        $parts = ExercisePart::select('id', 'name')->get();
        return response()->json($parts);
    }
}
