<?php

declare(strict_types=1);

namespace App\Entity\Migration;

use Doctrine\DBAL\Schema\Schema;

final class Version20261203150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add global and per-station enable_playlist_groups flags (disabled by default in MCast).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE settings ADD enable_playlist_groups TINYINT(1) DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE station ADD enable_playlist_groups TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE settings DROP enable_playlist_groups');
        $this->addSql('ALTER TABLE station DROP enable_playlist_groups');
    }
}
