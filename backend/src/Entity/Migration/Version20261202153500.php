<?php

declare(strict_types=1);

namespace App\Entity\Migration;

use App\Entity\Attributes\StableMigration;
use Doctrine\DBAL\Schema\Schema;

#[StableMigration('1.0.0')]
final class Version20261202153500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'MCast: add intro_outro_config JSON column to station_playlists.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE station_playlists ADD intro_outro_config JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE station_playlists DROP intro_outro_config');
    }
}
