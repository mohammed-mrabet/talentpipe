<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261214101220 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE application (id UUID NOT NULL, reference VARCHAR(12) NOT NULL, stage VARCHAR(16) NOT NULL, rating SMALLINT DEFAULT NULL, closed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, version INT DEFAULT 1 NOT NULL, cover_letter TEXT DEFAULT NULL, consent_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, submitted_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, cv_storage_key VARCHAR(80) DEFAULT NULL, cv_original_name VARCHAR(160) DEFAULT NULL, cv_mime_type VARCHAR(80) DEFAULT NULL, cv_size INT DEFAULT NULL, cv_sha256 VARCHAR(64) DEFAULT NULL, job_id UUID NOT NULL, candidate_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_A45BDDC1AEA34913 ON application (reference)');
        $this->addSql('CREATE INDEX idx_application_stage ON application (stage)');
        $this->addSql('CREATE UNIQUE INDEX uniq_application_job_candidate ON application (job_id, candidate_id)');
        $this->addSql('CREATE INDEX IDX_A45BDDC1BE04EA9 ON application (job_id)');
        $this->addSql('CREATE INDEX IDX_A45BDDC191BD8781 ON application (candidate_id)');
        $this->addSql('CREATE TABLE candidate (id UUID NOT NULL, anonymized_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, full_name VARCHAR(120) NOT NULL, email VARCHAR(254) NOT NULL, phone VARCHAR(30) DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_C8B28E44E7927C74 ON candidate (email)');
        $this->addSql('CREATE TABLE interview (id UUID NOT NULL, score SMALLINT DEFAULT NULL, feedback TEXT DEFAULT NULL, scheduled_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, duration_minutes SMALLINT NOT NULL, location VARCHAR(200) NOT NULL, interviewer_id VARCHAR(64) NOT NULL, created_by VARCHAR(64) NOT NULL, application_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_interview_interviewer_time ON interview (interviewer_id, scheduled_at)');
        $this->addSql('CREATE INDEX IDX_CF1D3C343E030ACD ON interview (application_id)');
        $this->addSql('CREATE TABLE job_offer (id UUID NOT NULL, slug VARCHAR(160) NOT NULL, status VARCHAR(16) NOT NULL, published_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, title VARCHAR(140) NOT NULL, department VARCHAR(80) NOT NULL, location VARCHAR(80) NOT NULL, contract_type VARCHAR(16) NOT NULL, work_mode VARCHAR(16) NOT NULL, description TEXT NOT NULL, requirements TEXT NOT NULL, hiring_manager_id VARCHAR(64) DEFAULT NULL, created_by VARCHAR(64) NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_288A3A4E989D9B62 ON job_offer (slug)');
        $this->addSql('CREATE INDEX idx_job_status_published ON job_offer (status, published_at)');
        $this->addSql('CREATE INDEX idx_job_manager ON job_offer (hiring_manager_id)');
        $this->addSql('CREATE TABLE outbox_message (id UUID NOT NULL, published_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, attempts SMALLINT NOT NULL, last_error VARCHAR(500) DEFAULT NULL, type VARCHAR(64) NOT NULL, payload JSON NOT NULL, occurred_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_outbox_pending ON outbox_message (published_at, occurred_at)');
        $this->addSql('CREATE TABLE stage_transition (id UUID NOT NULL, from_stage VARCHAR(16) NOT NULL, to_stage VARCHAR(16) NOT NULL, transition VARCHAR(32) NOT NULL, actor_id VARCHAR(64) NOT NULL, reason VARCHAR(500) DEFAULT NULL, occurred_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, application_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_transition_application ON stage_transition (application_id, occurred_at)');
        $this->addSql('CREATE INDEX IDX_BB4FBCFE3E030ACD ON stage_transition (application_id)');
        $this->addSql('ALTER TABLE application ADD CONSTRAINT FK_A45BDDC1BE04EA9 FOREIGN KEY (job_id) REFERENCES job_offer (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE application ADD CONSTRAINT FK_A45BDDC191BD8781 FOREIGN KEY (candidate_id) REFERENCES candidate (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE interview ADD CONSTRAINT FK_CF1D3C343E030ACD FOREIGN KEY (application_id) REFERENCES application (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE stage_transition ADD CONSTRAINT FK_BB4FBCFE3E030ACD FOREIGN KEY (application_id) REFERENCES application (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE application DROP CONSTRAINT FK_A45BDDC1BE04EA9');
        $this->addSql('ALTER TABLE application DROP CONSTRAINT FK_A45BDDC191BD8781');
        $this->addSql('ALTER TABLE interview DROP CONSTRAINT FK_CF1D3C343E030ACD');
        $this->addSql('ALTER TABLE stage_transition DROP CONSTRAINT FK_BB4FBCFE3E030ACD');
        $this->addSql('DROP TABLE application');
        $this->addSql('DROP TABLE candidate');
        $this->addSql('DROP TABLE interview');
        $this->addSql('DROP TABLE job_offer');
        $this->addSql('DROP TABLE outbox_message');
        $this->addSql('DROP TABLE stage_transition');
    }
}
