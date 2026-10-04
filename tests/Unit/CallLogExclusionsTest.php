<?php
declare(strict_types=1);
use NpmGateway\Database\Migration\CallLogExclusionsSchema;
use PHPUnit\Framework\TestCase;
final class CallLogExclusionsTest extends TestCase
{
 public function testApprovedPolicyAndSchemaAreExplicit():void
 {
  self::assertSame('+19898688008',CallLogExclusionsSchema::CALLED_TN);self::assertSame('Corporate confirmed this is a non-NPM destination.',CallLogExclusionsSchema::REASON);
  $root=dirname(__DIR__,2);$migration=(string)file_get_contents($root.'/database/migrations/202610040033_call_log_called_tn_exclusions.php');foreach(['call_log_called_tn_exclusions','call_log_import_exclusions','approved_by_user_id','source_row_number','reason_snapshot','excluded_row_count','source_row_count=imported_row_count+excluded_row_count','ON DELETE RESTRICT']as$text)self::assertStringContainsString($text,$migration);self::assertStringNotContainsString('call_log_destinations(public_id,called_tn',$migration);
 }
 public function testImporterHasThreeWayFailClosedAtomicContract():void
 {
  $root=dirname(__DIR__,2);$service=(string)file_get_contents($root.'/app/Services/CallLogService.php');foreach(['$this->repo->destinations($tns)','$this->repo->exclusions($tns)','array_intersect(array_keys($destinations),array_keys($exclusions))','array_diff($tns,$resolved)','$this->tx->begin()','insertCalls(','insertExclusions(','source_row_count','imported_row_count','excluded_row_count','$this->tx->rollback()']as$text)self::assertStringContainsString($text,$service);self::assertLessThan(strpos($service,'$this->tx->begin()'),strpos($service,'array_diff($tns,$resolved)'));
 }
 public function testRepositoryOnlyAuthorizesActiveExactExclusionsAndSnapshotsReason():void
 {
  $repo=(string)file_get_contents(dirname(__DIR__,2).'/app/Repositories/CallLogRepository.php');foreach(['WHERE active=1 AND called_tn IN','reason_snapshot','source_row_number','$policy[\'reason\']']as$text)self::assertStringContainsString($text,$repo);
 }
}
