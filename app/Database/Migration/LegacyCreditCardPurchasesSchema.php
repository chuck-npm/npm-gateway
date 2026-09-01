<?php
declare(strict_types=1);
namespace NpmGateway\Database\Migration;
final class LegacyCreditCardPurchasesSchema
{
 public const MIGRATION='202609010030_legacy_credit_card_purchase_migration';
 public const TABLES=['credit_card_purchase_import_runs','credit_card_purchase_external_history','credit_card_purchase_legacy_sources','credit_card_purchase_import_items'];
}
