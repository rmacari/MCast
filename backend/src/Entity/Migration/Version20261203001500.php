<?php

declare(strict_types=1);

namespace App\Entity\Migration;

use Doctrine\DBAL\Schema\Schema;

final class Version20261203001500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add show_station_streams_public_cards setting (disabled by default in MCast).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE settings ADD show_station_streams_public_cards TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE settings DROP show_station_streams_public_cards');
    }
}
