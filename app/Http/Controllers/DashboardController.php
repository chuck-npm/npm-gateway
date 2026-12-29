<?php
declare(strict_types=1);
namespace NpmGateway\Http\Controllers;
use NpmGateway\Http\AuthenticatedRequestContext;
use NpmGateway\Http\Response;
use NpmGateway\Security\CsrfService;
use NpmGateway\Services\DashboardHomeService;
use NpmGateway\Services\DashboardPreviewMetrics;
use NpmGateway\Services\NotificationQueryService;
use NpmGateway\Services\PropertyAccessService;
final class DashboardController
{
 public function __construct(
    private readonly CsrfService $csrf,
    private readonly DashboardHomeService $homes,
    private readonly string $views,
    private readonly ?NotificationQueryService $notifications=null,
    private readonly ?PropertyAccessService $properties=null
 ){}

 public function preview(AuthenticatedRequestContext $context): Response
 {
    $csrfToken = $this->csrf->token();
    $home = $this->homes->forRequest($context);
    $notificationCount = $this->notifications?->count($context->user->id);
    $communities = DashboardPreviewMetrics::cards($this->properties?->accessibleActiveCommunities($context) ?? []);
    $groups = [];
    foreach ($home->corporateTools as $tool) {
        if (!$tool->enabled) continue;
        $group = match ($tool->key) {
            'operations', 'application-reviews', 'rm-corrections', 'rm-audit' => 'Community operations',
            'finance', 'credit-cards' => 'Financial tools',
            default => 'Company resources',
        };
        $groups[$group][] = $tool;
    }
    ob_start();
    require $this->views.'/dashboard-preview.php';
    return new Response(200, (string) ob_get_clean(), ['Cache-Control'=>'private, no-store']);
 }
 public function index(AuthenticatedRequestContext $context):Response{$user=$context->user;$csrfToken=$this->csrf->token();$home=$this->homes->forRequest($context);$notificationCount=$this->notifications?->count($user->id);ob_start();require $this->views.'/dashboard.php';return new Response(200,(string)ob_get_clean());}
}
