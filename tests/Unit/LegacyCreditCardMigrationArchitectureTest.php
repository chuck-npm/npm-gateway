<?php

declare(strict_types=1);

namespace Tests\Unit;

use DateTimeImmutable;
use NpmGateway\Contracts\ClockInterface;
use NpmGateway\Database\Migration\LegacyCreditCardPurchasesSchema;
use NpmGateway\Services\LegacyCreditCardMigrationService;
use PHPUnit\Framework\TestCase;

final class LegacyCreditCardMigrationArchitectureTest extends TestCase
{
    public function testSchemaProvidesAuditedIdempotentNormalAndExternalTargets(): void
    {
        $migration = (string) file_get_contents(dirname(__DIR__, 2) . '/database/migrations/202609010030_legacy_credit_card_purchase_migration.php');

        self::assertSame('202609010030_legacy_credit_card_purchase_migration', LegacyCreditCardPurchasesSchema::MIGRATION);
        foreach (LegacyCreditCardPurchasesSchema::TABLES as $table) {
            self::assertStringContainsString("CREATE TABLE {$table}", $migration);
        }
        foreach ([
            'UNIQUE KEY uq_cc_legacy_sources_identity(source_system,legacy_cc_id)',
            'UNIQUE KEY uq_cc_legacy_sources_purchase(purchase_id)',
            'chk_cc_legacy_sources_target',
            'source_row_sha256',
            'migrated_row_sha256',
            'correction_metadata JSON',
            'original_values JSON',
            'migrated_values JSON',
            'Cannot roll back legacy credit card migration schema while migration records exist.',
        ] as $contract) {
            self::assertStringContainsString($contract, $migration);
        }
    }

    public function testHistoricalPurchasersRemainVisibleWithoutWeakeningLiveWrites(): void
    {
        $repository = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Repositories/CreditCardPurchaseRepository.php');
        self::assertStringContainsString("COALESCE(p.historical_purchaser,CONCAT(e.first_name,' ',e.last_name))", $repository);
        self::assertStringContainsString('LEFT JOIN employees e ON e.id=p.purchased_by_employee_id', $repository);
        self::assertStringContainsString("COALESCE(p.historical_purchaser,CONCAT(pe.first_name,' ',pe.last_name))", $repository);
        self::assertStringContainsString('LEFT JOIN employees pe ON pe.id=p.purchased_by_employee_id', $repository);

        $service = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Services/CreditCardPurchaseService.php');
        self::assertStringContainsString('activeEmployeeByPublicId', $service);
    }

    public function testExecutionIsExplicitlyGatedAndStorageIsConditionalPrivate(): void
    {
        $command = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Console/LegacyCreditCardMigrationCommand.php');
        self::assertStringContainsString("in_array('--execute'", $command);
        self::assertStringContainsString("in_array('--confirm'", $command);
        self::assertStringContainsString('--actor=<user-public-id>', $command);
        self::assertStringContainsString('--export-id=<stable-export-id>', $command);
        self::assertStringContainsString('READ-ONLY PREFLIGHT', $command);

        $adapter = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Storage/WasabiStorageAdapter.php');
        self::assertStringContainsString("'private'", $adapter);
        self::assertStringContainsString("'IfNoneMatch'=>'*'", $adapter);
        self::assertStringContainsString("'Metadata'=>['sha256'=>\$sha256]", $adapter);
    }

    public function testFailedRunsRemainAuditableWhileStableExportIdsCanBeRetried(): void
    {
        $migration = (string) file_get_contents(dirname(__DIR__, 2) . '/database/migrations/202609010031_legacy_credit_card_import_retry.php');
        self::assertStringContainsString('DROP INDEX uq_cc_import_runs_export', $migration);
        self::assertStringContainsString('ADD KEY idx_cc_import_runs_export(source_system,source_export_id)', $migration);
        self::assertStringContainsString('Cannot restore unique import export IDs while retry runs exist.', $migration);
        self::assertStringNotContainsString('DELETE FROM credit_card_purchase_import_runs', $migration);
    }

    public function testImporterPreparedStatementTypeListsMatchTheirBoundVariables(): void
    {
        $service = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Services/LegacyCreditCardMigrationService.php');
        self::assertStringContainsString("bind_param('ssssssisisss'", $service);
        self::assertStringContainsString("bind_param('sissssissssss'", $service);
        self::assertStringContainsString("bind_param('siiisiisssssssssssi'", $service);
        self::assertStringNotContainsString("bind_param('siiisiissssssssssssi'", $service);
    }

    public function testOnlyExplicitlyApprovedDatesBecomeCorrectionAuditEvents(): void
    {
        $service = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Services/LegacyCreditCardMigrationService.php');
        self::assertStringContainsString('in_array($id,[2309,3344,4757],true)', $service);
        self::assertStringNotContainsString("if(\$source['dop']!==\$m['purchase_date'])", $service);

        $migration = (string) file_get_contents(dirname(__DIR__, 2) . '/database/migrations/202609010032_legacy_credit_card_correction_audit_precision.php');
        self::assertStringContainsString('APPROVED_DATE_IDS = [2309, 3344, 4757]', $migration);
        self::assertStringContainsString("i.outcome='inserted',i.reason=NULL", $migration);
    }

    public function testRunStartCompletionAndFailureUseFreshInjectedClockValues(): void
    {
        $reflection = new \ReflectionClass(LegacyCreditCardMigrationService::class);
        $service = $reflection->newInstanceWithoutConstructor();
        $clock = new LegacyMigrationSequenceClock([
            new DateTimeImmutable('2026-09-01 10:00:00'),
            new DateTimeImmutable('2026-09-01 10:05:00'),
            new DateTimeImmutable('2026-09-01 10:06:00'),
        ]);
        $reflection->getProperty('clock')->setValue($service, $clock);
        $timestamp = $reflection->getMethod('timestamp');

        $started = $timestamp->invoke($service);
        $completed = $timestamp->invoke($service);
        $failed = $timestamp->invoke($service);
        self::assertGreaterThan($started, $completed);
        self::assertGreaterThan($completed, $failed);

        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/app/Services/LegacyCreditCardMigrationService.php');
        self::assertStringContainsString('$completedAt=$this->timestamp()', $source);
        self::assertStringContainsString("bind_param('siiiiiii',\$completedAt", $source);
        self::assertStringContainsString('$failedAt=$this->timestamp()', $source);
        self::assertStringContainsString("bind_param('siiii',\$failedAt", $source);
        self::assertStringNotContainsString('$uploaded', $source);
    }
}

final class LegacyMigrationSequenceClock implements ClockInterface
{
    public function __construct(private array $times) {}

    public function now(): DateTimeImmutable
    {
        $time = array_shift($this->times);
        if (!$time instanceof DateTimeImmutable) {
            throw new \RuntimeException('No test clock value remains.');
        }
        return $time;
    }
}
