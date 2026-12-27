<?php

namespace App\Http\Controllers;

use App\Actions\ActivateSkillLoadout;
use App\Actions\SaveSkillLoadout;
use App\Actions\StartSkillResearch;
use App\Http\Presenters\GamePresenter;
use App\Models\SkillLoadout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SkillController extends Controller
{
    public function __construct(private GamePresenter $presenter) {}

    public function research(Request $request, StartSkillResearch $start): JsonResponse
    {
        $data = $request->validate(['skillId' => ['required', 'string', 'max:40']]);
        $player = $request->user()->player;
        $start->execute($player, $data['skillId']);
        $player->refresh();

        return response()->json(['player' => $this->presenter->player($player), 'skills' => $this->presenter->skills($player)]);
    }

    public function saveLoadout(Request $request, int $position, SaveSkillLoadout $save): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:24'],
            'skillIds' => ['present', 'array', 'list', 'max:'.SkillLoadout::MAX_SKILLS],
            'skillIds.*' => ['required', 'string', 'max:40', 'distinct'],
        ]);
        $player = $request->user()->player;
        $save->execute($player, $position, $data['name'], $data['skillIds']);

        return response()->json(['skills' => $this->presenter->skills($player->refresh())]);
    }

    public function activateLoadout(Request $request, ActivateSkillLoadout $activate): JsonResponse
    {
        $data = $request->validate(['position' => ['required', 'integer', 'min:1', 'max:'.SkillLoadout::COUNT]]);
        $player = $request->user()->player;
        $activate->execute($player, (int) $data['position']);

        return response()->json(['skills' => $this->presenter->skills($player->refresh())]);
    }
}
