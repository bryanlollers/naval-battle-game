<?php

namespace App\Actions;

use App\Models\Player;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

final readonly class RenamePlayer
{
    public function execute(Player $player, string $name): void
    {
        $player->ensureNotInBattle('name', 'Your player name');
        $nameKey = strtolower($name);
        $taken = ValidationException::withMessages(['name' => 'That player name is already taken.']);

        if (Player::query()->where('name_key', $nameKey)->whereKeyNot($player->id)->exists()) {
            throw $taken;
        }

        try {
            $player->update(['name' => $name, 'name_key' => $nameKey]);
        } catch (UniqueConstraintViolationException) {
            throw $taken;
        }
    }
}
