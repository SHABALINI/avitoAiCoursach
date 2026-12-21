<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261221111352 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE users ADD avatar_url VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE users ADD total_revenue NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL');
        $this->addSql('ALTER TABLE users ADD best_deal_profit NUMERIC(14, 2) DEFAULT \'0.00\' NOT NULL');
        $this->addSql('ALTER TABLE users ADD free_items_claimed INT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE users DROP avatar_url');
        $this->addSql('ALTER TABLE users DROP total_revenue');
        $this->addSql('ALTER TABLE users DROP best_deal_profit');
        $this->addSql('ALTER TABLE users DROP free_items_claimed');
    }
}
