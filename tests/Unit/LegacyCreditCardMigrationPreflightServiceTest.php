<?php

declare(strict_types=1);

namespace Tests\Unit;

use NpmGateway\Services\LegacyCreditCardMigrationPreflightService;
use PHPUnit\Framework\TestCase;

final class LegacyCreditCardMigrationPreflightServiceTest extends TestCase
{
    private string $directory;
    private string $receipts;
    private LegacyCreditCardMigrationPreflightService $service;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'npm-legacy-cc-' . bin2hex(random_bytes(8));
        $this->receipts = $this->directory . DIRECTORY_SEPARATOR . 'receipts';
        mkdir($this->receipts, 0700, true);
        $this->service = new LegacyCreditCardMigrationPreflightService();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->receipts . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->receipts)) {
            rmdir($this->receipts);
        }
        foreach (glob($this->directory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->directory)) {
            rmdir($this->directory);
        }
    }

    public function testApprovedRulesAndProvenanceAreAppliedWithoutInferringPurchaser(): void
    {
        $rows = [
            $this->row(['ccID' => '2309', 'amount' => '-12.34', 'dop' => '2/5/0075', 'description' => '<p>First&nbsp;line</p><script>bad()</script><div>Second &amp; final</div>']),
            $this->row(['ccID' => '7284', 'amount' => '0', 'card' => '5985']),
            $this->row(['ccID' => '8000', 'card' => '2049']),
        ];

        $report = $this->inspect($rows);

        self::assertSame(3, $report['source_rows']);
        self::assertSame(1, $report['eligible_rows']);
        self::assertSame(2, $report['excluded_rows']);
        self::assertSame('12.34', $report['migrated_amount']);
        self::assertSame('2026-02-05', $report['eligible'][0]['migrated']['purchase_date']);
        self::assertSame('Ada Outside', $report['eligible'][0]['migrated']['historical_purchaser']);
        self::assertSame("First line\nSecond & final", $report['eligible'][0]['migrated']['description']);
        self::assertSame('<p>First&nbsp;line</p><script>bad()</script><div>Second &amp; final</div>', $report['eligible'][0]['source']['description']);
        self::assertSame(['purchase_date', 'amount'], array_column($report['corrections'], 'field'));
        self::assertSame(
            ['Excluded — invalid zero-amount legacy entry', 'Excluded — invalid or Colony Bank card'],
            array_column($report['exclusions'], 'reason')
        );
    }

    public function testExternalPartyRowsRemainSeparateAndNeverResolveReceipts(): void
    {
        $report = $this->inspect([$this->row([
            'ccID' => '5564',
            'propID' => '999',
            'receipt' => '../../cc_receipts/deleted.pdf',
        ])]);

        self::assertSame(1, $report['external_rows']);
        self::assertNull($report['eligible'][0]['migrated']['property_id']);
        self::assertNull($report['eligible'][0]['migrated']['receipt']);
        self::assertSame(999, $report['eligible'][0]['migrated']['legacy_prop_id']);
        self::assertSame('Receipt not migrated — external-party purchase already invoiced', $report['eligible'][0]['migrated']['receipt_disposition']);
        self::assertSame(0, $report['receipt_uploads']);
    }

    public function testReceiptResolutionSignatureAndDeterministicIndependentKeys(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true);
        file_put_contents($this->receipts . DIRECTORY_SEPARATOR . 'one.png', $png);
        file_put_contents($this->receipts . DIRECTORY_SEPARATOR . 'two.png', $png);

        $report = $this->inspect([
            $this->row(['ccID' => '8101', 'receipt' => '../../cc_receipts/one.png']),
            $this->row(['ccID' => '8102', 'receipt' => '../cc_receipts/two.png']),
        ]);

        self::assertSame(2, $report['receipt_uploads']);
        self::assertSame($report['receipts'][0]['sha256'], $report['receipts'][1]['sha256']);
        self::assertNotSame($report['receipts'][0]['object_key'], $report['receipts'][1]['object_key']);
        self::assertStringStartsWith('credit-card-receipts/legacy/legacy-portal/8101/', $report['receipts'][0]['object_key']);
    }

    public function testLiteralNullOnlyControlsReceiptAndCanonicalPropertyIsResolved(): void
    {
        $report = $this->inspect([$this->row(['receipt' => 'NULL', 'supplier' => 'NULL'])]);

        self::assertSame(1, $report['no_receipt_rows']);
        self::assertSame('Missing from legacy source', $report['eligible'][0]['migrated']['receipt_disposition']);
        self::assertSame('NULL', $report['eligible'][0]['migrated']['vendor']);
        self::assertSame(101, $report['eligible'][0]['migrated']['property_id']);
        self::assertSame('5985', $report['eligible'][0]['migrated']['card_last_four']);
    }

    public function testUnchangedPhaseTwoRowSkipsAndMutationStops(): void
    {
        $normal = $this->row(['receipt' => '../../cc_receipts/not-present.pdf']);
        $external = $this->row(['ccID' => '5564', 'propID' => '999', 'receipt' => '../../cc_receipts/not-restored.pdf']);
        $corrected = $this->row(['ccID' => '2309', 'dop' => '2/5/0075', 'amount' => '-12.34']);
        $existing = [
            8001 => $this->sourceHash($normal),
            5564 => $this->sourceHash($external),
            2309 => $this->sourceHash($corrected),
        ];

        $unchanged = $this->inspect([$normal, $external, $corrected], $existing);
        self::assertSame(0, $unchanged['eligible_rows']);
        self::assertSame(3, $unchanged['skipped_existing']);
        self::assertSame(0, $unchanged['receipt_uploads']);
        self::assertSame(0, $unchanged['no_receipt_rows']);
        self::assertSame(0, $unchanged['corrected_rows']);
        self::assertSame(0, $unchanged['external_rows']);
        self::assertSame([], $unchanged['eligible']);
        self::assertSame([], $unchanged['receipts']);
        self::assertSame('0.00', $unchanged['migrated_amount']);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('changed source data');
        $this->inspect([$this->row(['amount' => '11.00'])], [8001 => $existing[8001]]);
    }

    public function testDuplicateLegacyIdentityAndUnapprovedMalformedDateFailClosed(): void
    {
        try {
            $this->inspect([$this->row(), $this->row()]);
            self::fail('Duplicate ccID was accepted.');
        } catch (\InvalidArgumentException $exception) {
            self::assertStringContainsString('Duplicate legacy ccID', $exception->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Malformed unapproved date');
        $this->inspect([$this->row(['dop' => '1/2/0025'])]);
    }

    public function testUnsafePathsAndMismatchedSignaturesFailClosed(): void
    {
        try {
            $this->inspect([$this->row(['receipt' => '../../cc_receipts/../secret.pdf'])]);
            self::fail('Traversal was accepted.');
        } catch (\InvalidArgumentException $exception) {
            self::assertStringContainsString('Unsafe or unexpected', $exception->getMessage());
        }

        file_put_contents($this->receipts . DIRECTORY_SEPARATOR . 'fake.pdf', 'not a PDF');
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('content or MIME type');
        $this->inspect([$this->row(['receipt' => '../cc_receipts/fake.pdf'])]);
    }

    public function testCsvHeaderOrderAndCardMappingFailClosed(): void
    {
        $csv = $this->directory . DIRECTORY_SEPARATOR . 'bad.csv';
        $handle = fopen($csv, 'wb');
        fputcsv($handle, array_reverse(LegacyCreditCardMigrationPreflightService::COLUMNS));
        fclose($handle);
        try {
            $this->service->inspect($csv, $this->receipts, $this->properties(), ['5985' => 'Holder']);
            self::fail('Invalid header was accepted.');
        } catch (\InvalidArgumentException $exception) {
            self::assertStringContainsString('columns or order', $exception->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Card 5985 is unmapped');
        $this->inspect([$this->row()], [], []);
    }

    private function inspect(array $rows, array $existing = [], ?array $cards = null): array
    {
        $csv = $this->directory . DIRECTORY_SEPARATOR . 'source-' . bin2hex(random_bytes(4)) . '.csv';
        $handle = fopen($csv, 'wb');
        fputcsv($handle, LegacyCreditCardMigrationPreflightService::COLUMNS);
        foreach ($rows as $row) {
            fputcsv($handle, array_map(static fn (string $column): string => $row[$column], LegacyCreditCardMigrationPreflightService::COLUMNS));
        }
        fclose($handle);

        return $this->service->inspect($csv, $this->receipts, $this->properties(), $cards ?? ['5985' => 'Holder'], $existing);
    }

    private function row(array $replace = []): array
    {
        return array_replace([
            'ccID' => '8001',
            'propID' => '1',
            'card' => '5985',
            'purchaser' => 'Ada Outside',
            'supplier' => 'Vendor, Inc.',
            'dop' => '1/2/2026',
            'amount' => '10.00',
            'description' => 'Legacy description',
            'receipt' => 'NULL',
        ], $replace);
    }

    private function sourceHash(array $row): string
    {
        return hash('sha256', json_encode(array_intersect_key($row, array_flip(LegacyCreditCardMigrationPreflightService::COLUMNS)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    private function properties(): array
    {
        return ['CO' => 101, 'WP' => 102, 'HR' => 103, 'FF' => 104, 'SM' => 105, 'PH' => 106, 'PM' => 107, 'CF' => 108, 'BT' => 109, 'PP' => 110, 'MW' => 111];
    }
}
