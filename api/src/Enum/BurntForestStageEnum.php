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

enum BurntForestStageEnum: int
{
    case Ashes = 1;
    case WoundedFairy = 2;
    case BurningTree = 3;
    case Tentacles = 4;
    case Crater = 5;
    case Tear = 6;
    case Complete = 7;

    public function getDescription(): string
    {
        return match($this)
        {
            self::Ashes => 'Searching the ashes',
            self::WoundedFairy => 'Healing a wounded fairy',
            self::BurningTree => 'Following the smoke',
            self::Tentacles => 'Heading for the center of the forest',
            self::Crater => 'Tracking the flaming tentacles',
            self::Tear => 'Closing the tear in reality',
            self::Complete => 'Saved the forest!',
        };
    }
}
