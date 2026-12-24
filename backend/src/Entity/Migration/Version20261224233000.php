<?php

declare(strict_types=1);

namespace App\Entity\Migration;

use Doctrine\DBAL\Schema\Schema;

final class Version20261224233000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add enable_master_me setting to toggle Master Me tab in stations.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE settings ADD enable_master_me TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE settings DROP enable_master_me');
    }
}
