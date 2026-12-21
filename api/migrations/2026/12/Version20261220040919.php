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

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220040919 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add Scroll of Songs description';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<EOSQL
        UPDATE `item` SET `description` = '"Many birds from many forests,<br>\nOft have sung me lays in concord<br>\nWaves of sea, and ocean billows,<br>\nMusic from the many waters,<br>\nMusic from the whole creation,<br>\nOft have been my guide and master."' WHERE `item`.`id` = 129;
        EOSQL);
    }

    public function down(Schema $schema): void
    {
    }
}
