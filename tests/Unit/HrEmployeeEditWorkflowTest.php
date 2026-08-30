<?php
declare(strict_types=1);
use NpmGateway\Contracts\{AuditStoreInterface,ClockInterface,HrEmployeeEditStoreInterface,InitializationTransactionInterface};
use NpmGateway\Exceptions\Domain\InvalidHrEmployeeDataException;
use NpmGateway\Services\{AuditService,HrEmployeeEditService,HrEmployeeEditValidator};
use NpmGateway\Support\{PhoneFormatter,PublicIdGenerator};
use NpmGateway\ValueObjects\AuthenticatedUser;
use PHPUnit\Framework\TestCase;
final class HrEmployeeEditWorkflowTest extends TestCase
{
    public function testMaintenanceAndInactiveEmployeesCannotBeGivenGatewayAccess():void
    {
        $store=new EditEmployeeStore();$validator=new HrEmployeeEditValidator($store,new PhoneFormatter());
        foreach([['employee_class'=>'maintenance'],['employment_status'=>'inactive']]as$change){try{$validator->validate($this->input($change+['gateway_access'=>'1']),$store->current);self::fail('Invalid Gateway access state accepted.');}catch(InvalidHrEmployeeDataException$e){self::assertArrayHasKey('gateway_access',$e->errors);}}
    }
    public function testInvalidPropertyDuplicateEmailAndMissingAccountAreRejected():void
    {
        $store=new EditEmployeeStore();$validator=new HrEmployeeEditValidator($store,new PhoneFormatter());$store->duplicateEmail=true;
        try{$validator->validate($this->input(['property_id'=>'999','business_email'=>'used@example.test']),$store->current);self::fail('Invalid edit accepted.');}catch(InvalidHrEmployeeDataException$e){self::assertArrayHasKey('property_id',$e->errors);self::assertArrayHasKey('business_email',$e->errors);}
        $store->duplicateEmail=false;$store->current['user_id']=null;try{$validator->validate($this->input(['gateway_access'=>'1']),$store->current);self::fail('Account-less employee enabled.');}catch(InvalidHrEmployeeDataException$e){self::assertArrayHasKey('gateway_access',$e->errors);}
    }
    public function testJobTitleOnlyUpdateIsAtomicAndAuditsOnlyTheChange():void
    {
        [$service,$store,$tx,$audits]=$this->service();$result=$service->update(str_repeat('E',26),$this->input(['job_title'=>'Assistant Property Manager']),$this->actor());self::assertTrue($result);self::assertSame('Assistant Property Manager',$store->current['job_title']);self::assertSame(1,$tx->begins);self::assertSame(1,$tx->commits);self::assertSame(0,$tx->rollbacks);self::assertSame(0,$store->ended);self::assertSame([], $store->assignments);self::assertCount(1,$audits->events);self::assertSame('hr.employee_updated',$audits->events[0]['event_type']);self::assertSame(['job_title'],array_keys($audits->events[0]['metadata']['changes']));self::assertArrayNotHasKey('password_hash',$audits->events[0]['metadata']);
    }
    public function testManagerCanChangeBackToPropertyManager():void
    {
        [$service,$store]=$this->service();$store->current['job_title']='Assistant Property Manager';self::assertTrue($service->update(str_repeat('E',26),$this->input(),$this->actor()));self::assertSame('Property Manager',$store->current['job_title']);
    }
    public function testUnsupportedManagerTitlesAreRejectedAndSubmittedValueIsPreserved():void
    {
        $store=new EditEmployeeStore();$validator=new HrEmployeeEditValidator($store,new PhoneFormatter());foreach(['Regional Manager','Controller']as$title){try{$validator->validate($this->input(['employee_class'=>'manager','job_title'=>$title]),$store->current);self::fail('Unsupported Manager title accepted.');}catch(InvalidHrEmployeeDataException$e){self::assertSame('Select Property Manager or Assistant Property Manager.',$e->errors['job_title']);self::assertSame($title,$e->input['job_title']);}}
    }
    public function testCorporateAndMaintenanceJobTitlesRemainFreeText():void
    {
        $store=new EditEmployeeStore();$validator=new HrEmployeeEditValidator($store,new PhoneFormatter());self::assertSame('Controller',$validator->validate($this->input(['employee_class'=>'corporate','job_title'=>'Controller','property_id'=>'']),$store->current)['job_title']);self::assertSame('HVAC Technician',$validator->validate($this->input(['employee_class'=>'maintenance','job_title'=>'HVAC Technician','gateway_access'=>'0']),$store->current)['job_title']);
    }
    public function testManagerPropertyChangeEndsPrimaryAndPreservesOtherAccessArchitecture():void
    {
        [$service,$store]=$this->service();$service->update(str_repeat('E',26),$this->input(['property_id'=>'8']),$this->actor());self::assertSame(1,$store->ended);self::assertFalse($store->endedAll);self::assertCount(1,$store->assignments);self::assertSame(8,$store->assignments[0]['property_id']);self::assertSame('property_manager',$store->assignments[0]['assignment_type']);self::assertSame(2,$store->historicalAssignments);self::assertSame(0,$store->accessWrites);
    }
    public function testCorporateAndMaintenanceTransitionsPreserveHistoryAndEnforceAccountState():void
    {
        [$service,$store]=$this->service();$service->update(str_repeat('E',26),$this->input(['employee_class'=>'corporate','property_id'=>'']),$this->actor());self::assertTrue($store->endedAll);self::assertSame([], $store->assignments);
        [$service,$store]=$this->service();$service->update(str_repeat('E',26),$this->input(['employee_class'=>'maintenance','gateway_access'=>'0']),$this->actor());self::assertTrue($store->endedAll);self::assertSame('maintenance',$store->assignments[0]['assignment_type']);self::assertSame('disabled',$store->accountStatus);self::assertSame(1,$store->sessionRevocations);self::assertSame(0,$store->accessWrites);
    }
    public function testInactiveEmploymentDisablesAccountAndRevokesSessions():void
    {
        [$service,$store]=$this->service();$service->update(str_repeat('E',26),$this->input(['employment_status'=>'inactive','gateway_access'=>'0']),$this->actor());self::assertSame('disabled',$store->accountStatus);self::assertSame(1,$store->sessionRevocations);
    }
    public function testNoOpEditDoesNotWriteOrAudit():void
    {
        [$service,$store,$tx,$audits]=$this->service();self::assertFalse($service->update(str_repeat('E',26),$this->input(),$this->actor()));self::assertSame(1,$tx->commits);self::assertSame(0,$store->employeeUpdates);self::assertSame([], $audits->events);
    }
    private function service():array
    {
        $store=new EditEmployeeStore();$tx=new EditTransaction();$audits=new EditAuditStore();$clock=new class implements ClockInterface{public function now():DateTimeImmutable{return new DateTimeImmutable('2026-08-29 10:00:00',new DateTimeZone('America/New_York'));}};$service=new HrEmployeeEditService(new HrEmployeeEditValidator($store,new PhoneFormatter()),$store,$tx,new AuditService($audits,new PublicIdGenerator()),new PublicIdGenerator(),$clock);return[$service,$store,$tx,$audits];
    }
    private function input(array$changes=[]):array{return array_replace(['first_name'=>'Jane','last_name'=>'Manager','job_title'=>'Property Manager','employee_class'=>'manager','employment_status'=>'active','start_date'=>'2020-01-01','date_of_birth'=>'1980-01-01','company_phone'=>'5705551212','business_email'=>'jane@example.test','personal_phone'=>'','personal_email'=>'','property_id'=>'7','comments'=>'','gateway_access'=>'1'],$changes);}
    private function actor():AuthenticatedUser{return new AuthenticatedUser(1,1,str_repeat('U',26),str_repeat('A',26),'admin','HR Admin');}
}
final class EditEmployeeStore implements HrEmployeeEditStoreInterface
{
    public array$current=['id'=>20,'public_id'=>'EEEEEEEEEEEEEEEEEEEEEEEEEE','employee_number'=>'NPM000020','first_name'=>'Jane','last_name'=>'Manager','job_title'=>'Property Manager','employee_class'=>'manager','employment_status'=>'active','start_date'=>'2020-01-01','date_of_birth'=>'1980-01-01','company_phone'=>'+15705551212','business_email'=>'jane@example.test','personal_phone'=>null,'personal_email'=>null,'comments'=>null,'user_id'=>30,'user_public_id'=>'UUUUUUUUUUUUUUUUUUUUUUUUUU','username'=>'jane','account_status'=>'active','primary_property_id'=>7,'primary_property_public_id'=>'PPPPPPPPPPPPPPPPPPPPPPPPPP'];
    public bool$duplicateEmail=false;public int$ended=0;public bool$endedAll=false;public array$assignments=[];public int$historicalAssignments=1;public int$employeeUpdates=0;public string$accountStatus='active';public int$sessionRevocations=0;public int$accessWrites=0;
    public function findEditable(string$publicId,bool$lock=false):?array{return$publicId===$this->current['public_id']?$this->current:null;}
    public function eligibleProperties():array{return[$this->property(7),$this->property(8)];}
    public function findOperationalProperty(int$id):?array{return in_array($id,[7,8],true)?$this->property($id):null;}
    public function businessEmailExists(string$email,int$excludeEmployeeId):bool{return$this->duplicateEmail;}
    public function hasOtherActivePrimaryPropertyManager(int$propertyId,int$employeeId):bool{return false;}
    public function updateEmployee(int$id,array$employee):void{$this->employeeUpdates++;foreach($employee as$k=>$v)$this->current[$k]=$v;}
    public function updateAccountStatus(int$userId,string$status,?string$disabledAt,int$actorUserId):void{$this->accountStatus=$status;$this->current['account_status']=$status;}
    public function revokeActiveSessions(int$userId,string$at):void{$this->sessionRevocations++;}
    public function endActiveAssignments(int$employeeId,string$endsOn,int$actorUserId,bool$all):void{$this->ended++;$this->endedAll=$all;$this->historicalAssignments++;}
    public function insertAssignment(array$assignment):int{$this->assignments[]=$assignment;return count($this->assignments);}
    private function property(int$id):array{return['id'=>$id,'public_id'=>str_repeat((string)$id,26),'prop_id'=>$id,'property_code'=>'P'.$id,'display_name'=>'Property '.$id,'status'=>'active','slug'=>'property-'.$id];}
}
final class EditTransaction implements InitializationTransactionInterface{public int$begins=0;public int$commits=0;public int$rollbacks=0;public function acquire(string$lockName,int$timeoutSeconds):bool{return true;}public function begin():void{$this->begins++;}public function commit():void{$this->commits++;}public function rollback():void{$this->rollbacks++;}public function release(string$lockName):void{}}
final class EditAuditStore implements AuditStoreInterface{public array$events=[];public function insert(array$event):void{$this->events[]=$event;}}
