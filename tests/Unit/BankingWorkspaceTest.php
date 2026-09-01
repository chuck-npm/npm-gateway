<?php
declare(strict_types=1);
namespace NpmGateway\Tests\Unit;
use NpmGateway\Contracts\CategoryAccessStoreInterface;
use NpmGateway\Http\AuthenticatedRequestContext;
use NpmGateway\ValueObjects\AuthenticatedUser;
use NpmGateway\Http\Controllers\CorporateWorkspaceController;
use NpmGateway\Security\CsrfService;
use NpmGateway\Services\CorporateAccessService;
use NpmGateway\Services\CorporateToolsProvider;
use PHPUnit\Framework\TestCase;
final class BankingWorkspaceTest extends TestCase
{
 private function controller(bool $financeAccess):CorporateWorkspaceController{$store=new class($financeAccess)implements CategoryAccessStoreInterface{public function __construct(private readonly bool $allowed){}public function hasEffectiveMembership(int $userId,string $category):bool{return $this->allowed&&$category==='finance';}public function findUserByUsername(string $username):?array{return null;}public function allUsers():array{return [];}public function memberships():array{return [];}public function grant(array $membership):void{}public function revoke(int $userId,string $category):void{}};$config=require dirname(__DIR__,2).'/config/corporate-access.php';$access=new CorporateAccessService($store,$config['categories']);$session=[];return new CorporateWorkspaceController($access,new CorporateToolsProvider($access),new CsrfService($session),dirname(__DIR__,2).'/resources/views');}
 private function context():AuthenticatedRequestContext{return new AuthenticatedRequestContext(new AuthenticatedUser(1,2,str_repeat('U',26),str_repeat('E',26),'finance.user','Finance User'),'token');}
 public function testFinanceUserCanAccessBankingAndBothDestinations():void{$controller=$this->controller(true);$banking=$controller->banking($this->context());self::assertSame(200,$banking->status);foreach(['Banking','Chase','Colony','/corporate/finance/banking/chase','/corporate/finance/banking/colony']as$value)self::assertStringContainsString($value,$banking->body);self::assertSame(200,$controller->chase($this->context())->status);self::assertSame(200,$controller->colony($this->context())->status);}
 public function testUsersWithoutFinanceAccessCannotEnterBankingUrlsDirectly():void{$controller=$this->controller(false);foreach(['finance','banking','chase','colony']as$method){$response=$controller->{$method}($this->context());self::assertSame(403,$response->status,$method);self::assertSame('Forbidden',$response->body,$method);}}
 public function testRoutesReuseFinanceMiddlewareAndFinanceLandingLinksToBanking():void{$root=dirname(__DIR__,2);$routes=require $root.'/routes/web.php';$kernel=(string)file_get_contents($root.'/app/Http/WebKernel.php');foreach(['/corporate/finance','/corporate/finance/banking','/corporate/finance/banking/chase','/corporate/finance/banking/colony']as$route){self::assertArrayHasKey($route,$routes);self::assertContains('authentication',$routes[$route]['middleware']);self::assertContains('finance-access',$routes[$route]['middleware']);self::assertStringContainsString("'{$route}'",$kernel);}$finance=$this->controller(true)->finance($this->context());self::assertSame(200,$finance->status);self::assertStringContainsString('/corporate/finance/banking',$finance->body);}
}
