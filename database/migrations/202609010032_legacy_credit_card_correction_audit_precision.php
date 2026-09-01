<?php

declare(strict_types=1);

use NpmGateway\Database\Migration\MigrationException;
use NpmGateway\Database\Migration\MigrationInterface;

return new class implements MigrationInterface {
    private const APPROVED_DATE_IDS = [2309, 3344, 4757];

    public function up(mysqli $db): void
    {
        $rows = $db->query("SELECT id,legacy_cc_id,correction_metadata FROM credit_card_purchase_legacy_sources WHERE source_system='legacy-portal' AND correction_metadata IS NOT NULL")->fetch_all(MYSQLI_ASSOC);
        $update = $db->prepare('UPDATE credit_card_purchase_legacy_sources SET correction_metadata=? WHERE id=?');
        foreach ($rows as $row) {
            $metadata = json_decode((string) $row['correction_metadata'], true, 512, JSON_THROW_ON_ERROR);
            $legacyId = (int) $row['legacy_cc_id'];
            $approved = array_values(array_filter($metadata, static fn (array $entry): bool => ($entry['field'] ?? '') !== 'purchase_date' || in_array($legacyId, self::APPROVED_DATE_IDS, true)));
            $json = $approved === [] ? null : json_encode($approved, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $id = (int) $row['id'];
            $update->bind_param('si', $json, $id);
            $update->execute();
        }
        $update->close();

        $db->query("UPDATE credit_card_purchase_import_items i JOIN credit_card_purchase_legacy_sources s ON s.import_run_id=i.import_run_id AND s.legacy_cc_id=i.legacy_cc_id SET i.outcome='inserted',i.reason=NULL WHERE s.source_system='legacy-portal' AND s.correction_metadata IS NULL AND i.outcome='corrected'");
    }

    public function down(mysqli $db): void
    {
        if ((int) $db->query("SELECT COUNT(*) FROM credit_card_purchase_legacy_sources WHERE source_system='legacy-portal'")->fetch_row()[0] > 0) {
            throw new MigrationException('Cannot recreate inaccurate legacy correction audit metadata.');
        }
    }
};
