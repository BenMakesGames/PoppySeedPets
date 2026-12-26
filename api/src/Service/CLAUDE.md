# Service Layer Architecture

This directory contains the business logic services for Poppy Seed Pets. Services encapsulate reusable logic that would otherwise clutter controllers.

## Service Organization

### Core Services
- **`ResponseService`** - Standardizes all API responses (see below)
- **`UserAccessor`** - Gets the current authenticated user
- **`Clock`** - Abstraction over date/time (useful for testing)
- **`IRandom`** / `RandomService` - RNG abstraction (useful for testing)

### Domain Services
Most services are named after the game feature they support:
- **`AdoptionService`** - Pet adoption logic
- **`BeehiveService`** - Beehive mechanics
- **`CookingService`** - Recipe cooking
- **`GreenhouseService`** - Plant growing
- **`InventoryService`** - Inventory management
- **`PetExperienceService`** - Pet leveling and time tracking
- **`TransactionService`** - Coin transactions
- etc.

### Subdirectories
- **`PetActivity/`** - Pet autonomous activities (see `PetActivity/CLAUDE.md`)
- **`Holidays/`** - Holiday-specific logic (lazy-loaded)
- **`Filter/`** - Content filtering services

## The ResponseService Pattern

**Every controller endpoint should return via `ResponseService`** - this is a critical architectural pattern.

### Basic Usage
```php
return $responseService->success([
    'message' => $message,
    'data' => $data
]);
```

### What ResponseService Does

1. **Injects User Data**: Every response includes current user data (stats, coins, etc.)
2. **Delivers Activity Logs**: Attaches unread pet activity logs as "flash messages"
3. **Sets Reload Flags**: Tells frontend to refresh inventory/pets if needed
4. **Normalizes Data**: Uses Symfony serializer with serialization groups
5. **Handles Errors**: Provides `error()` method for consistent error responses

### Response Structure
```json
{
  "success": true,
  "data": { /* your data */ },
  "activity": [ /* unread activity logs */ ],
  "user": { /* current user data */ },
  "reloadInventory": false,
  "reloadPets": false
}
```

### Setting Reload Flags
```php
$responseService->setReloadInventory();  // Tell frontend to refresh inventory
$responseService->setReloadPets();       // Tell frontend to refresh pet list

return $responseService->success(['message' => 'Item purchased!']);
```

### Showing Received Items
When a player receives items as a direct result of something they did, show them in the "got stuff" dialog, instead of using `addFlashMessage()`:
```php
$responseService->addReceivedItems('You find a thing!', [ $newItem ]);
```
- The webapp opens the dialog automatically for any response containing `gotStuff`; no per-page code is needed.
- Call it as many times as you like; everything is shown in one dialog.
- Pass `moneys`, `recyclingPoints`, `greenhousePlots`, `basementSpace`, `newStyle` (a Hattier style), and/or `newPet` to show those alongside the items. This only *shows* them; you still have to actually give them (with `TransactionService`, for example).
- Pass a `title` to replace the dialog's default title. It may contain markdown (so escape any literal `*` or `_`). If several are given during a request, the first is used.
- Name items using the `Inventory` you got back from `receiveItem()`, not the name you asked for: items occasionally transform!
- For items collected by a pet, use `InventoryService::petCollectsItemWithDetails()`, which also reports extra items, and items the pet lost (ate, for example). Create the pet's log with `createReadLog()`, and pass its entry as the message, so that it isn't also shown as a notification.

### The `itemActionSuccess()` Helper
For simple item-use endpoints:
```php
return $responseService->itemActionSuccess('You used the item!');
```

## The Activity Log System

This is the notification/activity feed system that shows players what their pets have been doing.

### Key Entities
- **`PetActivityLog`** - The activity log entry (what happened, icon, interestingness, tags, created items)
- **`PetActivityLogPet`** - Bridge linking a log to each pet involved. Holds the per-pet data: that pet's `changes` (`PetChangesSummary`) and the tool it had equipped
- **`UnreadPetActivityLog`** - One row per (log, pet) that hasn't been seen yet
- **`PetActivityLogTag`** - Categorization tags (Fishing, Crafting, etc.)
- **`PetActivityLogItem`** - Items created during the activity

### Single-Pet vs. Group Logs

A log belongs to one *or more* pets. Solo activities (crafting, fishing, ...) use one pet. Anything several pets do *together* (hanging out, relationship changes, group meetings, park events, monster fights, ...) gets **one** shared log listing every pet - do NOT create a near-duplicate log per pet.

Pets in a group log may belong to different players, so the text must read correctly for every reader: refer to pets by `%pet:ID.name%` and to owners with `ActivityHelpers::UserName()` / `UserNamePossessive()` (which render as "you"/"your" for the viewer), never "your pet". `ActivityHelpers::PetNames($pets)` gives a nicely-joined list of pet names.

If something happens to just *one* of the pets, and it matters to their owner (unlocking a Hattier style, for example), give that pet its own log. Don't append it to the shared one.

