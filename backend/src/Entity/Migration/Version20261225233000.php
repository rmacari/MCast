<?php

declare(strict_types=1);

namespace App\Entity\Migration;

use Doctrine\DBAL\Schema\Schema;

final class Version20261225233000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add per-station enable_public_next_song flag (disabled by default for DMCA compliance).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE station ADD enable_public_next_song TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE station DROP enable_public_next_song');
    }
}
