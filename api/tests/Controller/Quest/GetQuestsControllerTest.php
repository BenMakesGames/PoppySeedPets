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

namespace Controller\Quest;

use App\Controller\Quest\GetQuestsController;
use App\Enum\QuestLocationEnum;
use App\Exceptions\PSPNotUnlockedException;
use App\Service\Clock;
use App\Service\PetActivity\QuestLocation\QuestLocationService;
use App\Service\ResponseService;
use App\Service\UserAccessor;
use App\Tests\InMemoryDatabaseTestCase;

/**
 * JUSTIFICATION: The pet on a quest's card only shows up once a quest has been completed, which takes a long time to do by
 * hand, and serialization groups fail silently, by leaving things out.
 */
class GetQuestsControllerTest extends InMemoryDatabaseTestCase
{
    public function testQuestsShowThePetThatCompletedThem(): void
    {
        $alice = $this->createUser('Alice');
        $bob = $this->createUser('Bob');
        $pet = $this->createPet('Apple', $alice);
        $this->em->flush();

        $service = new QuestLocationService($this->em, new Clock());
        $service->complete($service->beginExpedition($alice, QuestLocationEnum::ChocolateMansion), 6, $pet);
        $service->advance($service->beginExpedition($bob, QuestLocationEnum::ChocolateMansion), 2);
        $this->em->flush();

        $this->logIn($alice);
        $quests = $this->getQuests();

        self::assertCount(1, $quests, 'Players must only see their own quests.');
        self::assertSame('Le Manoir de Chocolat', $quests[0]['name']);
        self::assertSame(1, $quests[0]['expeditions']);
        self::assertIsArray($quests[0]['completedBy']);
        self::assertSame('Apple', $quests[0]['completedBy']['name']);

        // everything the webapp needs to draw the pet:
        foreach([ 'id', 'colorA', 'colorB', 'scale', 'species', 'merits' ] as $key)
            self::assertArrayHasKey($key, $quests[0]['completedBy']);
    }

    public function testRequiresQuestsToBeUnlocked(): void
    {
        $alice = $this->createUser('Alice');
        $this->em->flush();
        $this->logIn($alice);

        $this->expectException(PSPNotUnlockedException::class);
        $this->getQuests();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getQuests(): array
    {
        /** @var ResponseService $responseService */
        $responseService = self::getContainer()->get(ResponseService::class);
        /** @var UserAccessor $userAccessor */
        $userAccessor = self::getContainer()->get(UserAccessor::class);

        $response = new GetQuestsController()->getQuests($responseService, $this->em, $userAccessor);

        /** @var array{data: list<array<string, mixed>>} $data */
        $data = json_decode((string)$response->getContent(), true, flags: JSON_THROW_ON_ERROR);

        return $data['data'];
    }
}
