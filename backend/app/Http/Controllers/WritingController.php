<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class WritingController extends Controller
{
    public function check(Request $request)
    {
        $text = $request->input('text');

        $response = Http::asForm()->post('http://127.0.0.1:8010/v2/check', [
            'text' => $text,
            'language' => 'en-US',
        ]);

        return response()->json($response->json());
    }
}
