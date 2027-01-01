<?php
declare(strict_types=1);

/**
 * This file is part of the Poppy Seed Pets API.
 *
 * The Poppy Seed Pets API is free software: you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.
 *
 * The Poppy Seed Pets API is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License along with The Poppy Seed Pets API. If not, see <https://www.gnu.org/licenses/>.
 */

namespace App\Enum;

enum CaerbannogCaveStageEnum: string implements IExpeditionStage
{
    case Unexplored = 'unexplored';
    case BossBunny = 'bossBunny';
    case Complete = 'complete';

    public function getDescription(): string
    {
        return match($this)
        {
            self::Unexplored => 'Looking for the cave',
            self::BossBunny => 'Preparing for a rematch',
            self::Complete => 'Defeated the boss bunny!',
        };
    }

    public function leadsTo(): array
    {
        return match($this)
        {
            self::Unexplored => [ self::BossBunny, self::Complete ],
            self::BossBunny => [ self::Complete ],
            self::Complete => [],
        };
    }
}
