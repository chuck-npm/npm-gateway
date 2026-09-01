<?php

declare(strict_types=1);

use NpmGateway\Database\Migration\MigrationException;
use NpmGateway\Database\Migration\MigrationInterface;

return new class implements MigrationInterface {
    public function up(mysqli $db): void
    {
        $this->assertIndex($db, 'uq_cc_import_runs_export', true);
        $db->query('ALTER TABLE credit_card_purchase_import_runs DROP INDEX uq_cc_import_runs_export, ADD KEY idx_cc_import_runs_export(source_system,source_export_id)');
    }

    public function down(mysqli $db): void
    {
        $duplicates = (int) $db->query('SELECT COUNT(*) FROM (SELECT 1 FROM credit_card_purchase_import_runs GROUP BY source_system,source_export_id HAVING COUNT(*)>1) duplicates')->fetch_row()[0];
        if ($duplicates > 0) {
            throw new MigrationException('Cannot restore unique import export IDs while retry runs exist.');
        }
        $this->assertIndex($db, 'idx_cc_import_runs_export', false);
        $db->query('ALTER TABLE credit_card_purchase_import_runs DROP INDEX idx_cc_import_runs_export, ADD UNIQUE KEY uq_cc_import_runs_export(source_system,source_export_id)');
    }

    private function assertIndex(mysqli $db, string $name, bool $unique): void
    {
        $statement = $db->prepare('SELECT NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=\'credit_card_purchase_import_runs\' AND INDEX_NAME=? LIMIT 1');
        $statement->bind_param('s', $name);
        $statement->execute();
        $row = $statement->get_result()->fetch_row();
        $statement->close();
        if ($row === null || ((int) $row[0] === 0) !== $unique) {
            throw new MigrationException("Expected import-run export index {$name} is missing or incompatible.");
        }
    }
};
