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

namespace App\Service\Filter;

use App\Entity\PetActivityLog;
use App\Exceptions\PSPFormValidationException;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectRepository;

class PetActivityLogsFilterService implements FilterServiceInterface
{
    /** @use FilterService<PetActivityLog> */
    use FilterService;

    public const int PageSize = 20;

    private readonly ObjectRepository $repository;

    public function __construct(ManagerRegistry $doctrine)
    {
        $this->repository = $doctrine->getRepository(PetActivityLog::class, 'readonly');

        $this->filterer = new Filterer(
            self::PageSize,
            [
                'id' => [ 'l.id' => 'desc' ], // first one is the default
                'interestingness' => [ 'l.interestingness' => 'desc' ],
            ],
            [
                'pet' => $this->filterPet(...),
                'date' => $this->filterDate(...),
                'user' => $this->filterUser(...),
                'tags' => $this->filterTags(...),
            ]
        );
    }

    public function createQueryBuilder(): QueryBuilder
    {
        return $this->repository->createQueryBuilder('l');
    }

    public function filterDate(QueryBuilder $qb, mixed $value): void
    {
        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $value);

        if($date === false)
            throw new PSPFormValidationException('"date" must be in yyyy-mm-dd format.');

        $date = $date->setTime(0, 0, 0);

        $this->filterer->setPageSize(200);

        $qb
            ->andWhere('l.createdOn >= :date')
            ->andWhere('l.createdOn < :datePlus1')
            ->setParameter('date', $date->format('Y-m-d 00:00:00'))
            ->setParameter('datePlus1', $date->modify('+1 day')->format('Y-m-d 00:00:00'))
        ;
    }

    // pet & user filters use EXISTS subqueries, rather than joins, so that a log shared by several of the
    // matching pets is still only returned once.

    public function filterPet(QueryBuilder $qb, mixed $value): void
    {
        $qb
            ->andWhere('EXISTS (
                SELECT 1 FROM App\Entity\PetActivityLogPet petFilterLogPet
                WHERE petFilterLogPet.log = l AND petFilterLogPet.pet = :pet
            )')
            ->setParameter('pet', (int)$value)
        ;
    }

    public function filterUser(QueryBuilder $qb, mixed $value): void
    {
        $ownerCondition = is_array($value)
            ? 'userFilterPet.owner IN (:userId)'
            : 'userFilterPet.owner = :userId';

        $qb
            ->andWhere('EXISTS (
                SELECT 1 FROM App\Entity\PetActivityLogPet userFilterLogPet
                JOIN userFilterLogPet.pet userFilterPet
                WHERE userFilterLogPet.log = l AND ' . $ownerCondition . '
            )')
            ->setParameter('userId', $value)
        ;
    }

    public function filterTags(QueryBuilder $qb, mixed $value): void
    {
        if(!in_array('tags', $qb->getAllAliases()))
            $qb->innerJoin('l.tags', 'tags');

        if(is_array($value))
            $qb->andWhere('tags.title IN (:tags)');
        else
            $qb->andWhere('tags.title=:tags');

        $qb->setParameter('tags', $value);
    }

    function applyResultCache(Query $qb, string $cacheKey): Query
    {
        return $qb;
    }

    public function allowedPageSizes(): array
    {
        return [ self::PageSize ];
    }
}
