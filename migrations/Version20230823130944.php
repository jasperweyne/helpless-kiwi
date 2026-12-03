<?php

declare(strict_types=1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20230823130944 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Remove reserve list and add waitlist';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->abortIf('mysql' !== $this->connection->getDatabasePlatform()->getName(), 'Migration can only be executed safely on \'mysql\'.');

        $this->addSql('CREATE TABLE kiwi_waitlist (id CHAR(36) NOT NULL COMMENT \'(DC2Type:guid)\', person_id CHAR(36) NOT NULL COMMENT \'(DC2Type:guid)\', option_id CHAR(36) NOT NULL COMMENT \'(DC2Type:guid)\', timestamp DATETIME NOT NULL COMMENT \'(DC2Type:datetime_immutable)\', INDEX IDX_C9C473CA217BBB47 (person_id), INDEX IDX_C9C473CAA7C41D6F (option_id), UNIQUE INDEX unique_waitlist (person_id, option_id), PRIMARY KEY(id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB');
        $this->addSql('ALTER TABLE kiwi_waitlist ADD CONSTRAINT FK_C9C473CA217BBB47 FOREIGN KEY (person_id) REFERENCES kiwi_local_account (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE kiwi_waitlist ADD CONSTRAINT FK_C9C473CAA7C41D6F FOREIGN KEY (option_id) REFERENCES kiwi_price_option (id) ON DELETE CASCADE');

        // Move reserve registrations of local accounts that aren't registered already to the waitlist of their option
        $reserves = $this->connection->fetchAllAssociative(<<<SQL
            SELECT r.person_id, r.option_id
              FROM kiwi_registration r
             WHERE r.reserve_position IS NOT NULL
               AND r.deletedate IS NULL
               AND r.person_id IS NOT NULL
               AND NOT EXISTS(
                   SELECT 1
                     FROM kiwi_registration a
                    WHERE a.activity = r.activity
                      AND a.person_id = r.person_id
                      AND a.reserve_position IS NULL
                      AND a.deletedate IS NULL
               )
          ORDER BY r.reserve_position ASC
        SQL);

        // Keep the best position per person and option, and preserve the order through the timestamps
        $spots = [];
        foreach ($reserves as $reserve) {
            $spots[$reserve['person_id'].$reserve['option_id']] ??= $reserve;
        }

        $first = (new \DateTime('now'))->getTimestamp() - count($spots);
        foreach (array_values($spots) as $idx => $spot) {
            $this->addSql('INSERT INTO kiwi_waitlist (id, person_id, option_id, `timestamp`) VALUES (UUID(), ?, ?, ?)', [
                $spot['person_id'],
                $spot['option_id'],
                (new \DateTime())->setTimestamp($first + $idx)->format('Y-m-d H:i:s'),
            ]);
        }

        $this->addSql('DELETE FROM kiwi_registration WHERE reserve_position IS NOT NULL');
        $this->addSql('ALTER TABLE kiwi_registration ADD transferable DATETIME DEFAULT NULL, DROP reserve_position');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->abortIf('mysql' !== $this->connection->getDatabasePlatform()->getName(), 'Migration can only be executed safely on \'mysql\'.');

        // Waitlist spots and transfer offers are dropped, not converted back to reserve registrations
        $this->addSql('ALTER TABLE kiwi_waitlist DROP FOREIGN KEY FK_C9C473CA217BBB47');
        $this->addSql('ALTER TABLE kiwi_waitlist DROP FOREIGN KEY FK_C9C473CAA7C41D6F');
        $this->addSql('DROP TABLE kiwi_waitlist');
        $this->addSql('ALTER TABLE kiwi_registration ADD reserve_position VARCHAR(255) DEFAULT NULL, DROP transferable');
    }
}
