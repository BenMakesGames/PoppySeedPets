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

final class Version20270101003201 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Save expedition stages by name, instead of by number';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_quest_location CHANGE stage stage VARCHAR(40) NOT NULL');
        $this->addSql("UPDATE user_quest_location SET stage = ELT(stage, 'patio', 'gardens', 'interior', 'attic', 'vampire', 'complete') WHERE location = 'chocolateMansion'");
        $this->addSql("UPDATE user_quest_location SET stage = ELT(stage, 'ashes', 'woundedFairy', 'burningTree', 'tentacles', 'crater', 'tear', 'complete') WHERE location = 'burntForest'");
        $this->addSql("UPDATE user_quest_location SET stage = ELT(stage, 'unexplored', 'bossBunny', 'complete') WHERE location = 'caerbannogCave'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE user_quest_location SET stage = FIELD(stage, 'patio', 'gardens', 'interior', 'attic', 'vampire', 'complete') WHERE location = 'chocolateMansion'");
        $this->addSql("UPDATE user_quest_location SET stage = FIELD(stage, 'ashes', 'woundedFairy', 'burningTree', 'tentacles', 'crater', 'tear', 'complete') WHERE location = 'burntForest'");
        $this->addSql("UPDATE user_quest_location SET stage = FIELD(stage, 'unexplored', 'bossBunny', 'complete') WHERE location = 'caerbannogCave'");
        $this->addSql('ALTER TABLE user_quest_location CHANGE stage stage INT NOT NULL');
    }
}