### How It Works

1. **Creation**:
   ```php
   // one pet
   $log = PetActivityLogFactory::createUnreadLog($em, $pet, ActivityHelpers::PetName($pet) . ' went fishing!');

   // several pets, one shared log
   $log = PetActivityLogFactory::createUnreadGroupLog($em, [ $pet1, $pet2 ], ActivityHelpers::PetNames([ $pet1, $pet2 ]) . ' hung out.');
   ```
   (`createReadLog` / `createReadGroupLog` create logs that won't pop up as notifications.)

2. **Per-pet changes**: changes are recorded per pet:
   ```php
   $log->setChanges($pet, $petChanges->compare($pet));
   ```
   The pet must already be on the log (`addPet()` adds one later, if needed; `PetActivityLogFactory::addUnreadPet()` also marks it unread).

3. **Storage**: the `PetActivityLog`, a `PetActivityLogPet` per pet, and an `UnreadPetActivityLog` per pet (for unread logs) are persisted.

4. **Delivery** (via `ResponseService`):
   - `ResponseService::findUnreadForUser()` finds logs with an unread row for any of the user's pets
   - Converts them to `FlashMessage` objects (a DTO)
   - **Deletes only that user's `UnreadPetActivityLog` rows** - a log shared with another player's pet stays unread for them
   - Returns messages in the response's `activity` array

5. **Frontend Display**:
   - Frontend receives activity logs in every API response
   - Displays them as notifications
   - User sees what their pets have been doing

### The FlashMessage DTO
Lives inside `ResponseService.php` (for historical reasons). Contains:
- Entry text (with placeholders)
- Icon path
- `pets`: one `FlashMessagePet` per pet (pet, its `PetChangesSummary`, its equipped tool), with the viewer's own pets first
- Interestingness level (affects UI presentation)
- Tags for categorization
- Created items to display

### Activity Log Placeholders
Text can include placeholders that frontend replaces:
- `%pet:123.name%` - Pet's name
- `%user:456.Name%` - User's username
- `%item:789.name%` - Item name
- etc.

### The Serialization Deadlock Comment
In `ResponseService::findUnreadForUser()` there's a comment:
```php
// for whatever reason, doing this results in fewer serialization deadlocks
```

This refers to using DQL to delete `UnreadPetActivityLog` entries instead of removing them via Doctrine entities. The manual DQL approach avoids Doctrine relationship traversal that was causing database deadlocks under high concurrency.

## Lazy-Loaded Services

Configured in `config/services.yaml`:
```yaml
App\Service\PetActivity\:
    resource: '../src/Service/PetActivity'
    lazy: true

App\Service\Holidays\:
    resource: '../src/Service/Holidays'
    lazy: true
```

**Why**: These service trees are large and deeply nested. Lazy loading means they're only instantiated when actually used, saving memory.

## Common Service Patterns

### Constructor Injection
Services use constructor injection for dependencies:
```php
public function __construct(
    private readonly EntityManagerInterface $em,
    private readonly InventoryService $inventoryService,
    private readonly IRandom $rng
) {}
```

### Entity Manager Usage
Services receive `EntityManagerInterface` and make queries directly:
```php
$items = $this->em->getRepository(Item::class)->findBy(['type' => 'food']);
```

**Remember**: Don't create repository classes (see Architecture Decisions). Query directly or create domain-specific service methods.

### Transaction Handling
For operations that modify multiple entities:
```php
$this->em->beginTransaction();
try {
    // ... operations ...
    $this->em->flush();
    $this->em->commit();
} catch (\Exception $e) {
    $this->em->rollback();
    throw $e;
}
```

Nothing flushes automatically - call `$em->flush()` yourself. (`ResponseService::success()` also flushes when a player is logged in, but treat that as a safety net: `error()`, commands, and cron jobs don't get it.)

### The Clock Service
For testability, don't use `new \DateTime()`. Use `Clock`:
```php
$now = $this->clock->now;  // DateTimeImmutable
```

### The IRandom Interface
For testability, don't use `rand()`. Use `IRandom`:
```php
$roll = $this->rng->rngNextInt(1, 100);  // 1-100 inclusive
$item = $this->rng->rngNextFromArray($items);  // Random element
```

## Service Dependencies

Services can depend on other services, but be aware of:
- **Circular dependencies** - Symfony will catch these at container compilation
- **Deep dependency trees** - Consider lazy loading for large trees
- **Service reuse** - Extract shared logic to services, keep controllers thin

## Testing Services

When testing services:
- Mock `EntityManagerInterface` to avoid database
- Mock `IRandom` for deterministic tests
- Mock `Clock` to control time
- Use in-memory repositories for simple tests

## Creating New Services

1. Create class in `src/Service/`
2. No registration needed - auto-discovered via `config/services.yaml`
3. Use constructor injection for dependencies
4. Keep methods focused - single responsibility
5. Return domain objects or DTOs, not arrays
6. Consider whether logic should be in a controller first (see Architecture Decisions)