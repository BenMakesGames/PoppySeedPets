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

namespace App\Service;

use App\Entity\Aura;
use App\Entity\Enchantment;
use App\Entity\Inventory;
use App\Entity\Item;
use App\Entity\Pet;
use App\Entity\PetActivityLog;
use App\Entity\PetActivityLogItem;
use App\Entity\PetActivityLogPet;
use App\Entity\PetActivityLogTag;
use App\Entity\User;
use App\Enum\PetActivityLogInterestingness;
use App\Enum\SerializationGroupEnum;
use App\Functions\ArrayFunctions;
use App\Functions\NormalizerHelpers;
use App\Functions\UserMenuFunctions;
use App\Model\PetChangesSummary;
use App\Model\ReceivedItem;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use App\Functions\JsonResponseFactory;

class ResponseService
{
    /** @var FlashMessage[] */ private array $flashMessages = [];
    private ?string $gotStuffTitle = null;
    /** @var string[] */ private array $gotStuffMessages = [];
    /** @var ReceivedItem[] */ private array $receivedItems = [];
    private int $receivedMoneys = 0;
    private int $receivedRecyclingPoints = 0;
    private int $receivedGreenhousePlots = 0;
    private int $receivedBasementSpace = 0;
    /** @var Aura[] */ private array $receivedStyles = [];
    /** @var Pet[] */ private array $receivedPets = [];
    private bool $reloadInventory = false;
    private bool $reloadPets = false;
    private ?string $sessionId = null;

    public function __construct(
        private readonly SerializerInterface $serializer,
        private readonly NormalizerInterface $normalizer,
        private readonly EntityManagerInterface $em,
        private readonly UserAccessor $userAccessor,
        private readonly CommentFormatter $commentFormatter
    )
    {
    }

    public function setSessionId(?string $sessionId): void
    {
        $this->sessionId = $sessionId;
    }

    public function itemActionSuccess(?string $markdown, array $data = []): JsonResponse
    {
        $data = array_merge($data, [
            'text' => $markdown
        ]);

        return $this->success($data);
    }

    /**
     * @param string[] $groups
     */
    public function success(mixed $data = null, array $groups = []): JsonResponse
    {
        $user = $this->userAccessor->getUser();

        $responseData = [
            'success' => true,
        ];

        if($data !== null)
            $responseData['data'] = $this->normalizer->normalize($data, null, [ 'groups' => $groups ]);

        $activity = $this->getUnreadMessages($user);

        if(count($activity) > 0)
            $responseData['activity'] = $this->normalizer->normalize($activity, null, [ 'groups' => [ SerializationGroupEnum::PET_ACTIVITY_LOGS ] ]);

        if(count($this->gotStuffMessages) > 0)
        {
            $responseData['gotStuff'] = [
                'title' => $this->gotStuffTitle,
                'messages' => array_map($this->commentFormatter->format(...), $this->gotStuffMessages),
                'items' => ReceivedItem::toGroupedResponse($this->receivedItems),
                'moneys' => $this->receivedMoneys,
                'recyclingPoints' => $this->receivedRecyclingPoints,
                'greenhousePlots' => $this->receivedGreenhousePlots,
                'basementSpace' => $this->receivedBasementSpace,
                'styles' => array_map(fn(Aura $aura) => [
                    'name' => $aura->getName(),
                    'image' => $aura->getImage(),
                ], $this->receivedStyles),
                'pets' => array_map(fn(Pet $pet) => [
                    'name' => $pet->getName(),
                    'colorA' => $pet->getColorA(),
                    'colorB' => $pet->getColorB(),
                    'scale' => $pet->getScale(),
                    'species' => [
                        'name' => $pet->getSpecies()->getName(),
                        'image' => $pet->getSpecies()->getImage(),
                    ],
                ], $this->receivedPets),
            ];
        }

        if($this->sessionId !== null)
        {
            if($_SERVER['APP_ENV'] === 'dev')
                setcookie('sessionId', $this->sessionId, time() + 60 * 60 * 24 * 7, '/', 'localhost', false, true);
            else
                setcookie('sessionId', $this->sessionId, time() + 60 * 60 * 24 * 7, '/', 'poppyseedpets.com', true, true);
        }

        $this->injectUserData($responseData);

        if($this->reloadInventory) $responseData['reloadInventory'] = true;
        if($this->reloadPets) $responseData['reloadPets'] = true;

        return JsonResponseFactory::create($this->serializer, $responseData, $groups);
    }

