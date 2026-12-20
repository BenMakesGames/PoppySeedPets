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
namespace App\Enum;

/**
 * Things that can be going on in the Greenhouse in place of weeds.
 *
 * Each needs an arm in ResolveEventController, and to be rendered by the webapp's greenhouse.component.html.
 */
enum GreenhouseEventEnum: string
{
    case Goat = 'goat';
    case GravitationalWaves = 'gravitational-waves';
    case OldMechanism = 'old-mechanism';
    case Meteorite = 'meteorite';
}
