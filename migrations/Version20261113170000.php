<?php

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261113170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store user emails lowercase';
    }

    public function preUp(Schema $schema): void
    {
        $duplicates = $this->connection->fetchOne('SELECT LOWER(email) FROM "user" GROUP BY LOWER(email) HAVING COUNT(*) > 1');

        $this->abortIf(false !== $duplicates, 'Duplicate emails differing only by case: merge them before migrating.');
    }

    public function up(Schema $schema): void
    {
        $this->addSql('UPDATE "user" SET email = LOWER(email) WHERE email <> LOWER(email)');
    }

    public function down(Schema $schema): void
    {
        // Not reversible: the original case of the emails is lost.
    }
}