    /**
     * @return FlashMessage[]
     */
    private function getUnreadMessages(?User $user): array
    {
        if($user === null)
            return $this->flashMessages;

        $unreadMessages = $this->findUnreadForUser($user);

        if(count($unreadMessages) > 0)
        {
            // only delete THIS user's unread markers: logs shared by several pets may also be unread for other
            // players, whose pets took part in the same activity.
            // (for whatever reason, deleting with DQL results in fewer serialization deadlocks)
            $this->em->createQuery('
                DELETE FROM App\Entity\UnreadPetActivityLog u
                WHERE u.petActivityLog IN (:messageIds)
                AND u.pet IN (
                    SELECT p.id FROM App\Entity\Pet p WHERE p.owner = :user
                )
            ')
                ->setParameter('messageIds', array_map(fn(FlashMessage $l) => $l->id, $unreadMessages))
                ->setParameter('user', $user)
                ->execute();
        }

        // must happen even when there are no unread messages: some endpoints rely on this to save their changes
        $this->em->flush();

        return ArrayFunctions::unique(
            array_merge($this->flashMessages, $unreadMessages),
            fn(FlashMessage $l) => $l->entry,
        );
    }

    public function error(int $httpResponse, array $messages): JsonResponse
    {
        $responseData = [
            'success' => false,
            'errors' => $messages,
        ];

        $this->injectUserData($responseData);

        return JsonResponseFactory::create($this->serializer, $responseData, [], $httpResponse);
    }

    /**
     * Returns one FlashMessage per unread log, even if several of the user's pets took part in it.
     *
     * @return FlashMessage[]
     */
    public function findUnreadForUser(User $user): array
    {
        /** @var PetActivityLog[] $logs */
        $logs = $this->em->getRepository(PetActivityLog::class)->createQueryBuilder('l')
            ->andWhere('l.id IN (
                SELECT IDENTITY(u.petActivityLog) FROM App\Entity\UnreadPetActivityLog u
                JOIN u.pet up
                WHERE up.owner = :user
            )')
            ->leftJoin('l.pets', 'lp')->addSelect('lp')
            ->setParameter('user', $user)
            ->orderBy('l.id', 'ASC')
            ->getQuery()
            ->execute();

        return array_map(
            fn(PetActivityLog $log) => FlashMessage::fromLog($log, $user),
            $logs
        );
    }

    private function injectUserData(array &$responseData): void
    {
        $user = $this->userAccessor->getUser();

        if($user)
        {
            $responseData['user'] = NormalizerHelpers::normalizeToArray($this->normalizer, $user, null, [ 'groups' => [ SerializationGroupEnum::MY_ACCOUNT ] ]);
            $responseData['user']['menu'] = $this->normalizer->normalize(UserMenuFunctions::getUserMenuItems($this->em, $user), null, [ 'groups' => [ SerializationGroupEnum::MY_MENU ] ]);
        }
    }

    public function setReloadPets(bool $reload = true): self
    {
        $this->reloadPets = $reload;
        return $this;
    }

    public function getReloadPets(): bool
    {
        return $this->reloadPets;
    }

    public function setReloadInventory(bool $reload = true): self
    {
        $this->reloadInventory = $reload;
        return $this;
    }

    public function getReloadInventory(): bool
    {
        return $this->reloadInventory;
    }

    public function addFlashMessage(string $message): self
    {
        $this->flashMessages[] = new FlashMessage(0, $message, '', PetActivityLogInterestingness::PlayerActionResponse);

        return $this;
    }

    /**
     * Shows the player a "got stuff" dialog, with the given message, and pictures of the given items. All messages and
     * items added during a request are shown together, in a single dialog.
     *
     * Use this instead of addFlashMessage when the player receives items as a direct result of something they did.
     *
     * @param array<Inventory|ReceivedItem> $items may be empty, for bonuses that aren't items
     * @param string|null $title may contain markdown; if several titles are given during a request, the first is used; if none are, the webapp uses a default
     * @param int $moneys only shown to the player; use TransactionService to actually give them
     * @param int $recyclingPoints only shown to the player; use TransactionService to actually give them
     * @param int $greenhousePlots only shown to the player; use Greenhouse::increaseMaxPlants to actually give them
     * @param int $basementSpace only shown to the player; use User::increaseBasementSize to actually give it (it caps the size, so pass how much the Basement actually grew)
     * @param Enchantment|null $newStyle a Hattier style the player just unlocked; only shown to the player; use HattierService::playerUnlockAura to actually unlock it
     * @param Pet|null $newPet a pet the player just got
     */
    public function addReceivedItems(
        string $message, array $items, ?string $title = null, int $moneys = 0, int $recyclingPoints = 0,
        int $greenhousePlots = 0, int $basementSpace = 0, ?Enchantment $newStyle = null, ?Pet $newPet = null
    ): self
    {
        $this->receivedMoneys += $moneys;
        $this->receivedRecyclingPoints += $recyclingPoints;
        $this->receivedGreenhousePlots += $greenhousePlots;
        $this->receivedBasementSpace += $basementSpace;

        if($newStyle)
            $this->receivedStyles[] = $newStyle->getAura() ?? throw new \InvalidArgumentException('"' . $newStyle->getName() . '" is not a Hattier style.');

        if($newPet)
            $this->receivedPets[] = $newPet;

        $this->gotStuffTitle ??= $title;
        $this->gotStuffMessages[] = $message;

        foreach($items as $item)
            $this->receivedItems[] = $item instanceof Inventory ? ReceivedItem::fromInventory($item) : $item;

        return $this;
    }
}

class FlashMessage
{
    #[Groups(["petActivityLogs"])]
    public int $id;

