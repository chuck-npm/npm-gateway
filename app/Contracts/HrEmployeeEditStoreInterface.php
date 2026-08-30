<?php
declare(strict_types=1);
namespace NpmGateway\Contracts;
interface HrEmployeeEditStoreInterface
{
    public function findEditable(string $publicId,bool $lock=false):?array;
    public function eligibleProperties():array;
    public function findOperationalProperty(int $id):?array;
    public function businessEmailExists(string $email,int $excludeEmployeeId):bool;
    public function hasOtherActivePrimaryPropertyManager(int $propertyId,int $employeeId):bool;
    public function updateEmployee(int $id,array $employee):void;
    public function updateAccountStatus(int $userId,string $status,?string $disabledAt,int $actorUserId):void;
    public function revokeActiveSessions(int $userId,string $at):void;
    public function endActiveAssignments(int $employeeId,string $endsOn,int $actorUserId,bool $all):void;
    public function insertAssignment(array $assignment):int;
}
