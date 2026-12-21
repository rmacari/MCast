<?php

declare(strict_types=1);

namespace App\Entity\Migration;

use Doctrine\DBAL\Schema\Schema;

final class Version20261203120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add category and program_config columns to station_playlists for MCast Categories & Programs.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE station_playlists ADD category VARCHAR(32) DEFAULT 'music' NOT NULL, ADD program_config JSON DEFAULT NULL");
        $this->addSql("UPDATE station_playlists SET category = 'jingle' WHERE is_jingle = 1");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE station_playlists DROP category, DROP program_config');
    }
}
