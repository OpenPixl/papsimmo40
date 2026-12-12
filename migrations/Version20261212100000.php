<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Honoraires à la charge de : acquéreur / vendeur / partagés (enum App\Enum\ChargeHonoraires).
 * Les biens existants passent à « acquereur » (valeur par défaut).
 * Même fichier sur Stable et migration/symfony8 ; IF [NOT] EXISTS (MariaDB) : rejouable sans erreur
 * si la colonne a déjà été créée sur l'une des deux branches.
 */
final class Version20261212100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'property.charge_honoraires (acquereur | vendeur | partages), défaut acquereur';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE property ADD COLUMN IF NOT EXISTS charge_honoraires VARCHAR(20) DEFAULT 'acquereur' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE property DROP COLUMN IF EXISTS charge_honoraires');
    }
}
