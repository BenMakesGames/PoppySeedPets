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

final class Version20261231173038 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'add user_quest_location, for tracking progress through quest locations';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE user_quest_location (id INT AUTO_INCREMENT NOT NULL, location VARCHAR(40) NOT NULL, stage INT NOT NULL, discovered_on DATETIME NOT NULL, version INT DEFAULT 1 NOT NULL, user_id INT NOT NULL, UNIQUE INDEX user_id_location_idx (user_id, location), INDEX IDX_D441E937A76ED395 (user_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
        $this->addSql('ALTER TABLE user_quest_location ADD CONSTRAINT FK_D441E937A76ED395 FOREIGN KEY (user_id) REFERENCES user (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE user_quest_location DROP FOREIGN KEY FK_D441E937A76ED395');
        $this->addSql('DROP TABLE user_quest_location');
    }
}
