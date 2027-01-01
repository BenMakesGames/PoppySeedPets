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

namespace Controller\Expedition;

use App\Controller\Expedition\GetExpeditionsController;
use App\Enum\ChocolateMansionStageEnum;
use App\Enum\ExpeditionLocationEnum;
use App\Exceptions\PSPNotUnlockedException;
use App\Service\Clock;
use App\Service\PetActivity\Expedition\ExpeditionLocationService;
use App\Service\ResponseService;
use App\Service\UserAccessor;
use App\Tests\InMemoryDatabaseTestCase;

/**
 * JUSTIFICATION: The pet on a card only shows up once a location has been completed, which takes a long time to do by
 * hand, and serialization groups fail silently, by leaving things out.
 */
class GetExpeditionsControllerTest extends InMemoryDatabaseTestCase
{
    public function testLocationsShowThePetThatCompletedThem(): void
    {
        $alice = $this->createUser('Alice');
        $bob = $this->createUser('Bob');
        $pet = $this->createPet('Apple', $alice);
        $this->em->flush();

        $service = new ExpeditionLocationService($this->em, new Clock());
        $progress = $service->beginExpedition($alice, ExpeditionLocationEnum::ChocolateMansion);
        $this->skipToStage($progress, ChocolateMansionStageEnum::Vampire);
        $service->complete($progress, ChocolateMansionStageEnum::Complete, $pet);
        $service->advance($service->beginExpedition($bob, ExpeditionLocationEnum::ChocolateMansion), ChocolateMansionStageEnum::Gardens);
        $this->em->flush();

        $this->logIn($alice);
        $expeditions = $this->getExpeditions();

        self::assertCount(1, $expeditions, 'Players must only see their own expeditions.');
        self::assertSame('Le Manoir de Chocolat', $expeditions[0]['name']);
        self::assertSame('Cleared the manor!', $expeditions[0]['status']);
        self::assertSame(1, $expeditions[0]['timesLed']);
        self::assertIsArray($expeditions[0]['completedBy']);
        self::assertSame('Apple', $expeditions[0]['completedBy']['name']);

        // everything the webapp needs to draw the pet:
        foreach([ 'id', 'colorA', 'colorB', 'scale', 'species', 'merits' ] as $key)
            self::assertArrayHasKey($key, $expeditions[0]['completedBy']);
    }

    public function testRequiresExpeditionsToBeUnlocked(): void
    {
        $alice = $this->createUser('Alice');
        $this->em->flush();
        $this->logIn($alice);

        $this->expectException(PSPNotUnlockedException::class);
        $this->getExpeditions();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function getExpeditions(): array
    {
        /** @var ResponseService $responseService */
        $responseService = self::getContainer()->get(ResponseService::class);
        /** @var UserAccessor $userAccessor */
        $userAccessor = self::getContainer()->get(UserAccessor::class);

        $response = new GetExpeditionsController()->getExpeditions($responseService, $this->em, $userAccessor);

        /** @var array{data: list<array<string, mixed>>} $data */
        $data = json_decode((string)$response->getContent(), true, flags: JSON_THROW_ON_ERROR);

        return $data['data'];
    }
}
