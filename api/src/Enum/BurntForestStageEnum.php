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

enum BurntForestStageEnum: string implements IExpeditionStage
{
    case Ashes = 'ashes';
    case WoundedFairy = 'woundedFairy';
    case BurningTree = 'burningTree';
    case Tentacles = 'tentacles';
    case Crater = 'crater';
    case Tear = 'tear';
    case Complete = 'complete';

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

    public function leadsTo(): array
    {
        return match($this)
        {
            self::Ashes => [ self::WoundedFairy ],
            self::WoundedFairy => [ self::BurningTree ],
            self::BurningTree => [ self::Tentacles ],
            self::Tentacles => [ self::Crater ],
            self::Crater => [ self::Tear ],
            self::Tear => [ self::Complete ],
            self::Complete => [],
        };
    }
}
