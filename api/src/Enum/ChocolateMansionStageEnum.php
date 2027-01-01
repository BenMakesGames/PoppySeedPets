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
 * How far a player has gotten through le Manoir de Chocolat. Named for the part that they need to resolve next.
 */
enum ChocolateMansionStageEnum: string implements IExpeditionStage
{
    case Patio = 'patio';
    case Gardens = 'gardens';
    case Interior = 'interior';
    case Attic = 'attic';
    case Vampire = 'vampire';
    case Complete = 'complete';

    public function getDescription(): string
    {
        return match($this)
        {
            self::Patio, self::Gardens => 'Exploring the grounds',
            self::Interior => 'Exploring the manor',
            self::Attic => 'Investigating the attic',
            self::Vampire => 'Hunting the vampire',
            self::Complete => 'Cleared the manor!',
        };
    }

    public function leadsTo(): array
    {
        return match($this)
        {
            self::Patio => [ self::Gardens ],
            self::Gardens => [ self::Interior ],
            self::Interior => [ self::Attic ],
            self::Attic => [ self::Vampire ],
            self::Vampire => [ self::Complete ],
            self::Complete => [],
        };
    }
}
