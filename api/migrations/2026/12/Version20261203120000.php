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

/**
 * Moves pet_activity_log.pet_id/equipped_item_id/changes into a pet_activity_log_pet bridge table, so a single log
 * can belong to many pets, and lets unread_pet_activity_log hold one row per (log, pet).
 *
 * pet_activity_log has millions of rows, so this migration:
 * - is NOT transactional (MySQL DDL auto-commits anyway),
 * - copies rows in primary-key-range chunks, each its own auto-committed statement,
 * - checks the schema before every step, so if it dies part-way, simply run it again and it continues where it
 *   left off. (If Doctrine marked it as executed before it finished, delete its row from doctrine_migration_versions
 *   and run it again.)
 *
 * Expect game downtime while it runs.
 */
final class Version20261203120000 extends AbstractMigration
{
    private const int ChunkSize = 50_000;

    public function getDescription(): string
    {
        return 'pet activity logs can belong to multiple pets (pet_activity_log_pet bridge table)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $this->createBridgeTable();

        if($this->columnExists('pet_activity_log', 'pet_id'))
        {
            $this->backfillBridgeTable();
            $this->dropOldPetActivityLogColumns();
        }

        $this->addBridgeTableIndexesAndForeignKeys();
        $this->allowMultipleUnreadRowsPerLog();
    }

