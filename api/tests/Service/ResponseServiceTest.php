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

namespace Service;

use App\Entity\Item;
use App\Entity\Merit;
use App\Entity\Pet;
use App\Entity\PetSpecies;
use App\Entity\User;
use App\Enum\FlavorEnum;
use App\Enum\PetPregnancyStyleEnum;
use App\Functions\PetActivityLogFactory;
use App\Service\PetFactory;
use App\Service\ResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * JUSTIFICATION: Nearly every endpoint responds through ResponseService. When it stopped saving changes for players
 * with no unread logs, some actions appeared to work, but were silently lost.
 *
 * Uses an in-memory SQLite database, so that it can run in CI, and never touches your local database.
 *
 * @requires extension pdo_sqlite
 */
class ResponseServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private string $originalDatabaseUrl;
    private PetSpecies $species;

    protected function setUp(): void
    {
        $databaseUrl = $_ENV['DATABASE_URL'];
        assert(is_string($databaseUrl));

        $this->originalDatabaseUrl = $databaseUrl;
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = 'sqlite:///:memory:';

        self::bootKernel();

        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em = $em;

        $createSchemaSql = new SchemaTool($this->em)->getCreateSchemaSql($this->em->getMetadataFactory()->getAllMetadata());

        foreach($createSchemaSql as $sql)
        {
            // SQLite wants index names to be unique across ALL tables; ours aren't, and these tests don't need indexes
            if(preg_match('/^CREATE (UNIQUE )?INDEX/', $sql) !== 1)
                $this->em->getConnection()->executeStatement($sql);
        }

        $this->species = $this->createSpecies();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $this->originalDatabaseUrl;
    }

    public function testSavesChangesEvenWhenThereAreNoUnreadLogs(): void
    {
        $alice = $this->createUser('Alice');
        $this->em->flush();

        $alice->setName('Alicia');

        self::assertSame([], $this->getActivityShownTo($alice));

        $this->em->clear();

        self::assertSame('Alicia', $this->em->find(User::class, $alice->getId())?->getName());
    }

    public function testSharedLogIsShownOnceToEachOwner(): void
    {
        $alice = $this->createUser('Alice');
        $bob = $this->createUser('Bob');

        $pets = [ $this->createPet('Apple', $alice), $this->createPet('Apricot', $alice), $this->createPet('Berry', $bob) ];

        PetActivityLogFactory::createUnreadGroupLog($this->em, $pets, 'They all hung out.');

        $this->em->flush();

        // Alice has two pets on the log, but should only see it once. her seeing it must not mark it as read for Bob.
        self::assertSame([ 'They all hung out.' ], $this->getActivityShownTo($alice));
        self::assertSame([ 'They all hung out.' ], $this->getActivityShownTo($bob));

        self::assertSame([], $this->getActivityShownTo($alice));
        self::assertSame([], $this->getActivityShownTo($bob));
    }

    private function createUser(string $name): User
    {
        $user = new User($name, $name . '@example.com');
        $user->setPassword('not a real password');
        $user->setLastActivity();

        $this->em->persist($user);

        return $user;
    }

    private function createSpecies(): PetSpecies
    {
        $sheds = new Item()->setName('Fluff');

        $species = new PetSpecies()
            ->setName('Test Species')
            ->setNameSort('Test Species')
            ->setFamily('test')
            ->setImage('test')
            ->setDescription('')
            ->setHandX(0.5)
            ->setHandY(0.5)
            ->setHandAngle(0)
            ->setFlipX(false)
            ->setHandBehind(false)
            ->setHatX(0.5)
            ->setHatY(0.5)
            ->setHatAngle(0)
            ->setAvailableFromPetShelter(false)
            ->setAvailableFromBreeding(false)
            ->setPregnancyStyle(PetPregnancyStyleEnum::Egg)
        ;

        // there's no setter for this one
        new \ReflectionProperty(PetSpecies::class, 'sheds')->setValue($species, $sheds);

        $this->em->persist($sheds);
        $this->em->persist($species);

        return $species;
    }

    private function createPet(string $name, User $owner): Pet
    {
        $merit = new Merit()->setName($name . ' Merit')->setDescription('');

        $this->em->persist($merit);

        /** @var PetFactory $petFactory */
        $petFactory = self::getContainer()->get(PetFactory::class);

        return $petFactory->createPet($owner, $name, $this->species, '000000', 'ffffff', FlavorEnum::Fruity, $merit);
    }

    /**
     * @return string[] the text of each activity log in the response
     */
    private function getActivityShownTo(User $user): array
    {
        /** @var TokenStorageInterface $tokenStorage */
        $tokenStorage = self::getContainer()->get('security.token_storage');
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main'));

        /** @var ResponseService $responseService */
        $responseService = self::getContainer()->get(ResponseService::class);

        /** @var array{activity?: array{entry: string}[]} $data */
        $data = json_decode((string)$responseService->success()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        return array_column($data['activity'] ?? [], 'entry');
    }
}
