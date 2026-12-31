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

namespace Command;

use App\Command\IncreaseTimeCommand;
use App\Entity\Pet;
use App\Entity\User;
use App\Tests\InMemoryDatabaseTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * JUSTIFICATION: Every pet depends on this command to be able to do anything, and it runs unattended, so mistakes could go
 * unnoticed.
 */
class IncreaseTimeCommandTest extends InMemoryDatabaseTestCase
{
    public function testPetsStopGainingActivityTimeOnceTheirOwnerIsAway(): void
    {
        $active = $this->createPetWithOwnerLastActive('Alice', '-2 days -23 hours');
        $away = $this->createPetWithOwnerLastActive('Bob', '-3 days -1 hour');

        new CommandTester(new IncreaseTimeCommand($this->em))->execute([]);

        self::assertSame([ 101, 101 ], $this->getActivityTimeAndSocialEnergy($active));
        self::assertSame([ 100, 101 ], $this->getActivityTimeAndSocialEnergy($away), 'Only social energy should increase.');
    }

    public function testTimeIsCappedAt48Hours(): void
    {
        $pet = $this->createPetWithOwnerLastActive('Alice', 'now', 2880);

        new CommandTester(new IncreaseTimeCommand($this->em))->execute([]);

        self::assertSame([ 2880, 2880 ], $this->getActivityTimeAndSocialEnergy($pet));
    }

    private function createPetWithOwnerLastActive(string $ownerName, string $lastActivity, int $time = 100): Pet
    {
        $owner = $this->createUser($ownerName);
        $pet = $this->createPet($ownerName . '\'s Pet', $owner);

        // there's no setter that accepts a date
        new \ReflectionProperty(User::class, 'lastActivity')->setValue($owner, new \DateTimeImmutable($lastActivity));

        $pet->getHouseTime()->setActivityTime($time)->setSocialEnergy($time);

        $this->em->flush();

        return $pet;
    }

    /**
     * @return array{int, int}
     */
    private function getActivityTimeAndSocialEnergy(Pet $pet): array
    {
        $houseTime = $pet->getHouseTime();
        $this->em->refresh($houseTime);

        return [ $houseTime->getActivityTime(), $houseTime->getSocialEnergy() ];
    }
}