    private function createBridgeTable(): void
    {
        // an earlier, never-deployed experiment used the same table name with an "activity_log_id" column; it was
        // only ever on dev machines. if found, it's safe to replace.
        if($this->tableExists('pet_activity_log_pet') && $this->columnExists('pet_activity_log_pet', 'activity_log_id'))
        {
            $this->write('Dropping old experimental pet_activity_log_pet table...');
            $this->connection->executeStatement('DROP TABLE pet_activity_log_pet');
        }

        if($this->tableExists('pet_activity_log_pet'))
            return;

        $this->write('Creating pet_activity_log_pet...');

        // log_pet_idx is created up-front: rows are inserted in log_id order, so maintaining it during the backfill is
        // cheap, and it makes finding the resume point (MAX(log_id)) instant. the other indexes & FKs are added after.
        $this->connection->executeStatement(<<<EOSQL
            CREATE TABLE pet_activity_log_pet (
                id INT AUTO_INCREMENT NOT NULL,
                log_id INT NOT NULL,
                pet_id INT NOT NULL,
                equipped_item_id INT DEFAULT NULL,
                changes LONGTEXT DEFAULT NULL COMMENT '(DC2Type:pet_changes_summary)',
                UNIQUE INDEX log_pet_idx (log_id, pet_id),
                PRIMARY KEY(id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        EOSQL);
    }

    private function backfillBridgeTable(): void
    {
        $maxLogId = (int)$this->connection->fetchOne('SELECT COALESCE(MAX(id), 0) FROM pet_activity_log');
        $copiedThrough = (int)$this->connection->fetchOne('SELECT COALESCE(MAX(log_id), 0) FROM pet_activity_log_pet');

        if($copiedThrough > 0)
        {
            // the chunk containing $copiedThrough was a single statement, so it either fully committed or not at all;
            // still, re-running a partial chunk is harmless thanks to INSERT IGNORE + log_pet_idx.
            $this->write(sprintf('Resuming backfill after log #%d...', $copiedThrough));
        }

        $this->write(sprintf('Copying pets from pet_activity_log into pet_activity_log_pet (through log #%d)...', $maxLogId));

        $started = microtime(true);
        $startedFrom = $copiedThrough;

        for($from = $copiedThrough; $from < $maxLogId; $from += self::ChunkSize)
        {
            $to = min($from + self::ChunkSize, $maxLogId);

            $this->connection->executeStatement(
                <<<EOSQL
                INSERT IGNORE INTO pet_activity_log_pet (log_id, pet_id, equipped_item_id, changes)
                SELECT id, pet_id, equipped_item_id, changes
                FROM pet_activity_log
                WHERE id > ? AND id <= ?
                ORDER BY id
                EOSQL,
                [ $from, $to ]
            );

            $elapsed = microtime(true) - $started;
            $done = $to - $startedFrom;
            $remaining = $maxLogId - $to;
            $eta = $done > 0 ? $elapsed / $done * $remaining : 0;

            $this->write(sprintf(
                '  ...through log #%d of %d (%.1f%%; ~%d min remaining)',
                $to, $maxLogId, $to / $maxLogId * 100, (int)ceil($eta / 60)
            ));
        }
    }

    private function dropOldPetActivityLogColumns(): void
    {
        $this->write('Dropping pet_id, equipped_item_id, and changes from pet_activity_log...');

        foreach([ 'FK_198EED161882B7CF', 'FK_198EED16966F7FB6' ] as $fk)
        {
            if($this->foreignKeyExists('pet_activity_log', $fk))
                $this->connection->executeStatement("ALTER TABLE pet_activity_log DROP FOREIGN KEY $fk");
        }

        foreach([ 'IDX_198EED161882B7CF', 'IDX_198EED16966F7FB6' ] as $index)
        {
            if($this->indexExists('pet_activity_log', $index))
                $this->connection->executeStatement("ALTER TABLE pet_activity_log DROP INDEX $index");
        }

        $drops = [];

        foreach([ 'pet_id', 'equipped_item_id', 'changes' ] as $column)
        {
            if($this->columnExists('pet_activity_log', $column))
                $drops[] = "DROP COLUMN $column";
        }

        // MySQL 8.0.29+ drops columns instantly (no table rebuild)
        if(count($drops) > 0)
            $this->connection->executeStatement('ALTER TABLE pet_activity_log ' . implode(', ', $drops));
    }

    private function addBridgeTableIndexesAndForeignKeys(): void
    {
        $this->write('Adding indexes to pet_activity_log_pet...');

        if(!$this->indexExists('pet_activity_log_pet', 'pet_log_idx'))
            $this->connection->executeStatement('ALTER TABLE pet_activity_log_pet ADD INDEX pet_log_idx (pet_id, log_id)');

        if(!$this->indexExists('pet_activity_log_pet', 'IDX_BC1AD4CA1882B7CF'))
            $this->connection->executeStatement('ALTER TABLE pet_activity_log_pet ADD INDEX IDX_BC1AD4CA1882B7CF (equipped_item_id)');

        $this->write('Adding foreign keys to pet_activity_log_pet...');

        $foreignKeys = [
            'FK_BC1AD4CAEA675D86' => 'FOREIGN KEY (log_id) REFERENCES pet_activity_log (id)',
            'FK_BC1AD4CA966F7FB6' => 'FOREIGN KEY (pet_id) REFERENCES pet (id)',
            'FK_BC1AD4CA1882B7CF' => 'FOREIGN KEY (equipped_item_id) REFERENCES item (id)',
        ];

        // the data was copied from columns that already had these exact FKs, so it's known-good. with checks off,
        // MySQL adds the FKs in-place, instead of copying the entire table to validate every row.
        $this->connection->executeStatement('SET foreign_key_checks = 0');

        try
        {
            foreach($foreignKeys as $name => $definition)
            {
                if(!$this->foreignKeyExists('pet_activity_log_pet', $name))
                    $this->connection->executeStatement("ALTER TABLE pet_activity_log_pet ADD CONSTRAINT $name $definition");
            }
        }
        finally
        {
            $this->connection->executeStatement('SET foreign_key_checks = 1');
        }
    }

    private function allowMultipleUnreadRowsPerLog(): void
    {
        $this->write('Updating unread_pet_activity_log indexes...');

        // add the new index first: FK_879B06F49F3A396D needs SOME index on pet_activity_log_id at all times
        if(!$this->indexExists('unread_pet_activity_log', 'pet_activity_log_pet_idx'))
            $this->connection->executeStatement('ALTER TABLE unread_pet_activity_log ADD UNIQUE INDEX pet_activity_log_pet_idx (pet_activity_log_id, pet_id)');

        if($this->indexExists('unread_pet_activity_log', 'UNIQ_879B06F49F3A396D'))
            $this->connection->executeStatement('ALTER TABLE unread_pet_activity_log DROP INDEX UNIQ_879B06F49F3A396D');
    }

    private function tableExists(string $table): bool
    {
        return (int)$this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [ $table ]
        ) > 0;
    }

    private function columnExists(string $table, string $column): bool
    {
        return (int)$this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [ $table, $column ]
        ) > 0;
    }

    private function indexExists(string $table, string $index): bool
    {
        return (int)$this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [ $table, $index ]
        ) > 0;
    }

    private function foreignKeyExists(string $table, string $constraint): bool
    {
        return (int)$this->connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = \'FOREIGN KEY\'',
            [ $table, $constraint ]
        ) > 0;
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Logs may now belong to multiple pets; there is no lossless way back.');
    }
}
