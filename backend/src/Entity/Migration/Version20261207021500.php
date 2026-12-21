<?php

declare(strict_types=1);

namespace App\Entity\Migration;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207021500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add Google Drive support to Storage Locations.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE storage_location '
            . 'ADD gdrive_client_id VARCHAR(255) DEFAULT NULL, '
            . 'ADD gdrive_client_secret VARCHAR(255) DEFAULT NULL, '
            . 'ADD gdrive_refresh_token VARCHAR(512) DEFAULT NULL, '
            . 'ADD gdrive_folder_id VARCHAR(255) DEFAULT NULL'
        );
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            'ALTER TABLE storage_location '
            . 'DROP gdrive_client_id, '
            . 'DROP gdrive_client_secret, '
            . 'DROP gdrive_refresh_token, '
            . 'DROP gdrive_folder_id'
        );
    }
}
