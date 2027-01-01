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

namespace App\Tests;

use App\Entity\Item;
use App\Entity\Merit;
use App\Entity\Pet;
use App\Entity\PetSpecies;
use App\Entity\User;
use App\Entity\UserExpeditionLocation;
use App\Enum\FlavorEnum;
use App\Enum\IExpeditionStage;
use App\Enum\PetPregnancyStyleEnum;
use App\Functions\UserQuestRepository;
use App\Service\PetFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Uses an in-memory SQLite database, so that tests can run in CI, and never touch your local database.
 *
 * Requires the pdo_sqlite extension. If it's missing, these tests fail, rather than being skipped: PHPUnit reports a run
 * with skipped tests as "OK", which makes it too easy to believe that they passed.
 */
abstract class InMemoryDatabaseTestCase extends KernelTestCase
{
    protected EntityManagerInterface $em;
    private string $originalDatabaseUrl;
    private PetSpecies $species;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        if(!extension_loaded('pdo_sqlite'))
            self::fail('These tests require the pdo_sqlite extension. Enable it in your php.ini, or run: php -d extension=pdo_sqlite vendor/bin/phpunit');
    }

    protected function setUp(): void
    {
        $databaseUrl = $_ENV['DATABASE_URL'];
        assert(is_string($databaseUrl));

        $this->originalDatabaseUrl = $databaseUrl;
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = 'sqlite:///:memory:';

        // this cache outlives the database, and every test's users have the same IDs
        new \ReflectionClass(UserQuestRepository::class)->setStaticPropertyValue('userQuestPerRequestCache', []);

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

    protected function createUser(string $name): User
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

    protected function createPet(string $name, User $owner): Pet
    {
        $merit = new Merit()->setName($name . ' Merit')->setDescription('');

        $this->em->persist($merit);

        /** @var PetFactory $petFactory */
        $petFactory = self::getContainer()->get(PetFactory::class);

        return $petFactory->createPet($owner, $name, $this->species, '000000', 'ffffff', FlavorEnum::Fruity, $merit);
    }

    /**
     * Sets a stage directly, ignoring the stages that lead up to it.
     */
    protected function skipToStage(UserExpeditionLocation $progress, IExpeditionStage $stage): void
    {
        new \ReflectionProperty(UserExpeditionLocation::class, 'stage')->setValue($progress, $stage->value);
    }

    protected function logIn(User $user): void
    {
        /** @var TokenStorageInterface $tokenStorage */
        $tokenStorage = self::getContainer()->get('security.token_storage');
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main'));
    }
}
