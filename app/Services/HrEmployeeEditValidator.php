<?php
declare(strict_types=1);
namespace NpmGateway\Services;
use NpmGateway\Contracts\HrEmployeeEditStoreInterface;
use NpmGateway\Exceptions\Domain\InvalidHrEmployeeDataException;
use NpmGateway\Support\PhoneFormatter;
final class HrEmployeeEditValidator
{
    public const MANAGER_JOB_TITLES=['Property Manager','Assistant Property Manager'];
    public function __construct(private readonly HrEmployeeEditStoreInterface $employees,private readonly PhoneFormatter $phones){}
    public function validate(array $input,array $current):array
    {
        $v=[];foreach(['first_name','last_name','job_title','employee_class','employment_status','start_date','date_of_birth','company_phone','business_email','personal_phone','personal_email','property_id','comments'] as$key)$v[$key]=is_scalar($input[$key]??null)?trim((string)$input[$key]):'';
        $v['gateway_access']=isset($input['gateway_access'])&&(string)$input['gateway_access']==='1';$errors=[];
        foreach(['first_name'=>75,'last_name'=>75,'job_title'=>100]as$key=>$max)if($v[$key]===''||strlen($v[$key])>$max||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$v[$key]))$errors[$key]='This field is required and must contain valid plain text.';
        if(!in_array($v['employee_class'],['corporate','manager','maintenance'],true))$errors['employee_class']='Select Corporate, Manager, or Maintenance.';
        elseif($v['employee_class']==='manager'&&!in_array($v['job_title'],self::MANAGER_JOB_TITLES,true))$errors['job_title']='Select Property Manager or Assistant Property Manager.';
        if(!in_array($v['employment_status'],['active','leave','inactive','terminated'],true))$errors['employment_status']='Select a valid employment status.';
        $start=\DateTimeImmutable::createFromFormat('!Y-m-d',$v['start_date']);if(!$start||$start->format('Y-m-d')!==$v['start_date'])$errors['start_date']='Enter a valid start date.';
        if($v['date_of_birth']==='')$v['date_of_birth']=null;else{$birth=\DateTimeImmutable::createFromFormat('!Y-m-d',$v['date_of_birth']);if(!$birth||$birth->format('Y-m-d')!==$v['date_of_birth'])$errors['date_of_birth']='Enter a valid Date of Birth.';elseif($birth>new \DateTimeImmutable('today'))$errors['date_of_birth']='Date of Birth cannot be in the future.';}
        foreach(['company_phone','personal_phone']as$key){if($v[$key]===''){$v[$key]=null;continue;}$normalized=$this->phones->normalize($v[$key]);if($normalized===null)$errors[$key]='Enter a valid 10-digit US phone number.';else$v[$key]=$normalized;}
        foreach(['business_email','personal_email']as$key){$v[$key]=strtolower($v[$key]);if($v[$key]===''){$v[$key]=null;continue;}if(strlen($v[$key])>254||str_contains($v[$key],"\r")||str_contains($v[$key],"\n")||filter_var($v[$key],FILTER_VALIDATE_EMAIL)===false)$errors[$key]='Enter a valid email address.';}
        if(is_string($v['business_email'])&&$v['business_email']!==''&&$this->employees->businessEmailExists($v['business_email'],(int)$current['id']))$errors['business_email']='That business email is already assigned to another employee.';
        $v['comments']=$v['comments']===''?null:$v['comments'];if($v['comments']!==null&&(strlen($v['comments'])>65535||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$v['comments'])))$errors['comments']='Employee Notes must contain valid plain text and not exceed 65,535 bytes.';
        $property=null;if($v['employee_class']==='corporate')$v['property_id']='';else{$id=filter_var($v['property_id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$property=$id===false?null:$this->employees->findOperationalProperty((int)$id);if($property===null||$property['status']!=='active'||((int)$property['prop_id']===1&&$property['property_code']==='CO'))$errors['property_id']='Select an active community property.';elseif($v['employee_class']==='manager'&&$this->employees->hasOtherActivePrimaryPropertyManager((int)$property['id'],(int)$current['id']))$errors['property_id']='This property already has an active primary Property Manager.';}
        if($v['gateway_access']&&$v['employee_class']==='maintenance')$errors['gateway_access']='Maintenance employees cannot have Gateway access.';
        if($v['gateway_access']&&$v['employment_status']!=='active')$errors['gateway_access']='Gateway access requires active employment.';
        if($v['gateway_access']&&$current['user_id']===null)$errors['gateway_access']='This employee has no Gateway account to enable.';
        if($errors!==[])throw new InvalidHrEmployeeDataException($errors,$v);$v['property']=$property;return$v;
    }
}
