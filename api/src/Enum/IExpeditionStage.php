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
 * How far a player has gotten through an expedition location.
 *
 * The values are saved in the database, so they must not be changed without a migration. The order of the cases means
 * nothing; leadsTo() is what decides how a player gets from one to another.
 */
interface IExpeditionStage extends \BackedEnum
{
    /**
     * What the player's pets are currently up to. (Be careful not to spoil things that the pets haven't discovered yet!)
     */
    public function getDescription(): string;

    /**
     * @return list<self> the stages that a player can advance to from this one
     */
    public function leadsTo(): array;
}
