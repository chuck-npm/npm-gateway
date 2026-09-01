<?php
declare(strict_types=1);
namespace NpmGateway\Console;
use NpmGateway\Services\LegacyCreditCardMigrationService;
final class LegacyCreditCardMigrationCommand
{
 public function __construct(private readonly LegacyCreditCardMigrationService $service,private readonly string $root){}
 public function run(array $arguments):array
 {
  $execute=in_array('--execute',$arguments,true);$confirm=in_array('--confirm',$arguments,true);$actor=$this->option($arguments,'--actor=');$export=$this->option($arguments,'--export-id=');foreach($arguments as$arg)if(!in_array($arg,['--preflight','--execute','--confirm'],true)&&!str_starts_with($arg,'--actor=')&&!str_starts_with($arg,'--export-id='))return$this->result(2,'',"Unknown legacy migration option: {$arg}\n");
  $csv=$this->root.DIRECTORY_SEPARATOR.'ccmigration'.DIRECTORY_SEPARATOR.'cc_purchases.csv';$receipts=$this->root.DIRECTORY_SEPARATOR.'ccmigration'.DIRECTORY_SEPARATOR.'receipts';
  try{if($execute){if(!$confirm||$actor===''||$export==='')return$this->result(2,'',"Execution requires --execute --confirm --actor=<user-public-id> --export-id=<stable-export-id>.\n");$report=$this->service->execute($csv,$receipts,$export,$actor);}else{$report=$this->service->preflight($csv,$receipts);}return$this->result(0,$this->format($report,$execute),'');}catch(\Throwable$e){return$this->result(1,'',"Legacy credit card migration blocked: ".$this->safe($e->getMessage())."\n");}
 }
 private function format(array$r,bool$execute):string{$lines=['Legacy Credit Card Migration '.($execute?'execution':'preflight'),'Source CSV: '.$r['csv_filename'],'Source SHA-256: '.$r['csv_sha256'],'Source rows: '.$r['source_rows'],'Eligible rows: '.$r['eligible_rows'],'Skipped existing: '.$r['skipped_existing'],'Excluded rows: '.$r['excluded_rows'],'Corrected rows: '.$r['corrected_rows'],'Mapped cards: '.$r['mapped_cards'].' / '.$r['distinct_cards'],'Receipt uploads planned: '.$r['receipt_uploads'],'Normal no-receipt rows: '.$r['no_receipt_rows'],'External-party rows: '.$r['external_rows'],'Missing eligible receipts: '.$r['missing_receipts'],'Unsafe paths: '.$r['unsafe_paths'],'Source eligible amount: $'.$r['source_amount'],'Migrated corrected amount: $'.$r['migrated_amount'],'Planned Wasabi objects: '.$r['receipt_uploads']];$lines[]='Exclusions:';foreach($r['exclusions']as$e)$lines[]='  ccID '.$e['legacy_cc_id'].' — '.$e['reason'];$lines[]='Corrections:';foreach($r['corrections']as$c)$lines[]='  ccID '.$c['legacy_cc_id'].' '.$c['field'].': '.$c['original'].' -> '.$c['migrated'].' — '.$c['reason'];$lines[]='External-party records:';foreach($r['external']as$e)$lines[]='  ccID '.$e['migrated']['legacy_cc_id'].' legacy_prop_id='.$e['migrated']['legacy_prop_id'].' receipt="'.$e['migrated']['receipt_disposition'].'"';$lines[]=$execute?'Execution completed.':'READ-ONLY PREFLIGHT: no database records or storage objects were created.';return implode("\n",$lines)."\n";}
 private function option(array$args,string$prefix):string{foreach($args as$arg)if(str_starts_with($arg,$prefix))return trim(substr($arg,strlen($prefix)));return'';}
 private function safe(string$message):string{return preg_replace('/[\r\n]+/',' ',$message)??'Migration failed safely.';}
 private function result(int$code,string$out,string$err):array{return['exit_code'=>$code,'stdout'=>$out,'stderr'=>$err];}
}
