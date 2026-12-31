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

/**
 * Places that pets explore in groups, making progress on behalf of the player whose pet led the way.
 */
enum ExpeditionLocationEnum: string
{
    case ChocolateMansion = 'chocolateMansion';
    case BurntForest = 'burntForest';

    public function getName(): string
    {
        return match($this)
        {
            self::ChocolateMansion => 'Le Manoir de Chocolat',
            self::BurntForest => 'The Burnt Forest',
        };
    }

    /**
     * The name of a field guide picture.
     */
    public function getImage(): string
    {
        return match($this)
        {
            self::ChocolateMansion => 'manoir-chocolat',
            self::BurntForest => 'burnt-forest',
        };
    }

    /**
     * What the player's pets are currently up to. (Be careful not to spoil things that the pets haven't discovered yet!)
     */
    public function describeStage(int $stage): string
    {
        return match($this)
        {
            self::ChocolateMansion => ChocolateMansionStageEnum::from($stage)->getDescription(),
            self::BurntForest => BurntForestStageEnum::from($stage)->getDescription(),
        };
    }

    /**
     * The tag (from PetActivityLogTagEnum) that every activity log about this location has.
     */
    public function getActivityLogTag(): string
    {
        return match($this)
        {
            self::ChocolateMansion => PetActivityLogTagEnum::Le_Manoir_de_Chocolat,
            self::BurntForest => PetActivityLogTagEnum::Location_The_Burnt_Forest,
        };
    }
}
