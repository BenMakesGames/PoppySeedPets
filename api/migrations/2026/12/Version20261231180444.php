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

final class Version20261231180444 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Track quest expeditions, and which pet completed each quest';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_quest_location ADD expeditions INT DEFAULT 0 NOT NULL, ADD completed_by_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE user_quest_location ADD CONSTRAINT FK_D441E93785ECDE76 FOREIGN KEY (completed_by_id) REFERENCES pet (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_D441E93785ECDE76 ON user_quest_location (completed_by_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_quest_location DROP FOREIGN KEY FK_D441E93785ECDE76');
        $this->addSql('DROP INDEX IDX_D441E93785ECDE76 ON user_quest_location');
        $this->addSql('ALTER TABLE user_quest_location DROP expeditions, DROP completed_by_id');
    }
}
