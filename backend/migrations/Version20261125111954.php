<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Внешние ключи источника аномалии: ON DELETE CASCADE (согласовано с CHECK chk_anomalies_source).
 */
final class Version20261125111954 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Аномалии удаляются вместе с источником (CASCADE вместо SET NULL)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE anomalies DROP CONSTRAINT fk_e2c64ac5a704da5b');
        $this->addSql('ALTER TABLE anomalies DROP CONSTRAINT fk_e2c64ac5744e0351');
        $this->addSql('ALTER TABLE anomalies ADD CONSTRAINT FK_E2C64AC5A704DA5B FOREIGN KEY (model_run_id) REFERENCES model_runs (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE anomalies ADD CONSTRAINT FK_E2C64AC5744E0351 FOREIGN KEY (rule_id) REFERENCES integrity_rules (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE anomalies DROP CONSTRAINT FK_E2C64AC5A704DA5B');
        $this->addSql('ALTER TABLE anomalies DROP CONSTRAINT FK_E2C64AC5744E0351');
        $this->addSql('ALTER TABLE anomalies ADD CONSTRAINT fk_e2c64ac5a704da5b FOREIGN KEY (model_run_id) REFERENCES model_runs (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE anomalies ADD CONSTRAINT fk_e2c64ac5744e0351 FOREIGN KEY (rule_id) REFERENCES integrity_rules (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
    }
}
