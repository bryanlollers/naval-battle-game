<?php

namespace App\Http\Controllers;

use App\Http\Presenters\GamePresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GameController extends Controller
{
    public function show(Request $request, GamePresenter $presenter): JsonResponse
    {
        return response()->json($presenter->game($request->user()->player));
    }
}
