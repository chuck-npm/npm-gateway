<?php
declare(strict_types=1);
namespace NpmGateway\Services;
use NpmGateway\Contracts\{ClockInterface,HrEmployeeEditStoreInterface,InitializationTransactionInterface};
use NpmGateway\Exceptions\Domain\ActivePrimaryPropertyManagerConflictException;
use NpmGateway\Exceptions\Domain\InvalidHrEmployeeDataException;
use NpmGateway\Support\PublicIdGenerator;
use NpmGateway\ValueObjects\AuthenticatedUser;
final class HrEmployeeEditService
{
    public function __construct(private readonly HrEmployeeEditValidator $validator,private readonly HrEmployeeEditStoreInterface $employees,private readonly InitializationTransactionInterface $transaction,private readonly AuditService $audit,private readonly PublicIdGenerator $ids,private readonly ClockInterface $clock){}
    public function find(string$publicId):?array{return$this->employees->findEditable($publicId);}
    public function eligibleProperties():array{return$this->employees->eligibleProperties();}
    public function update(string$publicId,array$input,AuthenticatedUser$actor):?bool
    {
        $this->transaction->begin();try{$current=$this->employees->findEditable($publicId,true);if($current===null){$this->transaction->rollback();return null;}$v=$this->validator->validate($input,$current);$date=$this->clock->now()->format('Y-m-d');$at=$this->clock->now()->format('Y-m-d H:i:s');$employeeFields=['first_name','last_name','job_title','employee_class','employment_status','start_date','date_of_birth','company_phone','business_email','personal_phone','personal_email','comments'];$changes=[];foreach($employeeFields as$key){$before=$current[$key]??null;$after=$v[$key]??null;if((string)($before??'')!==(string)($after??''))$changes[$key]=['before'=>$before,'after'=>$after];}
            $oldProperty=$current['primary_property_id']===null?null:(int)$current['primary_property_id'];$newProperty=$v['property']===null?null:(int)$v['property']['id'];$classChanged=$current['employee_class']!==$v['employee_class'];$assignmentChanged=$classChanged||$oldProperty!==$newProperty;
            $accountTarget=$current['user_id']===null?'none':(($v['gateway_access']&&$v['employee_class']!=='maintenance'&&$v['employment_status']==='active')?'active':'disabled');$accountChanged=$current['user_id']!==null&&$current['account_status']!==$accountTarget;
            if($changes===[]&&!$assignmentChanged&&!$accountChanged){$this->transaction->commit();return false;}
            $this->employees->updateEmployee((int)$current['id'],$v+['updated_by'=>$actor->id]);
            if($assignmentChanged){$this->employees->endActiveAssignments((int)$current['id'],$date,$actor->id,$classChanged||$v['employee_class']==='corporate');if($newProperty!==null)$this->employees->insertAssignment(['public_id'=>$this->ids->generate(),'employee_id'=>(int)$current['id'],'property_id'=>$newProperty,'assignment_type'=>$v['employee_class']==='maintenance'?'maintenance':'property_manager','starts_on'=>$date,'created_by'=>$actor->id,'updated_by'=>$actor->id]);$changes['primary_property']=['before'=>$current['primary_property_public_id']??null,'after'=>$v['property']['public_id']??null];}
            if($accountChanged){$this->employees->updateAccountStatus((int)$current['user_id'],$accountTarget,$accountTarget==='disabled'?$at:null,$actor->id);if($accountTarget==='disabled')$this->employees->revokeActiveSessions((int)$current['user_id'],$at);$changes['gateway_access']=['before'=>$current['account_status']==='active'?'enabled':'disabled','after'=>$accountTarget==='active'?'enabled':'disabled'];}
            $this->audit->recordEmployee('hr.employee_updated',$actor->id,$actor->employeeId,(int)$current['id'],$publicId,'HR employee updated.',['employee_number'=>$current['employee_number'],'changes'=>$changes],$at);$this->transaction->commit();return true;
        }catch(\Throwable$e){$this->transaction->rollback();if($e instanceof ActivePrimaryPropertyManagerConflictException)throw new InvalidHrEmployeeDataException(['property_id'=>'This property already has an active primary Property Manager.'],$input);if($e instanceof \mysqli_sql_exception&&$e->getCode()===1062&&str_contains($e->getMessage(),'uq_employees_business_email'))throw new InvalidHrEmployeeDataException(['business_email'=>'That business email is already assigned to another employee.'],$input);throw$e;}
    }
}
