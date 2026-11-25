<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261113071313 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Base domain: users, monitors, incidents, notification settings, payments, subscriptions, webhooks';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE incident (id SERIAL NOT NULL, user_id INT NOT NULL, monitor_id INT NOT NULL, uuid UUID NOT NULL, opened_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, closed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, error TEXT DEFAULT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_3D03A11AA76ED395 ON incident (user_id)');
        $this->addSql('CREATE INDEX IDX_3D03A11A4CE1C902 ON incident (monitor_id)');
        $this->addSql('COMMENT ON COLUMN incident.opened_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN incident.closed_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE monitor (id SERIAL NOT NULL, user_id INT NOT NULL, uuid UUID NOT NULL, name VARCHAR(255) NOT NULL, url VARCHAR(2048) NOT NULL, enabled BOOLEAN NOT NULL, delay_minutes INT NOT NULL, notify_by_email BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE INDEX IDX_E1159985A76ED395 ON monitor (user_id)');
        $this->addSql('COMMENT ON COLUMN monitor.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE notification_setting (id SERIAL NOT NULL, user_id INT NOT NULL, uuid UUID NOT NULL, email_enabled BOOLEAN NOT NULL, delay_minutes INT NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8A6A322FA76ED395 ON notification_setting (user_id)');
        $this->addSql('CREATE TABLE payment (id SERIAL NOT NULL, user_id INT NOT NULL, uuid UUID NOT NULL, amount INT NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_6D28840DD17F50A6 ON payment (uuid)');
        $this->addSql('CREATE INDEX IDX_6D28840DA76ED395 ON payment (user_id)');
        $this->addSql('COMMENT ON COLUMN payment.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE status_page_subscription (id SERIAL NOT NULL, user_id INT NOT NULL, uuid UUID NOT NULL, email VARCHAR(180) NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_BCC69CBFD17F50A6 ON status_page_subscription (uuid)');
        $this->addSql('CREATE INDEX IDX_BCC69CBFA76ED395 ON status_page_subscription (user_id)');
        $this->addSql('COMMENT ON COLUMN status_page_subscription.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE users (id SERIAL NOT NULL, uuid UUID NOT NULL, email VARCHAR(180) NOT NULL, password VARCHAR(255) NOT NULL, roles JSON NOT NULL, timezone VARCHAR(64) NOT NULL, blocked BOOLEAN NOT NULL, deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_1483A5E9D17F50A6 ON users (uuid)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_1483A5E9E7927C74 ON users (email)');
        $this->addSql('COMMENT ON COLUMN users.deleted_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('COMMENT ON COLUMN users.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('CREATE TABLE webhook (id SERIAL NOT NULL, user_id INT NOT NULL, uuid UUID NOT NULL, url VARCHAR(2048) NOT NULL, enabled BOOLEAN NOT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY(id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8A741756D17F50A6 ON webhook (uuid)');
        $this->addSql('CREATE INDEX IDX_8A741756A76ED395 ON webhook (user_id)');
        $this->addSql('COMMENT ON COLUMN webhook.created_at IS \'(DC2Type:datetime_immutable)\'');
        $this->addSql('ALTER TABLE incident ADD CONSTRAINT FK_3D03A11AA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE incident ADD CONSTRAINT FK_3D03A11A4CE1C902 FOREIGN KEY (monitor_id) REFERENCES monitor (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE monitor ADD CONSTRAINT FK_E1159985A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE notification_setting ADD CONSTRAINT FK_8A6A322FA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE payment ADD CONSTRAINT FK_6D28840DA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE status_page_subscription ADD CONSTRAINT FK_BCC69CBFA76ED395 FOREIGN KEY (user_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('ALTER TABLE webhook ADD CONSTRAINT FK_8A741756A76ED395 FOREIGN KEY (user_id) REFERENCES users (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('CREATE SCHEMA public');
        $this->addSql('ALTER TABLE incident DROP CONSTRAINT FK_3D03A11AA76ED395');
        $this->addSql('ALTER TABLE incident DROP CONSTRAINT FK_3D03A11A4CE1C902');
        $this->addSql('ALTER TABLE monitor DROP CONSTRAINT FK_E1159985A76ED395');
        $this->addSql('ALTER TABLE notification_setting DROP CONSTRAINT FK_8A6A322FA76ED395');
        $this->addSql('ALTER TABLE payment DROP CONSTRAINT FK_6D28840DA76ED395');
        $this->addSql('ALTER TABLE status_page_subscription DROP CONSTRAINT FK_BCC69CBFA76ED395');
        $this->addSql('ALTER TABLE webhook DROP CONSTRAINT FK_8A741756A76ED395');
        $this->addSql('DROP TABLE incident');
        $this->addSql('DROP TABLE monitor');
        $this->addSql('DROP TABLE notification_setting');
        $this->addSql('DROP TABLE payment');
        $this->addSql('DROP TABLE status_page_subscription');
        $this->addSql('DROP TABLE users');
        $this->addSql('DROP TABLE webhook');
    }
}