    #[Groups(["petActivityLogs"])]
    public string $entry;

    #[Groups(["petActivityLogs"])]
    public ?string $icon;

    #[Groups(["petActivityLogs"])]
    public int $interestingness;

    /**
     * @var PetActivityLogTag[] $tags
     */
    #[Groups(["petActivityLogs"])]
    public array $tags = [];

    /**
     * Every pet that took part in the activity, the viewing player's own pets first.
     *
     * @var FlashMessagePet[]
     */
    #[Groups(["petActivityLogs"])]
    public array $pets = [];

    #[Groups(["petActivityLogs"])]
    public array $createdItems = [];

    public function __construct(int $id, string $entry, ?string $icon, int $interestingness)
    {
        $this->id = $id;
        $this->entry = $entry;
        $this->icon = $icon;
        $this->interestingness = $interestingness;
    }

    public static function fromLog(PetActivityLog $log, User $viewer): self
    {
        $logPets = $log->getPets()->toArray();

        // the viewer's own pets first (stable sort keeps the rest in the order they were added)
        usort($logPets, fn(PetActivityLogPet $a, PetActivityLogPet $b) =>
            ($b->getPet()->getOwner()->getId() === $viewer->getId()) <=> ($a->getPet()->getOwner()->getId() === $viewer->getId())
        );

        $message = new FlashMessage($log->getId(), $log->getEntry(), $log->getIcon(), $log->getInterestingness());

        $message->pets = array_map(
            fn(PetActivityLogPet $logPet) => new FlashMessagePet(
                $logPet->getPet(),
                $logPet->getChanges(),
                self::serializeEquippedItem($logPet->getEquippedItem())
            ),
            $logPets
        );

        return $message
            ->setTags($log->getTags()->toArray())
            ->setCreatedItems($log->getCreatedItems()->toArray());
    }

    /**
     * @return array{name: string, image: string, tool: array<string, float|int|bool>}|null
     */
    private static function serializeEquippedItem(?Item $equippedItem): ?array
    {
        return $equippedItem === null ? null : [
            'name' => $equippedItem->getName(),
            'image' => $equippedItem->getImage(),
            'tool' => [
                'gripX' => $equippedItem->getTool()?->getGripX() ?? 0.5,
                'gripY' => $equippedItem->getTool()?->getGripY() ?? 0.5,
                'gripAngle' => $equippedItem->getTool()?->getGripAngle() ?? 0,
                'gripAngleFixed' => $equippedItem->getTool()?->getGripAngleFixed() ?? false,
                'gripScale' => $equippedItem->getTool()?->getGripScale() ?? 1.0,
                'alwaysInFront' => $equippedItem->getTool()?->getAlwaysInFront() ?? false,
            ]
        ];
    }

    /**
     * @param PetActivityLogTag[] $tags
     * @return $this
     */
    public function setTags(array $tags): self
    {
        $this->tags = $tags;
        return $this;
    }

    /**
     * @param PetActivityLogItem[] $createdItems
     * @return $this
     */
    public function setCreatedItems(array $createdItems): self
    {
        $this->createdItems = array_map(fn(PetActivityLogItem $logItem) => [
            'item' => [
                'name' => $logItem->getItem()->getName(),
                'image' => $logItem->getItem()->getImage(),
            ]
        ], $createdItems);

        return $this;
    }
}

class FlashMessagePet
{
    public function __construct(
        #[Groups(["petActivityLogs"])]
        public readonly Pet $pet,

        #[Groups(["petActivityLogs"])]
        public readonly ?PetChangesSummary $changes,

        /** @var array{name: string, image: string, tool: array<string, float|int|bool>}|null */
        #[Groups(["petActivityLogs"])]
        public readonly ?array $equippedItem,
    )
    {
    }
}
