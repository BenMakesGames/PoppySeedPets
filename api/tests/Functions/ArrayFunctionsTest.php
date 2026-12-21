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

namespace Functions;

use App\Functions\ArrayFunctions;
use PHPUnit\Framework\TestCase;

/**
 * JUSTIFICATION: Lists of items and pets are shown to players all over the game, and it's easy to get the commas wrong.
 */
class ArrayFunctionsTest extends TestCase
{
    /**
     * @dataProvider provideLists
     * @param string[] $items
     */
    public function testListNice(array $items, string $lastSeparator, string $expected): void
    {
        self::assertSame($expected, ArrayFunctions::list_nice($items, lastSeparator: $lastSeparator));
    }

    /**
     * @return array<string, array{string[], string, string}>
     */
    public static function provideLists(): array
    {
        return [
            'nothing' => [ [], ', and ', '' ],
            'one' => [ [ 'Apple' ], ', and ', 'Apple' ],
            'two have no comma' => [ [ 'Apple', 'Berry' ], ', and ', 'Apple and Berry' ],
            'two, with "or"' => [ [ 'Apple', 'Berry' ], ', or ', 'Apple or Berry' ],
            'three have an Oxford comma' => [ [ 'Apple', 'Berry', 'Cherry' ], ', and ', 'Apple, Berry, and Cherry' ],
            'other separators are left alone' => [ [ 'strong', 'very boozy' ], ', but ', 'strong, but very boozy' ],
        ];
    }
}
