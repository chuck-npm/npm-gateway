<?php
declare(strict_types=1);
namespace NpmGateway\Database\Migration;
final class CallLogExclusionsSchema
{
 public const MIGRATION='202610040033_call_log_called_tn_exclusions';
 public const TABLES=['call_log_called_tn_exclusions','call_log_import_exclusions'];
 public const CALLED_TN='+19898688008';
 public const REASON='Corporate confirmed this is a non-NPM destination.';
}
